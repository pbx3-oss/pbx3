#!/usr/bin/env php
<?php
/**
 * Offline GenAst checks for 0y Pass 2 Erroneous items that land in pbx3:
 *   - SYSPASS exported from default cluster.syspass (not globals.syspass)
 *   - Inactive tenants skipped in genExtensionsEndpoints / phones / queues / voicemail / Ingress
 *
 * Run: php pbx3-1/opt/pbx3/scripts/tests/genclass-0y-pass2-erroneous-test.php
 */
$root = dirname(__DIR__, 2);
$genClass = "$root/php/classes/GenClass.php";
$helpSql = "$root/db/db_sql/sqlite_message.sql";
$helpUpdate = "$root/db/db_sql/sqlite_update_0y_pass2_help.sql";

$fail = 0;
function expect($label, $cond) {
	global $fail;
	if ($cond) {
		echo "OK  $label\n";
	} else {
		echo "FAIL $label\n";
		$fail++;
	}
}

$src = file_get_contents($genClass);
$help = file_get_contents($helpSql);
$upd = file_get_contents($helpUpdate);

expect('clusterRowIsActive helper exists', strpos($src, 'function clusterRowIsActive') !== false);
expect('tenantIdentifierIsActive helper exists', strpos($src, 'function tenantIdentifierIsActive') !== false);
expect('SYSPASS sourced from default cluster syspass', strpos($src, "(\$crow['pkey'] ?? '') === 'default'") !== false
	&& strpos($src, "\$name === 'syspass'") !== false);
expect('genExtensionsGlobals does not read globals.syspass for SYSPASS', !preg_match('/\$this->globals\[[\'"]syspass[\'"]\]/', $src));
expect('displayglobals omits unused globals.operator', !preg_match('/\$displayglobals\s*=\s*array\([^)]*"operator"/', $src));
expect('displayglobals omits unused globals.sysop', !preg_match('/\$displayglobals\s*=\s*array\([^)]*"sysop"/', $src));
expect('genExtensionsEndpoints skips inactive tenants', preg_match('/function genExtensionsEndpoints\(\)\s*\{[\s\S]*?clusterRowIsActive\(\$row\)/', $src) === 1);
expect('PJSIP phones skip inactive tenants', substr_count($src, "tenantIdentifierIsActive(\$row['cluster'] ?? '')") >= 2);
expect('queues skip inactive tenants', strpos($src, 'function genQueues') !== false
	&& preg_match('/function genQueues\(\)[\s\S]*?tenantIdentifierIsActive\(\$row\[\'cluster\'\]/', $src) === 1);
expect('voicemail skip inactive tenants', preg_match('/function genVmail\(\)[\s\S]*?tenantIdentifierIsActive/', $src) === 1);
expect('Ingress skips inactive tenant DIDs', preg_match('/from inroutes[\s\S]*?tenantIdentifierIsActive\(\$row\[\'cluster\'\]/', $src) === 1);
expect('sqlite_message play_busy help has no SIGNAL', strpos($help, "pkey,displayname,htext) values ('play_busy'") !== false
	&& !preg_match("/values \\('play_busy'[^\\n]*SIGNAL/", $help));
expect('sqlite_message play_congested help has no SIGNAL', !preg_match("/values \\('play_congested'[^\\n]*SIGNAL/", $help));
expect('help UPDATE SQL rewrites play_busy', strpos($upd, "WHERE pkey='play_busy'") !== false);
expect('help UPDATE SQL rewrites play_congested', strpos($upd, "WHERE pkey='play_congested'") !== false);

exit($fail === 0 ? 0 : 1);
