<?php
// Offline GenAst checks for fleet SbcDomainRoute receive paths.
putenv('PBX3_FLEET_MODE=1');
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
$db->exec("INSERT INTO cluster(id,pkey,shortuid,fqdn,serving_country,emergency) VALUES
 ('1','france','france01','france01.example.com','FR','15 17 18 112')");
$db->exec("DELETE FROM globals");
$db->exec("INSERT INTO globals(pkey,fqdn,emergency) VALUES ('global','home.example.com','999 112')");
$db->exec("INSERT INTO trunks(id,pkey,cluster,active) VALUES
 ('t2','Egress','france01','YES')");
$db->exec("INSERT INTO route(id,pkey,cluster,active,dialplan,path1) VALUES
 ('r1','MainOut','france01','YES','_0XXX. _00XX.','Egress')");

$ref = new ReflectionClass('genAsteriskObjects');
$gen = $ref->newInstanceWithoutConstructor();
foreach (['dbh' => $db, 'cluster' => $db->query('SELECT * FROM cluster ORDER BY id')->fetchAll(), 'OUT' => ''] as $k => $v) {
    $p = $ref->getProperty($k);
    $p->setAccessible(true);
    $p->setValue($gen, $v);
}
$m = $ref->getMethod('genExtensionsFromPeers');
$m->setAccessible(true);
$result = $m->invoke($gen);
if (is_string($result) && $result !== '') {
    fwrite(STDERR, $result."\n");
    exit(1);
}
$p = $ref->getProperty('OUT');
$p->setAccessible(true);
$out = $p->getValue($gen);

$start = strpos($out, '[SbcDomainRoute]');
if ($start === false) {
    fwrite(STDERR, "Missing SbcDomainRoute\n");
    exit(1);
}
$rest = substr($out, $start);
if (preg_match('/^\[[^\]]+\]/m', substr($rest, 1), $m, PREG_OFFSET_CAPTURE)) {
    $sbr = substr($rest, 0, $m[0][1] + 1);
} else {
    $sbr = $rest;
}

$checks = [];
$checks[] = [str_contains($sbr, 'exten => _+X.,1,NoOp(SBC plus route ${EXTEN})'), 'plus route is host-aware'];
$checks[] = [str_contains($sbr, 'GotoIf($["${PBX3_RURI_HOST}"="france01.example.com"]?sbr_plus_tenant)'), 'tenant FQDN plus dial stays in tenant'];
$checks[] = [str_contains($sbr, 'Goto(Ingress,${EXTEN},1)'), 'non-tenant plus dial still goes to Ingress'];
$checks[] = [str_contains($sbr, 'exten => _XXX,1,NoOp(SBC domain route ${EXTEN})'), 'site-dial keeps 3-digit pattern'];
$checks[] = [str_contains($sbr, 'Set(__PBX3_SITE_DIAL=YES)'), 'site-dial still sets SITE_DIAL'];
$checks[] = [str_contains($sbr, 'exten => _XX,1,NoOp(SBC tenant dial ${EXTEN})'), '2-digit emergency can enter tenant'];
$checks[] = [str_contains($sbr, 'exten => _XXXXXX,1,NoOp(SBC tenant dial ${EXTEN})'), '6-digit service codes can enter tenant'];
$checks[] = [str_contains($sbr, 'exten => _XXXXXX.,1,NoOp(SBC tenant dial ${EXTEN})'), 'national/IDD length can enter tenant'];
$checks[] = [str_contains($sbr, 'GotoIf($["${PBX3_RURI_HOST}"="france01.example.com"]?france01,${EXTEN},1)'), 'tenant FQDN maps to france01'];
$checks[] = [! preg_match('/exten => _X\./', $sbr), 'open _X. is still absent'];
$checks[] = [! str_contains($sbr, 'exten => _+X.,1,Goto(Ingress,${EXTEN},1)'), 'plus dial is not an unconditional Ingress jump'];

$failed = 0;
foreach ($checks as [$ok, $name]) {
    echo ($ok ? 'ok: ' : 'FAIL: ').$name."\n";
    if (! $ok) {
        $failed++;
    }
}
if ($failed) {
    fwrite(STDERR, $sbr."\n");
}
exit($failed ? 1 : 0);
