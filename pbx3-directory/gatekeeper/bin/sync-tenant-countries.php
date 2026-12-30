#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Synchronize tenant countries from home nodes to the fleet catalog and edge.
 *
 *   php bin/sync-tenant-countries.php [--tenant=SHORTUID]          preview
 *   php bin/sync-tenant-countries.php [--tenant=SHORTUID] --confirm
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Pbx3\Gatekeeper\Env;
use Pbx3\Gatekeeper\S3Registrar;
use Pbx3\Gatekeeper\SbcFleetClient;
use Pbx3\Gatekeeper\TenantCountrySync;

Env::load(dirname(__DIR__).'/.env');

$confirm = false;
$only = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--confirm') {
        $confirm = true;
    } elseif (preg_match('/^--tenant=([a-z0-9]+)$/D', $arg, $m)) {
        $only = $m[1];
    } else {
        fwrite(STDERR, "Usage: php bin/sync-tenant-countries.php [--tenant=SHORTUID] [--confirm]\n");
        exit(1);
    }
}

try {
    $registrar = new S3Registrar();
    $sync = new TenantCountrySync($registrar, new SbcFleetClient());
    $tenants = [];
    if ($only !== null) {
        $tenants[] = $only;
    } else {
        foreach ($registrar->listTenants() as $meta) {
            if (strtolower((string) ($meta['status'] ?? 'active')) === 'decommissioned') {
                continue;
            }
            $id = strtolower((string) ($meta['shortuid'] ?? $meta['tenant_shortuid'] ?? ''));
            if ($id !== '') {
                $tenants[] = $id;
            }
        }
    }
    $failed = false;
    foreach ($tenants as $id) {
        try {
            $result = $sync->sync($id, ! $confirm);
        } catch (Throwable $e) {
            $result = ['ok' => false, 'shortuid' => $id, 'error' => $e->getMessage()];
        }
        if (empty($result['ok'])) {
            $failed = true;
        }
        echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    }
    exit($failed ? 2 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'sync-tenant-countries failed: '.$e->getMessage()."\n");
    exit(1);
}
