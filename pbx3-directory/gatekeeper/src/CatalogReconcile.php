<?php

declare(strict_types=1);

namespace Pbx3\Gatekeeper;

/**
 * S10.4 — catalog (HoR) ↔ SBC domain.setid reconcile.
 * Direction: catalog expected; SBC is projection (Rule 13).
 * Force-project fixes setid_mismatch via repointTenant, missing_fleet_tag /
 * domain_label_mismatch via registerDomain, dispatcher_label_mismatch via syncNodeLabel.
 * pruneOrphans removes orphan_on_sbc rows (catalog-driven; fleet-owned only by default).
 * Soft-decommissioned tenants (Fleet Delete audit metas) are omitted — SBC domain removal is expected.
 * missing_on_sbc / DID → S10.5.
 */
final class CatalogReconcile
{
    public function __construct(
        private readonly S3Registrar $registrar,
        private readonly SbcFleetClient $sbc,
    ) {}

    /** @return array<string, mixed> */
    public function report(): array
    {
        $report = self::compare(
            $this->registrar->getCatalog(),
            $this->registrar->listTenants(),
            $this->sbc->listDomains(),
            $this->sbc->listDispatcherSets()
        );

        // C8 — MAC index ≡ provision-mac.map (same catalog HoR family as setid)
        $provisionMap = (new MacIndexStore($this->registrar))->reconcileMap();
        $report['provision_map'] = $provisionMap;
        if (empty($provisionMap['ok'])) {
            $report['ok'] = false;
        }

        return $report;
    }

    /**
     * Project catalog expected setids / labels onto SBC.
     *
     * Body:
     * - confirm (bool) required unless dry_run
     * - dry_run (bool) optional — plan only, no SBC writes
     * - domains (string[]) optional — limit to these domain names
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function project(array $body): array
    {
        $dryRun = ! empty($body['dry_run']);
        if (! $dryRun && empty($body['confirm'])) {
            throw new \InvalidArgumentException('confirm: true required to project (or dry_run: true)', 422);
        }

        $domainFilter = self::parseDomainFilter($body['domains'] ?? null);

        $before = $this->report();
        $plan = self::planProject($before, $domainFilter);

        if ($dryRun) {
            $out = [
                'dry_run' => true,
                'actions' => $plan['actions'],
                'skipped' => $plan['skipped'],
                'before' => $before,
            ];
            if (! empty($before['provision_map']['drifts'])) {
                $out['provision_map_actions'] = [
                    ['kind' => 'project_mac_map', 'detail' => 'Rebuild catalog/provision-mac.map from MAC index'],
                ];
            }

            return $out;
        }

        $projected = [];
        foreach ($plan['actions'] as $action) {
            $domain = (string) ($action['domain'] ?? '');
            $kind = (string) ($action['kind'] ?? '');
            $to = (int) $action['to_setid'];
            try {
                $live = [];
                foreach ($this->sbc->listDispatcherSets() as $row) {
                    $live[] = (int) $row['setid'];
                }
                SbcSetidGuard::assertLive($to, $live);

                $country = null;
                if ($kind !== 'dispatcher_label_mismatch' && ! empty($action['shortuid'])) {
                    $country = TenantCountrySync::fromCatalog(
                        $this->registrar->getTenantMeta((string) $action['shortuid'])
                    );
                }
                if ($kind === 'dispatcher_label_mismatch') {
                    $instanceId = trim((string) ($action['instance_id'] ?? ''));
                    $label = trim((string) ($action['label'] ?? ''));
                    $sbcResult = $this->sbc->syncNodeLabel($instanceId, $label, $to);
                    $projected[] = [
                        ...$action,
                        'ok' => ! empty($sbcResult['ok']),
                        'synced' => true,
                        'result' => $sbcResult,
                    ];
                } elseif ($kind === 'missing_fleet_tag' || $kind === 'domain_label_mismatch' || $kind === 'domain_country_mismatch') {
                    $label = isset($action['label']) ? trim((string) $action['label']) : '';
                    $shortuid = isset($action['shortuid']) ? trim((string) $action['shortuid']) : '';
                    $sbcResult = $this->sbc->registerDomain(
                        $domain,
                        $to,
                        $label !== '' ? $label : null,
                        $shortuid !== '' ? $shortuid : null,
                        $country
                    );
                    $projected[] = [
                        ...$action,
                        'ok' => true,
                        'stamped' => true,
                        'dest_setid' => $sbcResult['setid'] ?? $to,
                    ];
                } else {
                    $label = isset($action['label']) ? trim((string) $action['label']) : '';
                    $shortuid = isset($action['shortuid']) ? trim((string) $action['shortuid']) : '';
                    $sbcResult = $this->sbc->repointTenant(
                        $domain,
                        $to,
                        $label !== '' ? $label : null,
                        $shortuid !== '' ? $shortuid : null,
                        $country
                    );
                    $projected[] = [
                        ...$action,
                        'ok' => true,
                        'previous_setid' => $sbcResult['previous_setid'] ?? $action['from_setid'],
                        'dest_setid' => $sbcResult['dest_setid'] ?? $to,
                    ];
                }
            } catch (\Throwable $e) {
                $projected[] = [
                    ...$action,
                    'ok' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $provisionMapProjected = null;
        if (! empty($before['provision_map']['drifts'])) {
            try {
                $provisionMapProjected = (new MacIndexStore($this->registrar))->projectMap();
            } catch (\Throwable $e) {
                $provisionMapProjected = [
                    'ok' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $after = $this->report();

        return [
            'dry_run' => false,
            'projected' => $projected,
            'skipped' => $plan['skipped'],
            'provision_map_projected' => $provisionMapProjected,
            'before' => [
                'ok' => $before['ok'],
                'summary' => $before['summary'],
                'checked_at' => $before['checked_at'],
                'provision_map' => $before['provision_map'] ?? null,
            ],
            'after' => $after,
        ];
    }

    /**
     * Remove SBC domain rows with no active catalog tenant or instance author (orphan_on_sbc).
     *
     * Body:
     * - confirm (bool) required unless dry_run
     * - dry_run (bool) optional
     * - domains (string[]) optional — limit to these domain names
     * - fleet_owned_only (bool) default true — skip rows without fleet=domain stamp
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function pruneOrphans(array $body): array
    {
        $dryRun = ! empty($body['dry_run']);
        if (! $dryRun && empty($body['confirm'])) {
            throw new \InvalidArgumentException('confirm: true required to prune (or dry_run: true)', 422);
        }

        $domainFilter = self::parseDomainFilter($body['domains'] ?? null);
        $fleetOwnedOnly = ! array_key_exists('fleet_owned_only', $body) || ! empty($body['fleet_owned_only']);

        $before = $this->report();
        $plan = self::planPruneOrphans($before, $domainFilter, $fleetOwnedOnly);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'actions' => $plan['actions'],
                'skipped' => $plan['skipped'],
                'before' => $before,
            ];
        }

        $pruned = [];
        foreach ($plan['actions'] as $action) {
            $domain = (string) $action['domain'];
            try {
                $sbcResult = $this->sbc->deleteDomain($domain);
                $pruned[] = [
                    ...$action,
                    'ok' => ! empty($sbcResult['ok']),
                    'result' => $sbcResult,
                ];
            } catch (\Throwable $e) {
                $pruned[] = [
                    ...$action,
                    'ok' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $after = $this->report();

        return [
            'dry_run' => false,
            'pruned' => $pruned,
            'skipped' => $plan['skipped'],
            'before' => [
                'ok' => $before['ok'],
                'summary' => $before['summary'],
                'checked_at' => $before['checked_at'],
            ],
            'after' => $after,
        ];
    }

    /**
     * Build project actions from a reconcile report (pure / unit-tested).
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, true>|null  $domainFilter  lowercase domain keys
     * @return array{actions: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    public static function planProject(array $report, ?array $domainFilter = null): array
    {
        $actions = [];
        $skipped = [];
        foreach ($report['drifts'] ?? [] as $drift) {
            if (! is_array($drift)) {
                continue;
            }
            $kind = (string) ($drift['kind'] ?? '');
            $domain = trim((string) ($drift['domain'] ?? ''));
            $domainKey = strtolower($domain);

            if ($domainFilter !== null && ($domain === '' || ! isset($domainFilter[$domainKey]))) {
                continue;
            }

            if (
                $kind === 'setid_mismatch'
                || $kind === 'missing_fleet_tag'
                || $kind === 'domain_label_mismatch'
                || $kind === 'domain_country_mismatch'
                || $kind === 'dispatcher_label_mismatch'
            ) {
                $to = $drift['expected_setid'] ?? null;
                if (! is_int($to) && ! (is_string($to) && ctype_digit($to))) {
                    $skipped[] = [
                        'kind' => $kind,
                        'domain' => $domain !== '' ? $domain : null,
                        'shortuid' => $drift['shortuid'] ?? null,
                        'instance_id' => $drift['instance_id'] ?? null,
                        'reason' => 'missing expected_setid',
                    ];
                    continue;
                }
                $to = (int) $to;
                if ($to < 1) {
                    $skipped[] = [
                        'kind' => $kind,
                        'domain' => $domain !== '' ? $domain : null,
                        'shortuid' => $drift['shortuid'] ?? null,
                        'instance_id' => $drift['instance_id'] ?? null,
                        'reason' => 'invalid expected_setid',
                    ];
                    continue;
                }
                if ($kind === 'dispatcher_label_mismatch') {
                    $label = trim((string) ($drift['label'] ?? ''));
                    if ($label === '') {
                        $skipped[] = [
                            'kind' => $kind,
                            'instance_id' => $drift['instance_id'] ?? null,
                            'reason' => 'missing instance label',
                        ];
                        continue;
                    }
                }
                $actions[] = [
                    'kind' => $kind,
                    'shortuid' => $drift['shortuid'] ?? null,
                    'label' => $drift['label'] ?? null,
                    'domain' => $domain !== '' ? $domain : null,
                    'instance_id' => $drift['instance_id'] ?? null,
                    'from_setid' => isset($drift['actual_setid']) ? (int) $drift['actual_setid'] : null,
                    'to_setid' => $to,
                ];
                continue;
            }

            $reason = match ($kind) {
                'missing_on_sbc' => 'domain row missing — register tenant domain is S10.5',
                'orphan_on_sbc' => 'orphan not authored in catalog — not projected (Rule 13)',
                'unresolvable_expected_setid' => 'catalog has no resolvable sbc_dispatcher_setid',
                'tenant_missing_domain' => 'tenant has no fqdn / sbc_domain',
                default => 'not projectable in S10.4',
            };
            $skipped[] = [
                'kind' => $kind !== '' ? $kind : 'unknown',
                'domain' => $domain !== '' ? $domain : null,
                'shortuid' => $drift['shortuid'] ?? null,
                'reason' => $reason,
            ];
        }

        return ['actions' => $actions, 'skipped' => $skipped];
    }

    /**
     * Build prune actions from orphan_on_sbc drifts (pure / unit-tested).
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, true>|null  $domainFilter  lowercase domain keys
     * @return array{actions: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    public static function planPruneOrphans(
        array $report,
        ?array $domainFilter = null,
        bool $fleetOwnedOnly = true
    ): array {
        $actions = [];
        $skipped = [];
        foreach ($report['drifts'] ?? [] as $drift) {
            if (! is_array($drift)) {
                continue;
            }
            $kind = (string) ($drift['kind'] ?? '');
            if ($kind !== 'orphan_on_sbc') {
                continue;
            }
            $domain = trim((string) ($drift['domain'] ?? ''));
            $domainKey = strtolower($domain);
            if ($domain === '') {
                continue;
            }
            if ($domainFilter !== null && ! isset($domainFilter[$domainKey])) {
                continue;
            }
            $fleetOwned = ! array_key_exists('fleet_owned', $drift) || ! empty($drift['fleet_owned']);
            if ($fleetOwnedOnly && ! $fleetOwned) {
                $skipped[] = [
                    'kind' => $kind,
                    'domain' => $domain,
                    'reason' => 'not fleet-owned — manual SBC cleanup only',
                ];
                continue;
            }
            $actions[] = [
                'kind' => $kind,
                'domain' => $domain,
                'actual_setid' => isset($drift['actual_setid']) ? (int) $drift['actual_setid'] : null,
                'fleet_owned' => $fleetOwned,
            ];
        }

        return ['actions' => $actions, 'skipped' => $skipped];
    }

    /**
     * @param  mixed  $domains
     * @return array<string, true>|null
     */
    private static function parseDomainFilter(mixed $domains): ?array
    {
        if (! is_array($domains)) {
            return null;
        }
        $domainFilter = [];
        foreach ($domains as $d) {
            if (! is_string($d)) {
                continue;
            }
            $key = strtolower(trim($d));
            if ($key !== '') {
                $domainFilter[$key] = true;
            }
        }

        return $domainFilter === [] ? null : $domainFilter;
    }

    /**
     * Pure compare for unit tests (no S3 / HTTP).
     *
     * @param  array<string, mixed>  $catalog
     * @param  list<array<string, mixed>>  $tenants
     * @param  list<array{domain: string, setid: int, fleet_owned?: bool, label?: string|null}>  $sbcDomains
     * @param  list<array{setid: int, destinations?: int, description?: string|null}>  $dispatcherSets
     * @return array<string, mixed>
     */
    public static function compare(
        array $catalog,
        array $tenants,
        array $sbcDomains,
        array $dispatcherSets = []
    ): array {
        $instancesById = [];
        foreach ($catalog['instances'] ?? [] as $inst) {
            if (! is_array($inst)) {
                continue;
            }
            $id = (string) ($inst['id'] ?? '');
            if ($id !== '') {
                $instancesById[$id] = $inst;
            }
        }

        $instanceFqdns = [];
        foreach ($instancesById as $inst) {
            if (strtolower((string) ($inst['status'] ?? 'active')) === 'decommissioned') {
                continue;
            }
            $fqdn = strtolower(trim((string) ($inst['fqdn'] ?? '')));
            if ($fqdn !== '') {
                $instanceFqdns[$fqdn] = true;
            }
        }

        $sbcByDomain = [];
        foreach ($sbcDomains as $row) {
            $domain = strtolower(trim((string) ($row['domain'] ?? '')));
            if ($domain === '') {
                continue;
            }
            // Absent fleet_owned (older SBC) → treat as tagged to avoid false drift until tip-deploy.
            $fleetOwned = array_key_exists('fleet_owned', $row)
                ? (bool) $row['fleet_owned']
                : true;
            // Absent label key → unknown (skip label compare); present null/'' → empty.
            $labelKnown = array_key_exists('label', $row);
            $label = null;
            if ($labelKnown) {
                $label = trim((string) ($row['label'] ?? ''));
            }
            $sbcByDomain[$domain] = [
                'setid' => (int) ($row['setid'] ?? 0),
                'fleet_owned' => $fleetOwned,
                'label' => $label,
                'label_known' => $labelKnown,
                'serving_country' => (string) ($row['serving_country'] ?? ''),
                'tenant_known' => array_key_exists('tenant_shortuid', $row),
                'tenant_shortuid' => (string) ($row['tenant_shortuid'] ?? ''),
            ];
        }

        $descBySetid = [];
        foreach ($dispatcherSets as $row) {
            if (! is_array($row)) {
                continue;
            }
            $setid = (int) ($row['setid'] ?? 0);
            if ($setid < 1) {
                continue;
            }
            $descKnown = array_key_exists('description', $row);
            $desc = null;
            if ($descKnown) {
                $desc = trim((string) ($row['description'] ?? ''));
            }
            $descBySetid[$setid] = [
                'description' => $desc,
                'description_known' => $descKnown,
            ];
        }

        $drifts = [];
        $matched = 0;
        $tenantDomains = [];
        $considered = 0;

        foreach ($tenants as $tenant) {
            if (! is_array($tenant)) {
                continue;
            }
            // Fleet Delete soft-decommissions meta for audit; domain gone on SBC is correct.
            if (strtolower((string) ($tenant['status'] ?? 'active')) === 'decommissioned') {
                continue;
            }
            $considered++;
            $shortuid = (string) ($tenant['shortuid'] ?? '');
            $label = self::tenantLabel($tenant);
            $domain = self::tenantDomain($tenant);
            if ($domain === '') {
                $drifts[] = [
                    'kind' => 'tenant_missing_domain',
                    'severity' => 'error',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $label !== '' ? $label : null,
                    'detail' => 'Tenant meta has no fqdn / sbc_domain',
                ];
                continue;
            }

            $domainKey = strtolower($domain);
            $tenantDomains[$domainKey] = true;
            $instanceId = (string) ($tenant['instance_id'] ?? '');
            $expectedSetid = self::expectedSetid($instanceId, $instancesById);

            if (! array_key_exists($domainKey, $sbcByDomain)) {
                $drifts[] = [
                    'kind' => 'missing_on_sbc',
                    'severity' => 'error',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $label !== '' ? $label : null,
                    'domain' => $domain,
                    'instance_id' => $instanceId !== '' ? $instanceId : null,
                    'expected_setid' => $expectedSetid,
                    'actual_setid' => null,
                    'detail' => "No SBC domain row for {$domain}",
                ];
                continue;
            }

            $actualSetid = $sbcByDomain[$domainKey]['setid'];
            $fleetOwned = $sbcByDomain[$domainKey]['fleet_owned'];

            if ($expectedSetid === null) {
                $drifts[] = [
                    'kind' => 'unresolvable_expected_setid',
                    'severity' => 'warning',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $label !== '' ? $label : null,
                    'domain' => $domain,
                    'instance_id' => $instanceId !== '' ? $instanceId : null,
                    'expected_setid' => null,
                    'actual_setid' => $actualSetid,
                    'detail' => $instanceId === ''
                        ? 'Tenant has no instance_id — cannot derive expected setid'
                        : (isset($instancesById[$instanceId])
                            ? "Instance {$instanceId} has no sbc_dispatcher_setid"
                            : "Unknown instance_id {$instanceId} in catalog"),
                ];
                continue;
            }

            if ($actualSetid !== $expectedSetid) {
                $drifts[] = [
                    'kind' => 'setid_mismatch',
                    'severity' => 'error',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $label !== '' ? $label : null,
                    'domain' => $domain,
                    'instance_id' => $instanceId,
                    'expected_setid' => $expectedSetid,
                    'actual_setid' => $actualSetid,
                    'detail' => "Catalog expects setid {$expectedSetid}; SBC has {$actualSetid}",
                ];
                continue;
            }

            if (! $fleetOwned) {
                $drifts[] = [
                    'kind' => 'missing_fleet_tag',
                    'severity' => 'warning',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $label !== '' ? $label : null,
                    'domain' => $domain,
                    'instance_id' => $instanceId !== '' ? $instanceId : null,
                    'expected_setid' => $expectedSetid,
                    'actual_setid' => $actualSetid,
                    'detail' => "SBC domain {$domain} matches setid but lacks fleet=domain — SBC admin may co-author",
                ];
                continue;
            }

            $expectedLabel = self::sanitizeLabel($label);
            if (
                $expectedLabel !== ''
                && $sbcByDomain[$domainKey]['label_known']
                && (string) $sbcByDomain[$domainKey]['label'] !== $expectedLabel
            ) {
                $actualLabel = (string) $sbcByDomain[$domainKey]['label'];
                $drifts[] = [
                    'kind' => 'domain_label_mismatch',
                    'severity' => 'warning',
                    'shortuid' => $shortuid !== '' ? $shortuid : null,
                    'label' => $expectedLabel,
                    'domain' => $domain,
                    'instance_id' => $instanceId !== '' ? $instanceId : null,
                    'expected_setid' => $expectedSetid,
                    'actual_setid' => $actualSetid,
                    'actual_label' => $actualLabel !== '' ? $actualLabel : null,
                    'detail' => $actualLabel === ''
                        ? "SBC domain {$domain} missing label= (catalog: {$expectedLabel})"
                        : "SBC domain {$domain} label \"{$actualLabel}\" ≠ catalog \"{$expectedLabel}\"",
                ];
                continue;
            }

            $expectedCountry = TenantCountrySync::fromCatalog($tenant);
            if ($expectedCountry !== null) {
                $actualCountry = $sbcByDomain[$domainKey]['serving_country'];
                $tenantMissing = $sbcByDomain[$domainKey]['tenant_known']
                    && $sbcByDomain[$domainKey]['tenant_shortuid'] !== $shortuid;
                if ($actualCountry !== $expectedCountry || $tenantMissing) {
                    $drifts[] = [
                        'kind' => 'domain_country_mismatch',
                        'severity' => 'error',
                        'shortuid' => $shortuid !== '' ? $shortuid : null,
                        'label' => $label !== '' ? $label : null,
                        'domain' => $domain,
                        'instance_id' => $instanceId,
                        'expected_setid' => $expectedSetid,
                        'actual_setid' => $actualSetid,
                        'serving_country' => $expectedCountry,
                        'detail' => $tenantMissing && $actualCountry === $expectedCountry
                            ? "SBC domain {$domain} does not identify tenant {$shortuid}"
                            : "SBC domain {$domain} country is ".($actualCountry !== '' ? $actualCountry : 'missing')."; catalog expects {$expectedCountry}",
                    ];
                    continue;
                }
            }

            $matched++;
        }

        foreach ($sbcByDomain as $domainKey => $row) {
            $setid = $row['setid'];
            if (isset($tenantDomains[$domainKey])) {
                continue;
            }
            if (isset($instanceFqdns[$domainKey])) {
                continue; // node/instance FQDN rows are expected; not tenant HoR
            }
            $drifts[] = [
                'kind' => 'orphan_on_sbc',
                'severity' => 'warning',
                'shortuid' => null,
                'domain' => $domainKey,
                'instance_id' => null,
                'expected_setid' => null,
                'actual_setid' => $setid,
                'fleet_owned' => $row['fleet_owned'],
                'detail' => "SBC domain {$domainKey} not present in catalog tenants",
            ];
        }

        // Instance Name ↔ dispatcher description (Domain Routes Destinations column).
        foreach ($instancesById as $instanceId => $inst) {
            if (strtolower((string) ($inst['status'] ?? 'active')) === 'decommissioned') {
                continue;
            }
            $expectedSetid = self::expectedSetid($instanceId, $instancesById);
            if ($expectedSetid === null) {
                continue;
            }
            $expectedName = trim((string) ($inst['label'] ?? ''));
            if ($expectedName === '') {
                continue;
            }
            if (! isset($descBySetid[$expectedSetid])) {
                continue; // no live set — setid guard / other drifts cover missing edge
            }
            if (! $descBySetid[$expectedSetid]['description_known']) {
                continue; // older SBC API — skip until tip-deploy
            }
            $actualDesc = (string) ($descBySetid[$expectedSetid]['description'] ?? '');
            if ($actualDesc === $expectedName) {
                continue;
            }
            $drifts[] = [
                'kind' => 'dispatcher_label_mismatch',
                'severity' => 'warning',
                'shortuid' => null,
                'label' => $expectedName,
                'domain' => null,
                'instance_id' => $instanceId,
                'expected_setid' => $expectedSetid,
                'actual_setid' => $expectedSetid,
                'actual_label' => $actualDesc !== '' ? $actualDesc : null,
                'detail' => $actualDesc === ''
                    ? "Dispatcher setid {$expectedSetid} missing description (catalog instance Name: {$expectedName})"
                    : "Dispatcher setid {$expectedSetid} description \"{$actualDesc}\" ≠ instance Name \"{$expectedName}\"",
            ];
        }

        $errorCount = 0;
        $warningCount = 0;
        foreach ($drifts as $d) {
            if (($d['severity'] ?? '') === 'error') {
                $errorCount++;
            } elseif (($d['severity'] ?? '') === 'warning') {
                $warningCount++;
            }
        }

        return [
            'ok' => $errorCount === 0 && $warningCount === 0,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'summary' => [
                'tenants' => $considered,
                'sbc_domains' => count($sbcByDomain),
                'matched' => $matched,
                'drifts' => count($drifts),
                'errors' => $errorCount,
                'warnings' => $warningCount,
            ],
            'drifts' => $drifts,
        ];
    }

    /** @param  array<string, mixed>  $tenant */
    private static function tenantDomain(array $tenant): string
    {
        foreach (['sbc_domain', 'fqdn'] as $key) {
            $v = trim((string) ($tenant[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }

    /** Catalog-friendly name for Domain Routes (pkey preferred). */
    private static function tenantLabel(array $tenant): string
    {
        foreach (['pkey', 'label'] as $key) {
            $v = trim((string) ($tenant[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }

    /**
     * Match SBC FleetDomainOwnership::sanitizeLabel so compare equals stamped attrs.
     */
    private static function sanitizeLabel(string $label): string
    {
        $label = trim(str_replace([';', '='], ' ', $label));
        $label = preg_replace('/\s+/', ' ', $label) ?? $label;

        return trim($label);
    }

    /**
     * @param  array<string, array<string, mixed>>  $instancesById
     */
    private static function expectedSetid(string $instanceId, array $instancesById): ?int
    {
        if ($instanceId === '' || ! isset($instancesById[$instanceId])) {
            return null;
        }
        $raw = $instancesById[$instanceId]['sbc_dispatcher_setid'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $setid = (int) $raw;

        return $setid > 0 ? $setid : null;
    }
}
