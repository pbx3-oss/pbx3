<?php
// Offline test for generated trunk P-Asserted-Identity settings.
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

$m = $ref->getMethod('applyTrunkPai');
$m->setAccessible(true);
$failed = 0;
$check = static function (bool $ok, string $name) use (&$failed): void {
    echo ($ok ? 'ok: ' : 'FAIL: ').$name."\n";
    if (! $ok) $failed++;
};
foreach (['pjsip_trunk_trusted.tmpl', 'pjsip_trunk_sndreg.tmpl', 'pjsip_trunk_rcvreg.tmpl'] as $file) {
    $template = file_get_contents($root.'/etc/asterisk/templates/'.$file);
    $run = static fn (array $row, ?string $buffer = null): string =>
        $m->invoke($gen, $buffer ?? $template, $row + ['pkey' => 'Simulated']);
    $check($run([]) === $template, "$file older database unchanged");
    $check($run(['send_pai' => null]) === $template, "$file default unchanged");
    $enabled = $run(['send_pai' => 'YES']);
    $check(substr_count($enabled, 'send_pai=no') === 1 &&
        substr_count($enabled, 'trust_id_outbound=yes') === 1 &&
        preg_match('/type=endpoint\nsend_pai=no\ntrust_id_outbound=yes/', $enabled) === 1,
        "$file injects split PAI from dialplan on serving-country trunks");
    $overlay = str_replace("type=endpoint\n", "type=endpoint\nsend_pai=yes\n", $template);
    $check($run(['send_pai' => null], $overlay) === $overlay, "$file preserves existing overlay");
    $disabled = $run(['send_pai' => 'NO'], $overlay);
    $check(substr_count($disabled, 'send_pai=no') === 1 && ! str_contains($disabled, 'send_pai=yes'),
        "$file explicit setting overrides overlay");
}
$egress = file_get_contents($root.'/etc/asterisk/templates/pjsip_trunk_egress.tmpl');
$enabled = $m->invoke($gen, $egress, ['pkey' => 'Egress']);
if ($fleet) {
    $check(substr_count($enabled, 'send_pai=no') === 1 &&
        substr_count($enabled, 'trust_id_outbound=yes') === 1,
        'fleet Egress sends split identity to SBC');
    $overlay = str_replace("type=endpoint\n", "type=endpoint\nsend_pai=no\n", $egress);
    $check($m->invoke($gen, $overlay, ['pkey' => 'Egress']) === $overlay, 'fleet overlay preserved');
    $db->exec('UPDATE cluster SET serving_country=NULL');
    $check($m->invoke($gen, $egress, ['pkey' => 'Egress']) === $egress, 'legacy fleet unchanged');
} else {
    $check($enabled === $egress, 'solo Egress name does not enable PAI automatically');
}
$check(str_contains($source, 'PJSIP_PARSE_URI(\\${CHANNEL(pjsip,remote_uri)},host)'),
    'PAID host is parsed from the remote URI');
exit($failed ? 1 : 0);
