<?php
// Offline test for generated +E.164, local dialing and queue entries.
putenv('PBX3_FLEET_MODE=0');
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
$db->exec("INSERT INTO cluster(id,pkey,shortuid,serving_country,localarea,localdplan) VALUES
 ('1','country','country1','GB','01924','_9XXXXX'),
 ('2','legacy','legacy01',NULL,'01924','_9XXXXX'),
 ('3','explicit','explicit1','GB',NULL,NULL)");
$db->exec("INSERT INTO route(id,pkey,cluster,active,dialplan) VALUES
 ('r1','R1','country1','YES','_0XXX. _00XX.'),
 ('r2','R2','legacy01','YES','_0XXX.'),
 ('r3','R3','explicit1','YES','_+X.')");
$db->exec("INSERT INTO queue(id,pkey,shortuid,cluster,name,description,options,devicerec,greetnum,outcome) VALUES
 ('q1','700','queue001','country1','Q1','','','None','None','+442079460900'),
 ('q2','701','queue002','legacy01','Q2','','','None','None','1101')");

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

$country = contextOutput($out, 'country1');
$legacy = contextOutput($out, 'legacy01');
$explicit = contextOutput($out, 'explicit1');
$checks = [
    [str_contains($country, '_+X.,1,agi(pbx3cagi,E164Dial,,country1'), 'country +E.164 route'],
    [str_contains($country, '_9XXXXX,1,agi(pbx3cagi,LocalDial,,country1'), 'country local dialing'],
    [str_contains($country, 'Set(__PBX3_FWD_TENANT=country1)'), 'country queue owner'],
    [str_contains($country, 'GoTo(+442079460900,1)'), 'country queue +E.164 outcome'],
    [! str_contains($legacy, 'E164Dial') && ! str_contains($legacy, 'LocalDial'), 'legacy routes preserved'],
    [str_contains($legacy, '_9XXXXX,1,GoTo(01924${EXTEN},1)'), 'legacy local dialing'],
    [! str_contains($legacy, 'PBX3_FWD_TENANT'), 'legacy queue preserved'],
    [substr_count($explicit, '_+X.,1,') === 1 && str_contains($explicit, 'OutRoute,R3'), 'explicit +E.164 route preserved'],
];
$failed = 0;
foreach ($checks as [$ok, $name]) {
    echo ($ok ? 'ok: ' : 'FAIL: ').$name."\n";
    if (! $ok) {
        $failed++;
    }
}
exit($failed ? 1 : 0);
