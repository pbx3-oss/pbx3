#!/usr/bin/env php
<?php
/**
 * Offline checks for apply-staticipv4.php (sail65 Save-time /32 add/remove).
 *
 * Run: php pbx3-1/opt/pbx3/scripts/tests/apply-staticipv4-test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$script = "$root/php/utilities/apply-staticipv4.php";
require_once $script;

$fail = 0;
function expect(string $label, bool $cond, string $detail = ''): void
{
	global $fail;
	if ($cond) {
		echo "OK   $label\n";
	} else {
		echo "FAIL $label" . ($detail !== '' ? " — $detail" : '') . "\n";
		$fail++;
	}
}

$work = sys_get_temp_dir() . '/pbx3-staticipv4-test-' . getmypid();
@mkdir($work, 0700, true);
$state = "$work/addrs";
$log = "$work/ip.log";
file_put_contents($state, "eth0 192.168.1.53/24\n");
file_put_contents($log, '');

$ipBin = "$work/ip";
file_put_contents($ipBin, <<<'SH'
#!/bin/sh
state="${PBX3_TEST_ADDR_STATE}"
log="${PBX3_TEST_IP_LOG}"
echo "$@" >> "$log"
if [ "$1" = "-o" ] && [ "$2" = "link" ]; then
	echo "1: lo: <LOOPBACK,UP,LOWER_UP>"
	echo "2: eth0: <BROADCAST,MULTICAST,UP,LOWER_UP>"
	exit 0
fi
if [ "$1" = "-4" ] && [ "$2" = "-o" ] && [ "$3" = "addr" ]; then
	n=1
	while read -r iface cidr; do
		[ -n "$iface" ] || continue
		echo "$n: $iface    inet $cidr brd 192.168.1.255 scope global $iface"
		n=$((n+1))
	done < "$state"
	exit 0
fi
if [ "$1" = "addr" ] && [ "$2" = "add" ]; then
	cidr="$3"
	iface="$5"
	echo "$iface $cidr" >> "$state"
	exit 0
fi
if [ "$1" = "addr" ] && [ "$2" = "del" ]; then
	cidr="$3"
	iface="$5"
	grep -v "^$iface $cidr$" "$state" > "$state.tmp" || true
	mv "$state.tmp" "$state"
	exit 0
fi
echo "unexpected ip args: $@" >&2
exit 1
SH
);
chmod($ipBin, 0700);

putenv('PBX3_IP_BIN=' . $ipBin);
putenv('PBX3_TEST_ADDR_STATE=' . $state);
putenv('PBX3_TEST_IP_LOG=' . $log);

$db = "$work/sqlite.db";
$pdo = new PDO('sqlite:' . $db);
$pdo->exec('CREATE TABLE globals (staticipv4 TEXT)');
$pdo->exec("INSERT INTO globals (staticipv4) VALUES ('192.168.1.40')");
putenv('PBX3_SYSDB=' . $db);

pbx3_staticipv4_apply('', '192.168.1.40');
$addrs = file_get_contents($state);
expect('add secondary /32', str_contains($addrs, 'eth0 192.168.1.40/32'), $addrs);

pbx3_staticipv4_apply('192.168.1.40', '192.168.1.41');
$addrs = file_get_contents($state);
expect('change removes old /32', !str_contains($addrs, '192.168.1.40/32'), $addrs);
expect('change adds new /32', str_contains($addrs, 'eth0 192.168.1.41/32'), $addrs);
expect('primary /24 kept', str_contains($addrs, 'eth0 192.168.1.53/24'), $addrs);

pbx3_staticipv4_apply('192.168.1.41', '');
$addrs = file_get_contents($state);
expect('clear removes secondary /32', !str_contains($addrs, '192.168.1.41/32'), $addrs);
expect('clear keeps primary /24', str_contains($addrs, 'eth0 192.168.1.53/24'), $addrs);

file_put_contents($state, "eth0 192.168.1.53/24\n");
pbx3_staticipv4_sync();
$addrs = file_get_contents($state);
expect('sync adds DB staticipv4', str_contains($addrs, 'eth0 192.168.1.40/32'), $addrs);

$rejected = false;
try {
	pbx3_staticipv4_apply('', '192.168.1.40; reboot');
} catch (InvalidArgumentException $e) {
	$rejected = true;
}
expect('rejects non-IPv4 new value', $rejected);

$cli = escapeshellarg($script);
$out = [];
$code = 0;
exec('PBX3_IP_BIN=' . escapeshellarg($ipBin) . ' PBX3_TEST_ADDR_STATE=' . escapeshellarg($state) . ' PBX3_TEST_IP_LOG=' . escapeshellarg($log) . ' php ' . $cli . ' --old ' . escapeshellarg('192.168.1.40') . ' --new ' . escapeshellarg('') . ' 2>&1', $out, $code);
expect('cli clear exits 0', $code === 0, implode("\n", $out));

passthru('rm -rf ' . escapeshellarg($work));
exit($fail === 0 ? 0 : 1);
