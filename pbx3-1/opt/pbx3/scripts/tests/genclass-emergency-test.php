<?php
// Offline test for generated tenant emergency numbers and service codes.
$fleet = in_array('--fleet', $argv, true);
putenv('PBX3_FLEET_MODE='.($fleet ? '1' : '0'));
$root = dirname(__DIR__, 2);
require $root.'/php/config.php';
if (! defined('SOUNDIR')) {
    define('SOUNDIR', '/usr/share/asterisk/sounds/');
}
$source = file_get_contents($root.'/php/classes/GenClass.php');
$start = strpos($source, 'class genAsteriskObjects');
if ($start === false) {
    fwrite(STDERR, "Generator class not found\n");
    exit(1);
}
require $root.'/php/classes/IndicationsCountry.php';
eval(substr($source, $start));

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
foreach (['sqlite_create_instance.sql', 'sqlite_create_tenant.sql'] as $f) {
    $db->exec(file_get_contents($root.'/db/db_sql/'.$f));
}
$db->exec("INSERT INTO cluster(id,pkey,shortuid,serving_country,emergency) VALUES
 ('1','france','france01','FR','15 17 18 112'),
 ('2','legacy','legacy01',NULL,'999 112 911'),
 ('3','empty','empty001','GB',''),
 ('4','fallback','fallbk01','GB',NULL)");
$db->exec("DELETE FROM globals");
$db->exec("INSERT INTO globals(pkey,emergency) VALUES ('global','999 112')");
$db->exec("INSERT INTO trunks(id,pkey,cluster,active,cos_map) VALUES
 ('t1','Simulated','france01','YES','118 *31 112 101 02079460000=+442079460000'),
 ('t2','Egress','france01','YES','119'),
 ('t3','Legacy','legacy01','YES','118'),
 ('t4','Fourth','france01','YES','123')");
$db->exec("INSERT INTO route(id,pkey,cluster,active,dialplan,path1,path4) VALUES
 ('r1','MainOut','france01','YES','_0XXX.', '".($fleet ? 'Egress' : 'Simulated')."','Fourth'),
 ('r2','LegacyOut','legacy01','YES','_0XXX.','Legacy','None')");
$db->exec("INSERT INTO ipphone(id,pkey,shortuid,cluster,active) VALUES
 ('p1','15','phone015','france01','YES'),
 ('p2','101','phone101','france01','YES'),
 ('p3','999','phone999','legacy01','YES')");

$ref = new ReflectionClass('genAsteriskObjects');
$gen = $ref->newInstanceWithoutConstructor();
foreach (['dbh' => $db, 'cluster' => $db->query('SELECT * FROM cluster ORDER BY id')->fetchAll(), 'OUT' => ''] as $k => $v) {
    $p = $ref->getProperty($k);
    $p->setAccessible(true);
    $p->setValue($gen, $v);
}
$m = $ref->getMethod('genExtensionsEndpoints');
$m->setAccessible(true);
$result = $m->invoke($gen);
if (is_string($result) && $result !== '') {
    fwrite(STDERR, $result."\n");
    exit(1);
}
$p = $ref->getProperty('OUT');
$p->setAccessible(true);
$out = $p->getValue($gen);

function contextOutput(string $out, string $name): string
{
    $start = strpos($out, '['.$name.']');
    if ($start === false) {
        throw new RuntimeException("Missing context $name");
    }
    $rest = substr($out, $start + strlen($name) + 2);
    if (preg_match('/^\[[^\]]+\]/m', $rest, $m, PREG_OFFSET_CAPTURE)) {
        return substr($rest, 0, $m[0][1]);
    }

    return $rest;
}

$fr = contextOutput($out, 'france01');
$legacy = contextOutput($out, 'legacy01');
$empty = contextOutput($out, 'empty001');
$fallback = contextOutput($out, 'fallbk01');
$entry = static fn (string $ctx, string $n): array => preg_match_all(
    '/^\s*exten\s*=>\s*'.preg_quote($n, '/').',1,(.*)$/m', $ctx, $matches
) ? $matches[1] : [];

$checks = [];
foreach (['15', '17', '18', '112'] as $n) {
    $e = $entry($fr, $n);
    $checks[] = [count($e) === 1 && str_contains($e[0], 'EmergencyDial,,france01'), "France {$n} has one emergency entry"];
}
$checks[] = [$entry($fr, '999') === [], 'tenant list overrides global emergency list'];
$checks[] = [$entry($fr, '101') !== [] && ! str_contains(implode('', $entry($fr, '101')), 'OutRoute'), 'existing extension preserved for service code'];
$checks[] = [! str_contains($legacy, 'EmergencyDial') && ! str_contains($legacy, 'Non-emergency service codes'), 'legacy tenant unchanged'];
$checks[] = [! str_contains($empty, 'EmergencyDial'), 'explicit empty emergency list preserved'];
$checks[] = [count($entry($fallback, '999')) === 1 && str_contains($entry($fallback, '999')[0], 'EmergencyDial'), 'NULL tenant list uses global list'];
if ($fleet) {
    $checks[] = [str_contains(implode('', $entry($fr, '119')), 'OutRoute,MainOut,france01'), 'fleet service code uses ordinary route'];
    $checks[] = [$entry($fr, '118') === [], 'fleet ignores service codes on other trunks'];
} else {
    foreach (['118', '*31', '123'] as $n) {
        $checks[] = [str_contains(implode('', $entry($fr, $n)), 'OutRoute,MainOut,france01'), "service code {$n} uses ordinary route"];
    }
    $checks[] = [$entry($fr, '02079460000') === [], 'ordinary CoS mapping does not create a service code'];
}
$failed = 0;
foreach ($checks as [$ok, $name]) {
    echo ($ok ? 'ok: ' : 'FAIL: ').$name."\n";
    if (! $ok) {
        $failed++;
    }
}
exit($failed ? 1 : 0);
