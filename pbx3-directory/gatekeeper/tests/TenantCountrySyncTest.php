<?php

declare(strict_types=1);

namespace Pbx3\Gatekeeper\Tests;

use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Pbx3\Gatekeeper\CatalogReconcile;
use Pbx3\Gatekeeper\DidInventory;
use Pbx3\Gatekeeper\S3Registrar;
use Pbx3\Gatekeeper\SbcFleetClient;
use Pbx3\Gatekeeper\TenantCountrySync;
use Pbx3\Gatekeeper\TenantProvisioner;
use PHPUnit\Framework\TestCase;

final class TenantCountrySyncTest extends TestCase
{
    private array $objects = [];

    private array $requests = [];

    private ?string $nodeCountry = 'FR';

    private string $nodeInstance = 'inst1';

    private bool $edgeFails = false;

    private bool $oldEdge = false;

    private array $env = [];

    private S3Registrar $registrar;

    private SbcFleetClient $sbc;

    private Client $node;

    protected function setUp(): void
    {
        foreach ([
            'PBX3_ORG_BUCKET' => 'test-bucket',
            'PBX3_FLEET_SERVICE_TOKEN' => 'test-token',
            'PBX3_SBC_ADMIN_API_URL' => 'http://edge.test/api',
            'GATEKEEPER_AUTH_DB' => ':memory:',
        ] as $k => $v) {
            $this->env[$k] = getenv($k);
            putenv("$k=$v");
        }
        $this->objects['catalog/instance-index.json'] = [
            'instances' => [[
                'id' => 'inst1', 'fqdn' => 'home.example.com',
                'api_base_url' => 'http://node.test/api', 'sbc_dispatcher_setid' => 2,
            ]],
        ];
        $this->registrar = new S3Registrar();
        $s3 = new S3Client([
            'version' => '2006-03-01', 'region' => 'us-east-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            'handler' => function ($command) {
                $name = $command->getName();
                if ($name === 'GetObject') {
                    $key = $command['Key'];
                    if (! array_key_exists($key, $this->objects)) {
                        return Create::rejectionFor(new \RuntimeException('missing'));
                    }

                    return Create::promiseFor(new Result(['Body' => \GuzzleHttp\Psr7\Utils::streamFor(json_encode($this->objects[$key]))]));
                }
                if ($name === 'PutObject') {
                    $this->objects[$command['Key']] = json_decode((string) $command['Body'], true);

                    return Create::promiseFor(new Result([]));
                }
                if ($name === 'ListObjectsV2') {
                    $prefixes = [];
                    foreach (array_keys($this->objects) as $key) {
                        if (preg_match('#^(tenants/[^/]+/)meta\.json$#', $key, $m)) {
                            $prefixes[] = ['Prefix' => $m[1]];
                        }
                    }

                    return Create::promiseFor(new Result(['CommonPrefixes' => $prefixes]));
                }

                return Create::rejectionFor(new \RuntimeException('Unexpected storage operation '.$name));
            },
        ]);
        (new \ReflectionProperty(S3Registrar::class, 's3'))->setValue($this->registrar, $s3);

        $this->node = new Client(['http_errors' => false, 'handler' => function ($request) {
            $path = $request->getUri()->getPath();
            $this->requests[] = ['node', $request->getMethod(), $path];
            $tenant = ['shortuid' => 'france01', 'fqdn' => 'france01.example.com'];
            if ($this->nodeCountry !== null) {
                $tenant['serving_country'] = $this->nodeCountry;
            }
            if ($request->getMethod() === 'GET') {
                $tenant['instance_id'] = $this->nodeInstance;
                $tenant['serving_country'] = $this->nodeCountry;
            }

            return Create::promiseFor(new Response(200, [], json_encode($tenant)));
        }]);
        $this->sbc = new SbcFleetClient(new Client(['http_errors' => false, 'handler' => function ($request) {
            $body = json_decode((string) $request->getBody(), true);
            $this->requests[] = ['edge', $request->getMethod(), $request->getUri()->getPath(), $body];
            if ($this->edgeFails) {
                return Create::promiseFor(new Response(503, [], json_encode(['message' => 'unavailable'])));
            }
            $result = ['ok' => true];
            if (! $this->oldEdge && isset($body['serving_country'])) {
                $result['serving_country'] = $body['serving_country'];
            }

            return Create::promiseFor(new Response(200, [], json_encode($result)));
        }]));
    }

    protected function tearDown(): void
    {
        foreach ($this->env as $k => $v) {
            putenv($v === false ? $k : "$k=$v");
        }
    }

    private function provision(bool $resume = false): array
    {
        $body = ['instance_id' => 'inst1', 'pkey' => 'france', 'description' => 'France'];
        if ($resume) {
            $body += ['resume' => true, 'shortuid' => 'france01', 'fqdn' => 'france01.example.com'];
        }

        return (new TenantProvisioner($this->registrar, $this->sbc, $this->node, 'test-token'))->provision($body);
    }

    private function edgeWrites(): array
    {
        return array_values(array_filter($this->requests, fn ($r) => $r[0] === 'edge' && $r[1] === 'POST'));
    }

    private function existingTenant(array $extra = []): void
    {
        $this->objects['tenants/france01/meta.json'] = array_merge(
            TenantProvisioner::buildCatalogRecord('france01', 'france01.example.com', 'inst1', 'france', 'France'),
            $extra
        );
    }

    public function test_new_and_resumed_tenants_store_and_project_country(): void
    {
        $this->assertTrue($this->provision()['ok']);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);
        $this->assertSame('FR', $this->edgeWrites()[0][3]['serving_country']);

        unset($this->objects['tenants/france01/meta.json']);
        $this->requests = [];
        $this->assertTrue($this->provision(true)['ok']);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);
        $this->assertSame('FR', $this->edgeWrites()[0][3]['serving_country']);

        $this->requests = [];
        (new DidInventory($this->registrar))->registerTenantDomain($this->sbc, 'france01');
        $this->assertSame('FR', $this->edgeWrites()[0][3]['serving_country']);
    }

    public function test_legacy_tenant_provisioning_does_not_send_country(): void
    {
        $this->nodeCountry = null;
        $this->assertTrue($this->provision()['ok']);
        $this->assertArrayNotHasKey('serving_country', $this->registrar->getTenantMeta('france01'));
        $this->assertArrayNotHasKey('serving_country', $this->edgeWrites()[0][3]);

        $result = (new TenantCountrySync($this->registrar, $this->sbc, $this->node, 'test-token'))->sync('france01');
        $this->assertTrue($result['skipped']);
    }

    public function test_existing_tenant_sync_supports_preview_and_retry(): void
    {
        $this->existingTenant();
        $sync = new TenantCountrySync($this->registrar, $this->sbc, $this->node, 'test-token');
        $preview = $sync->sync('france01', true);
        $this->assertSame('FR', $preview['serving_country']);
        $this->assertArrayNotHasKey('serving_country', $this->registrar->getTenantMeta('france01'));
        $this->assertSame([], $this->edgeWrites());

        $this->edgeFails = true;
        $failed = $sync->sync('france01');
        $this->assertFalse($failed['ok']);
        $this->assertTrue($failed['partial']);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);

        $this->edgeFails = false;
        $this->assertTrue($sync->sync('france01')['ok']);
        $writes = $this->edgeWrites();
        $this->assertSame('france01', end($writes)[3]['tenant_shortuid']);
    }

    public function test_sync_rejects_wrong_home_and_country_conflicts(): void
    {
        $this->existingTenant(['serving_country' => 'DE']);
        $sync = new TenantCountrySync($this->registrar, $this->sbc, $this->node, 'test-token');
        foreach (['inst1', 'other'] as $instance) {
            $this->nodeInstance = $instance;
            try {
                $sync->sync('france01');
                $this->fail('Expected conflict');
            } catch (\RuntimeException $e) {
                $this->assertSame(409, $e->getCode());
            }
        }
        $this->assertSame('DE', $this->registrar->getTenantMeta('france01')['serving_country']);
        $this->assertSame([], $this->edgeWrites());
    }

    private function countryNode(array &$state): Client
    {
        return new Client(['http_errors' => false, 'handler' => function ($request) use (&$state) {
            $path = $request->getUri()->getPath();
            $body = json_decode((string) $request->getBody(), true);
            $this->requests[] = ['node', $request->getMethod(), $path, $body];
            if (str_ends_with($path, '/fleet/preflight')) {
                return Create::promiseFor(new Response(200, [], json_encode(['ok' => true])));
            }
            if (str_ends_with($path, '/fleet/serving-country/preflight')) {
                return Create::promiseFor(new Response(200, [], json_encode([
                    'ok' => $state['destination'] ?? true,
                    'errors' => ($state['destination'] ?? true) ? [] : ['Destination has no active carrier trunk.'],
                    'warnings' => [],
                ])));
            }
            if (str_ends_with($path, '/serving-country/preview')) {
                return Create::promiseFor(new Response(200, [], json_encode([
                    'config' => ['country' => $body['country'], 'dial_code' => '33'],
                    'changes' => [], 'preview_token' => 'token',
                ])));
            }
            if ($request->getMethod() === 'PUT') {
                $state['history'][] = ['action' => 'change', 'from_country' => $this->nodeCountry, 'to_country' => $body['country']];
                $this->nodeCountry = $body['country'];

                return Create::promiseFor(new Response(200, [], json_encode(['ok' => true])));
            }

            return Create::promiseFor(new Response(200, [], json_encode([
                'shortuid' => 'france01',
                'instance_id' => 'inst1',
                'serving_country' => $this->nodeCountry,
                'country_history' => $state['history'] ?? [],
                'portability' => ['country' => $this->nodeCountry, 'dial_code' => '33'],
            ])));
        }]);
    }

    public function test_sync_accepts_recorded_country_changes_with_carrier_support(): void
    {
        $this->existingTenant(['serving_country' => 'DE']);
        $state = ['history' => [
            ['action' => 'change', 'from_country' => 'DE', 'to_country' => 'GB'],
            ['action' => 'change', 'from_country' => 'GB', 'to_country' => 'FR'],
        ]];
        $sync = new TenantCountrySync($this->registrar, $this->sbc, $this->countryNode($state), 'test-token');

        $this->oldEdge = true;
        try {
            $sync->sync('france01');
            $this->fail('Expected unsupported edge');
        } catch (\RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }
        $this->assertSame('DE', $this->registrar->getTenantMeta('france01')['serving_country']);

        $this->oldEdge = false;
        $this->assertTrue($sync->sync('france01')['ok']);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);
    }

    public function test_fleet_administrator_changes_country_after_preview(): void
    {
        $this->existingTenant(['serving_country' => 'DE']);
        $this->nodeCountry = 'DE';
        $state = [];
        $sync = new TenantCountrySync($this->registrar, $this->sbc, $this->countryNode($state), 'test-token');
        $preview = $sync->change('france01', ['country' => 'FR'], 'fleet@example.com', false);
        $this->assertTrue($preview['sbc']['ok']);
        $this->assertSame('DE', $this->nodeCountry);

        $result = $sync->change('france01', ['country' => 'FR', 'preview_token' => 'token', 'accept' => []], 'fleet@example.com', true);
        $this->assertTrue($result['ok']);
        $this->assertSame('FR', $this->nodeCountry);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);
    }

    public function test_move_preflight_checks_destination_and_edge_carriers(): void
    {
        $this->existingTenant(['serving_country' => 'FR']);
        $state = [];
        $runner = (new \ReflectionClass(\Pbx3\Gatekeeper\TenantMoveRunner::class))->newInstanceWithoutConstructor();
        foreach ([
            'registrar' => $this->registrar,
            'fleetToken' => 'test-token',
            'sbcApiBase' => 'http://edge.test/api',
        ] as $name => $value) {
            (new \ReflectionProperty($runner, $name))->setValue($runner, $value);
        }
        $node = $this->countryNode($state);
        $edge = $this->sbc;
        $http = new Client(['http_errors' => false, 'handler' => function ($request, $options) use ($node, $state) {
            if ($request->getUri()->getHost() === 'edge.test') {
                $body = json_decode((string) $request->getBody(), true);
                $this->requests[] = ['edge', $request->getMethod(), $request->getUri()->getPath(), $body];
                $result = ['ok' => true, 'current_setid' => 2];
                if (! $this->oldEdge) {
                    $result['serving_country'] = $body['serving_country'] ?? null;
                }

                return Create::promiseFor(new Response(200, [], json_encode($result)));
            }

            unset($options['handler']);

            return $node->sendAsync($request, $options);
        }]);
        (new \ReflectionProperty($runner, 'http'))->setValue($runner, $http);
        $phase = new \ReflectionMethod($runner, 'phasePreflight');
        $job = [
            'tenant_shortuid' => 'france01',
            'tenant_fqdn' => 'france01.example.com',
            'source_instance_id' => 'inst1',
            'dest_instance_id' => 'inst2',
            'source_api_base_url' => 'http://node.test/api',
            'dest_api_base_url' => 'http://dest.test/api',
            'dest_sbc_dispatcher_setid' => 3,
        ];
        $result = $phase->invoke($runner, $job);
        $this->assertSame('FR', $result['serving_country']);
        $edgeRequests = array_values(array_filter($this->requests, fn ($r) => $r[0] === 'edge'));
        $this->assertSame('FR', end($edgeRequests)[3]['serving_country']);

        $this->oldEdge = true;
        try {
            $phase->invoke($runner, $job);
            $this->fail('Expected old edge to fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SBC did not confirm', $e->getMessage());
        }

        $this->oldEdge = false;
        $state['destination'] = false;
        try {
            $phase->invoke($runner, $job);
            $this->fail('Expected destination to fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Destination does not support', $e->getMessage());
        }
    }

    public function test_old_edge_cannot_silently_ignore_country(): void
    {
        $this->oldEdge = true;
        $result = $this->provision();
        $this->assertTrue($result['partial']);
        $this->assertSame('failed', $result['stages']['sbc']);
        $this->assertSame('FR', $this->registrar->getTenantMeta('france01')['serving_country']);
    }

    public function test_reconcile_detects_country_and_tenant_drift(): void
    {
        $this->existingTenant(['serving_country' => 'FR']);
        $catalog = $this->registrar->getCatalog();
        $tenants = $this->registrar->listTenants();
        $domain = [
            'domain' => 'france01.example.com', 'setid' => 2, 'fleet_owned' => true,
            'label' => 'france', 'serving_country' => null, 'tenant_shortuid' => 'france01',
        ];
        $report = CatalogReconcile::compare($catalog, $tenants, [$domain]);
        $this->assertSame(['domain_country_mismatch'], array_column($report['drifts'], 'kind'));
        $plan = CatalogReconcile::planProject($report);
        $this->assertSame('domain_country_mismatch', $plan['actions'][0]['kind']);

        $domain['serving_country'] = 'FR';
        $domain['tenant_shortuid'] = null;
        $report = CatalogReconcile::compare($catalog, $tenants, [$domain]);
        $this->assertSame(['domain_country_mismatch'], array_column($report['drifts'], 'kind'));

        $domain['tenant_shortuid'] = 'france01';
        $this->assertTrue(CatalogReconcile::compare($catalog, $tenants, [$domain])['ok']);
    }
}
