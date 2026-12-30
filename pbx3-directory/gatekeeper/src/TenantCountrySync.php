<?php

declare(strict_types=1);

namespace Pbx3\Gatekeeper;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Copy a tenant's country from its home node into the fleet catalog, then
 * project the catalog value to the edge through SbcFleetAdapter.
 * This is an operator action; calls use only the local edge projection.
 */
final class TenantCountrySync
{
    private Client $http;

    private string $fleetToken;

    public function __construct(
        private readonly S3Registrar $registrar,
        private readonly SbcFleetClient $sbc,
        ?Client $http = null,
        ?string $fleetToken = null,
    ) {
        $this->fleetToken = $fleetToken ?? (getenv('PBX3_FLEET_SERVICE_TOKEN') ?: '');
        $this->http = $http ?? new Client([
            'timeout' => 30,
            'http_errors' => false,
            'allow_redirects' => false,
            'verify' => filter_var(getenv('PBX3_FLEET_HTTP_VERIFY') ?: 'true', FILTER_VALIDATE_BOOL),
        ]);
    }

    public static function normalize(mixed $country): string
    {
        if (! is_string($country)) {
            throw new \InvalidArgumentException('Invalid serving_country', 422);
        }
        $country = strtoupper(trim($country));
        if (! in_array($country, ['GB', 'IE', 'US', 'CA', 'FR', 'DE', 'NL', 'CUSTOM'], true)) {
            throw new \InvalidArgumentException('Invalid serving_country', 422);
        }

        return $country;
    }

    /** @param array<string, mixed> $meta */
    public static function fromCatalog(array $meta): ?string
    {
        $country = $meta['serving_country'] ?? null;
        if ($country === null || $country === '') {
            return null;
        }

        return self::normalize($country);
    }

    /**
     * Read the country of one tenant from its home node.
     * Returns null for a legacy tenant or an older node without this endpoint.
     */
    public static function readNode(
        Client $http,
        string $fleetToken,
        string $apiBase,
        string $shortuid,
        string $instanceId,
    ): ?string {
        if ($fleetToken === '') {
            throw new \RuntimeException('PBX3_FLEET_SERVICE_TOKEN not configured on gatekeeper', 503);
        }
        $url = rtrim($apiBase, '/').'/fleet/tenants/'.rawurlencode($shortuid).'/serving-country';
        try {
            $res = $http->request('GET', $url, [
                'headers' => [
                    'Authorization' => 'Bearer '.$fleetToken,
                    'Accept' => 'application/json',
                ],
            ]);
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Node HTTP error: '.$e->getMessage(), 502, $e);
        }
        $code = $res->getStatusCode();
        $decoded = json_decode((string) $res->getBody(), true);
        if ($code === 404) {
            return null;
        }
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("Node country read failed ({$code})", 502);
        }
        if (! is_array($decoded) || ! array_key_exists('serving_country', $decoded)) {
            throw new \RuntimeException('Node returned invalid tenant country data', 502);
        }
        if (strtolower((string) ($decoded['shortuid'] ?? '')) !== strtolower($shortuid)) {
            throw new \RuntimeException('Node returned a different tenant', 409);
        }
        if ((string) ($decoded['instance_id'] ?? '') !== $instanceId) {
            throw new \RuntimeException('Node identity does not match the tenant home in the catalog', 409);
        }

        return self::fromCatalog($decoded);
    }

    /** @return array<string, mixed> */
    private function nodeRequest(string $method, string $apiBase, string $shortuid, string $suffix, ?array $body = null): array
    {
        if ($this->fleetToken === '') {
            throw new \RuntimeException('PBX3_FLEET_SERVICE_TOKEN not configured on gatekeeper', 503);
        }
        $opts = [
            'headers' => [
                'Authorization' => 'Bearer '.$this->fleetToken,
                'Accept' => 'application/json',
            ],
        ];
        if ($body !== null) {
            $opts['json'] = $body;
        }
        $url = rtrim($apiBase, '/').'/fleet/tenants/'.rawurlencode($shortuid).'/serving-country'.$suffix;
        try {
            $res = $this->http->request($method, $url, $opts);
        } catch (GuzzleException $e) {
            throw new \RuntimeException('Node HTTP error: '.$e->getMessage(), 502, $e);
        }
        $code = $res->getStatusCode();
        $decoded = json_decode((string) $res->getBody(), true);
        if ($code < 200 || $code >= 300) {
            $message = is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])
                ? $decoded['message'] : "Node country request failed ({$code})";
            throw new \RuntimeException($message, in_array($code, [404, 409, 422], true) ? $code : 502);
        }
        if (! is_array($decoded)) {
            throw new \RuntimeException('Node returned invalid tenant country data', 502);
        }

        return $decoded;
    }

    /** Whether recorded administrator changes connect the catalog country to the node country. */
    public static function recordedChange(string $previous, string $current, array $history): bool
    {
        $cursor = $current;
        foreach (array_reverse($history) as $entry) {
            if (! is_array($entry) || ! in_array($entry['action'] ?? '', ['assign', 'change'], true)) {
                continue;
            }
            if (($entry['to_country'] ?? null) !== $cursor) {
                return false;
            }
            $from = $entry['from_country'] ?? null;
            if ($from === $previous) {
                return true;
            }
            if (! is_string($from) || $from === '') {
                return false;
            }
            $cursor = $from;
        }

        return false;
    }

    /** @return array{meta: array<string, mixed>, api: string, setid: int, fqdn: string, instance: string} */
    private function home(string $shortuid): array
    {
        if (! preg_match('/^[a-z0-9]+$/D', $shortuid)) {
            throw new \InvalidArgumentException('Invalid tenant shortuid', 422);
        }
        $meta = $this->registrar->getTenantMeta($shortuid);
        if ($meta === []) {
            throw new \RuntimeException("Tenant not found: {$shortuid}", 404);
        }
        if (strtolower((string) ($meta['status'] ?? 'active')) === 'decommissioned') {
            throw new \RuntimeException("Tenant {$shortuid} is decommissioned", 409);
        }
        $instanceId = (string) ($meta['instance_id'] ?? '');
        $instance = null;
        foreach ($this->registrar->getCatalog()['instances'] ?? [] as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $instanceId) {
                $instance = $row;
                break;
            }
        }
        if ($instance === null) {
            throw new \RuntimeException("Instance not found: {$instanceId}", 422);
        }
        $api = rtrim((string) ($instance['api_base_url'] ?? ''), '/');
        $setid = (int) ($instance['sbc_dispatcher_setid'] ?? 0);
        $fqdn = strtolower(trim((string) ($meta['fqdn'] ?? '')));
        if ($api === '' || $setid < 1 || $fqdn === '') {
            throw new \RuntimeException('Tenant home needs api_base_url and sbc_dispatcher_setid, and tenant needs fqdn', 422);
        }

        return ['meta' => $meta, 'api' => $api, 'setid' => $setid, 'fqdn' => $fqdn, 'instance' => $instanceId];
    }

    /** @return array<string, mixed> */
    public function details(string $shortuid): array
    {
        $shortuid = strtolower(trim($shortuid));
        $home = $this->home($shortuid);
        self::readNode($this->http, $this->fleetToken, $home['api'], $shortuid, $home['instance']);
        $data = $this->nodeRequest('GET', $home['api'], $shortuid, '/details');
        $data['catalog_serving_country'] = self::fromCatalog($home['meta']);

        return $data;
    }

    /** Fleet administrator preview or change, followed by catalog and edge synchronization. */
    public function change(string $shortuid, array $body, string $actor, bool $save): array
    {
        $shortuid = strtolower(trim($shortuid));
        $home = $this->home($shortuid);
        $country = self::normalize($body['country'] ?? null);
        $settings = $body['settings'] ?? [];
        if (! is_array($settings)) {
            throw new \InvalidArgumentException('Country settings must be an object', 422);
        }
        $request = ['country' => $country, 'settings' => (object) $settings];
        $preview = $this->nodeRequest('POST', $home['api'], $shortuid, '/preview', $request);
        $dialCode = (string) ($preview['config']['dial_code'] ?? '');
        $edge = $this->sbc->countryPreflight($home['fqdn'], $home['setid'], $country, $dialCode);
        $supported = ! empty($edge['ok']) && ($edge['serving_country'] ?? null) === $country;
        $failed = [];
        foreach ((array) ($edge['checks'] ?? []) as $check) {
            if (is_array($check) && empty($check['ok'])) {
                $failed[] = (string) ($check['detail'] ?? $check['name'] ?? 'SBC check failed');
            }
        }
        if (! $supported && $failed === []) {
            $failed[] = 'SBC did not confirm carrier support for '.$country;
        }
        $preview['sbc'] = ['ok' => $supported, 'errors' => $failed];
        if (! $save) {
            return $preview;
        }
        if (! $supported) {
            throw new \RuntimeException(implode(' ', $failed), 409);
        }
        $token = $body['preview_token'] ?? null;
        $accept = $body['accept'] ?? null;
        if (! is_string($token) || $token === '' || ! is_array($accept) || ! array_is_list($accept)) {
            throw new \InvalidArgumentException('Preview the country change before saving, and send the selected changes', 422);
        }
        $current = $this->registrar->getTenantMeta($shortuid);
        if ($current !== $home['meta']) {
            throw new \RuntimeException("Tenant {$shortuid} changed during country synchronization; retry", 409);
        }
        $saved = $this->nodeRequest('PUT', $home['api'], $shortuid, '', $request + [
            'preview_token' => $token,
            'accept' => $accept,
            'fleet_actor' => $actor,
        ]);
        try {
            $sync = $this->sync($shortuid, false);
        } catch (\Throwable $e) {
            $sync = ['ok' => false, 'error' => $e->getMessage()];
        }
        $result = ['ok' => ! empty($sync['ok']), 'tenant' => $shortuid, 'change' => $saved, 'sync' => $sync];
        if (! $result['ok']) {
            $result['partial'] = true;
            $result['repair'] = 'The home node saved the country change. Retry country synchronization.';
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function sync(string $shortuid, bool $dryRun = false): array
    {
        $shortuid = strtolower(trim($shortuid));
        if (! preg_match('/^[a-z0-9]+$/D', $shortuid)) {
            throw new \InvalidArgumentException('Invalid tenant shortuid', 422);
        }
        $meta = $this->registrar->getTenantMeta($shortuid);
        if ($meta === []) {
            throw new \RuntimeException("Tenant not found: {$shortuid}", 404);
        }
        if (strtolower((string) ($meta['status'] ?? 'active')) === 'decommissioned') {
            throw new \RuntimeException("Tenant {$shortuid} is decommissioned", 409);
        }
        $instanceId = (string) ($meta['instance_id'] ?? '');
        $instance = null;
        foreach ($this->registrar->getCatalog()['instances'] ?? [] as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $instanceId) {
                $instance = $row;
                break;
            }
        }
        if ($instance === null) {
            throw new \RuntimeException("Instance not found: {$instanceId}", 422);
        }
        $apiBase = rtrim((string) ($instance['api_base_url'] ?? ''), '/');
        $setid = (int) ($instance['sbc_dispatcher_setid'] ?? 0);
        $fqdn = strtolower(trim((string) ($meta['fqdn'] ?? '')));
        if ($apiBase === '' || $setid < 1 || $fqdn === '') {
            throw new \RuntimeException('Tenant home needs api_base_url and sbc_dispatcher_setid, and tenant needs fqdn', 422);
        }

        $country = self::readNode($this->http, $this->fleetToken, $apiBase, $shortuid, $instanceId);
        $previous = self::fromCatalog($meta);
        if ($country === null) {
            if ($previous !== null) {
                throw new \RuntimeException(
                    "Catalog records {$previous} for tenant {$shortuid}, but its home node returned no serving country",
                    409
                );
            }

            return [
                'ok' => true,
                'skipped' => true,
                'dry_run' => $dryRun,
                'shortuid' => $shortuid,
                'reason' => 'Tenant has no serving country',
            ];
        }
        if ($previous !== null && $previous !== $country) {
            $node = $this->nodeRequest('GET', $apiBase, $shortuid, '?include_portability=1');
            $history = is_array($node['country_history'] ?? null) ? $node['country_history'] : [];
            if (($node['serving_country'] ?? null) !== $country
                || strtolower((string) ($node['shortuid'] ?? '')) !== $shortuid
                || (string) ($node['instance_id'] ?? '') !== $instanceId
                || ! self::recordedChange($previous, $country, $history)) {
                throw new \RuntimeException(
                    "Tenant {$shortuid} country differs: catalog {$previous}, home node {$country}. Changing a tenant country requires a country-change preview.",
                    409
                );
            }
            $dialCode = (string) ($node['portability']['dial_code'] ?? '');
            $edge = $this->sbc->countryPreflight($fqdn, $setid, $country, $dialCode);
            if (empty($edge['ok']) || ($edge['serving_country'] ?? null) !== $country) {
                $details = [];
                foreach ((array) ($edge['checks'] ?? []) as $check) {
                    if (is_array($check) && empty($check['ok'])) {
                        $details[] = (string) ($check['detail'] ?? $check['name'] ?? '');
                    }
                }
                throw new \RuntimeException(
                    "SBC does not support changing tenant {$shortuid} to {$country}".($details !== [] ? ': '.implode('; ', $details) : ''),
                    409
                );
            }
        }

        $result = [
            'ok' => true,
            'skipped' => false,
            'dry_run' => $dryRun,
            'shortuid' => $shortuid,
            'instance_id' => $instanceId,
            'previous_serving_country' => $previous,
            'serving_country' => $country,
        ];
        if ($dryRun) {
            return $result;
        }

        // Re-read before writing so a concurrent move or deletion is not overwritten.
        $current = $this->registrar->getTenantMeta($shortuid);
        if ($current !== $meta) {
            throw new \RuntimeException("Tenant {$shortuid} changed during country synchronization; retry", 409);
        }
        if ($previous !== $country) {
            $current['serving_country'] = $country;
            $current['updated_at'] = $this->registrar->nowIso();
            $this->registrar->putTenantMeta($shortuid, $current);
        }

        try {
            $result['sbc'] = $this->sbc->registerDomain(
                $fqdn,
                $setid,
                trim((string) ($current['pkey'] ?? $current['label'] ?? '')) ?: null,
                $shortuid,
                $country
            );
        } catch (\Throwable $e) {
            $result['ok'] = false;
            $result['partial'] = true;
            $result['sbc_error'] = $e->getMessage();
            $result['repair'] = 'Retry country synchronization or project catalog reconciliation';
        }

        return $result;
    }
}
