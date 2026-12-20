#!/usr/bin/env php
<?php
/**
 * Offline checks: cluster.countrycode (dial) → indications.conf country=.
 *
 * Run: php pbx3-1/opt/pbx3/scripts/tests/indications-countrycode-test.php
 */
$root = dirname(__DIR__, 2);
require_once $root . '/php/classes/IndicationsCountry.php';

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

$sample = <<<'CONF'
[general]
country=us ; default location

[uk]
description = United Kingdom

[us]
description = United States
CONF;

expect('44 maps to uk', IndicationsCountry::zoneForDialCode(44) === 'uk');
expect('1 maps to us', IndicationsCountry::zoneForDialCode('1') === 'us');
expect('empty defaults to uk', IndicationsCountry::zoneForDialCode('') === 'uk');
expect('353 unmapped', IndicationsCountry::zoneForDialCode(353) === null);

$rewritten = IndicationsCountry::rewriteContents($sample, 'uk');
expect('rewrite us→uk keeps comment', is_string($rewritten) && strpos($rewritten, 'country=uk ; default location') !== false);
expect('rewrite no-op when already uk', IndicationsCountry::rewriteContents($rewritten, 'uk') === null);
expect('missing zone skipped', IndicationsCountry::rewriteContents($sample, 'ie') === null);

$tmp = tempnam(sys_get_temp_dir(), 'ind');
file_put_contents($tmp, $sample);
$applied = IndicationsCountry::applyToFile($tmp, 44);
$after = file_get_contents($tmp);
expect('apply writes uk', $applied['changed'] === true && $applied['zone'] === 'uk' && strpos($after, 'country=uk') !== false);
$again = IndicationsCountry::applyToFile($tmp, 44);
expect('second apply is already set', $again['changed'] === false && $again['reason'] === 'already set');
$skip = IndicationsCountry::applyToFile($tmp, 353);
expect('unmapped leaves file', $skip['changed'] === false && strpos(file_get_contents($tmp), 'country=uk') !== false);
unlink($tmp);

expect(
	'default tenant dial code',
	IndicationsCountry::defaultTenantDialCode([
		['pkey' => 'acme', 'countrycode' => 1],
		['pkey' => 'default', 'countrycode' => 44],
	]) == 44
);
expect(
	'missing default falls back to 44',
	IndicationsCountry::defaultTenantDialCode([['pkey' => 'acme', 'countrycode' => 1]]) == 44
);

$gen = file_get_contents($root . '/php/classes/GenClass.php');
expect('GenClass applies indications on Commit', strpos($gen, 'applyIndicationsCountry') !== false);
$help = file_get_contents($root . '/db/db_sql/sqlite_message.sql');
$upd = file_get_contents($root . '/db/db_sql/sqlite_update_0y_countrycode_help.sql');
expect('seed help mentions indications.conf', strpos($help, 'indications.conf') !== false);
expect('UPDATE SQL rewrites countrycode help', strpos($upd, "WHERE pkey='countrycode'") !== false);

exit($fail === 0 ? 0 : 1);
