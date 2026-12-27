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
            throw new \RuntimeException(
                "Tenant {$shortuid} country differs: catalog {$previous}, home node {$country}. Changing a tenant country requires a country-change preview.",
                409
            );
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
