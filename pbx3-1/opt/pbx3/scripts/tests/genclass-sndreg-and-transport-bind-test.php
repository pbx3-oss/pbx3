#!/usr/bin/env php
<?php
/**
 * Offline checks for TODO 0w (PJSIP SND trunk auth + overlay) and
 * TODO 0x (PJSIP transport staticipv4 bind + restart detection).
 *
 * Loads the real HelperClass::mergePjsipPhoneOverlay and GenClass transport /
 * xlate methods using temporary files and a fake `ip` binary on PATH.
 *
 * Run: php pbx3-1/opt/pbx3/scripts/tests/genclass-sndreg-and-transport-bind-test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$tmplDir = "$root/etc/asterisk/templates";
$genClassPath = "$root/php/classes/GenClass.php";
$helperClassPath = "$root/php/classes/HelperClass.php";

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

$workdir = sys_get_temp_dir() . '/pbx3-0w-0x-' . bin2hex(random_bytes(4));
$binDir = "$workdir/bin";
mkdir($binDir, 0700, true);
$tmplCopy = "$workdir/pjsip_transport.tmpl";
$outTransport = "$workdir/pjsip_transport.conf";
$fakeIp = "$binDir/ip";
file_put_contents($fakeIp, "#!/bin/sh\nprintf '%s\\n' \"\${FAKE_IP_ADDR_OUTPUT:-}\"\n");
chmod($fakeIp, 0755);

$origPath = getenv('PATH') ?: '';
putenv("PATH=$binDir:$origPath");
putenv('PBX3_FLEET_MODE=0');

define('PJSIP_TRANSPORT_TEMPLATE', $tmplCopy);
define('PJSIP_TRANSPORT', $outTransport);

require_once $helperClassPath;

// Load GenClass without /opt/pbx3 config/nethelper requires.
$genSrc = file_get_contents($genClassPath);
$genStripped = preg_replace('/^\s*require_once\s+.*;\s*$/m', '', $genSrc);
$genTmp = "$workdir/GenClass.test.php";
file_put_contents($genTmp, $genStripped);
require_once $genTmp;

try {
	// --- 0w: trunk templates ---
	$snd = file_get_contents("$tmplDir/pjsip_trunk_sndreg.tmpl");
	$rcv = file_get_contents("$tmplDir/pjsip_trunk_rcvreg.tmpl");
	$trusted = file_get_contents("$tmplDir/pjsip_trunk_trusted.tmpl");
	$egress = file_get_contents("$tmplDir/pjsip_trunk_egress.tmpl");

	expect('0w sndreg has no bare auth=$trunk', !preg_match('/^auth=/m', $snd));
	expect('0w sndreg has outbound_auth=$trunk in endpoint', (bool) preg_match('/^type=endpoint\b[\s\S]*?^outbound_auth=\$trunk\s*$/m', explode("\n\n", $snd)[0]));
	expect('0w sndreg registration keeps outbound_auth=$trunk', preg_match_all('/^outbound_auth=\$trunk\s*$/m', $snd) === 2);
	expect('0w rcvreg keeps auth=$trunk', (bool) preg_match('/^auth=\$trunk\s*$/m', $rcv));
	expect('0w trusted has no auth/outbound_auth', !preg_match('/^(?:outbound_)?auth=/m', $trusted));
	expect('0w egress has no auth/outbound_auth', !preg_match('/^(?:outbound_)?auth=/m', $egress));

	// --- 0w: trunks.pjsip_overlay from_user / from_domain merge + xlate ---
	$realHelper = new helper();
	$mergeRef = new ReflectionMethod($realHelper, 'mergePjsipPhoneOverlay');

	$stubHelper = new class {
		public array $cmds = [];
		public array $logs = [];
		public function request_syscmd(string $cmd): string
		{
			$this->cmds[] = $cmd;
			if (preg_match('/^\/bin\/touch\s+(.+?)\s+>/', $cmd, $m)) {
				$path = trim($m[1], "'\"");
				@touch($path);
			}
			return '';
		}
		public function logit(string $msg, int $level = 0): void
		{
			$this->logs[] = [$level, $msg];
		}
	};
	$stubNet = new class {
		public function get_externip(): string
		{
			return '198.51.100.10';
		}
	};

	$gen = new genAsteriskObjects();
	$setProp = static function (object $obj, string $name, mixed $val): void {
		$p = new ReflectionProperty($obj, $name);
		$p->setValue($obj, $val);
	};
	$getProp = static function (object $obj, string $name): mixed {
		$p = new ReflectionProperty($obj, $name);
		return $p->getValue($obj);
	};
	$setProp($gen, 'helper', $stubHelper);
	$setProp($gen, 'nethelper', $stubNet);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => null]);
	$setProp($gen, 'cosDefaultLoaded', true);

	$xlateRef = new ReflectionMethod($gen, 'xlatePjsipBuff');
	$trunkRow = [
		'pkey' => 'mytrunk',
		'shortuid' => 'trk001',
		'cluster' => 'default',
		'host' => 'sip.provider.example',
		'password' => 'secretpw',
		'transport' => 'udp',
		'privileged' => 'NO',
	];

	// Literal overlay
	$overlayLiteral = "[mytrunk]\ntype=endpoint\nfrom_user=acct123\nfrom_domain=sip.provider.example\n";
	$mergedLit = $mergeRef->invoke($realHelper, $snd, $overlayLiteral);
	$xlateRef->invokeArgs($gen, [&$mergedLit, $trunkRow]);
	expect('0w overlay literal keeps outbound_auth=mytrunk', (bool) preg_match('/^outbound_auth=mytrunk$/m', $mergedLit));
	expect('0w overlay literal adds from_user=acct123', (bool) preg_match('/^from_user=acct123$/m', $mergedLit));
	expect('0w overlay literal adds from_domain', (bool) preg_match('/^from_domain=sip\.provider\.example$/m', $mergedLit));
	expect('0w overlay literal has no bare auth=', !preg_match('/^auth=/m', $mergedLit));

	// Variable overlay (pre-xlate)
	$overlayVars = "[\$trunk]\ntype=endpoint\nfrom_user=\$username\nfrom_domain=\$host\n";
	$mergedVars = $mergeRef->invoke($realHelper, $snd, $overlayVars);
	$xlateRef->invokeArgs($gen, [&$mergedVars, $trunkRow]);
	expect('0w overlay vars xlate from_user', (bool) preg_match('/^from_user=mytrunk$/m', $mergedVars));
	expect('0w overlay vars xlate from_domain', (bool) preg_match('/^from_domain=sip\.provider\.example$/m', $mergedVars));

	// --- 0x: genPjsipTransport + getPjsipBindAddr + restartAsterisk ---
	$genTransportRef = new ReflectionMethod($gen, 'genPjsipTransport');
	$getBindAddrRef = new ReflectionMethod($gen, 'getPjsipBindAddr');
	$getBindLinesRef = new ReflectionMethod($gen, 'getBindLines');

	copy("$tmplDir/pjsip_transport.tmpl", $tmplCopy);
	$fakeIfaces = "1: lo    inet 127.0.0.1/8 scope host lo\n2: eth0    inet 192.0.2.10/24 brd 192.0.2.255 scope global dynamic eth0\n2: eth0    inet 192.0.2.72/32 scope global eth0";
	putenv("FAKE_IP_ADDR_OUTPUT=$fakeIfaces");

	// Case 1: first-time generation (no prior file) — no restart
	$setProp($gen, 'restartAsterisk', false);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => '']);
	$genTransportRef->invoke($gen);
	$c1 = file_get_contents($outTransport);
	expect('0x initial run binds 0.0.0.0:5060 (udp+tcp)', preg_match_all('/^bind=0\.0\.0\.0:5060$/m', $c1) === 2);
	expect('0x initial run leaves wss 0.0.0.0:8089', (bool) preg_match('/^bind=0\.0\.0\.0:8089$/m', $c1));
	expect('0x initial run leaves commented tls alone', (bool) preg_match('/^;bind=0\.0\.0\.0:5061$/m', $c1));
	expect('0x initial run does not request restart', $getProp($gen, 'restartAsterisk') === false);

	// Case 2: set staticipv4 present on interface -> binds udp/tcp, keeps wss, sets restart
	$setProp($gen, 'restartAsterisk', false);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => '192.0.2.72']);
	$genTransportRef->invoke($gen);
	$c2 = file_get_contents($outTransport);
	expect('0x staticipv4 binds udp+tcp to 192.0.2.72:5060', preg_match_all('/^bind=192\.0\.2\.72:5060$/m', $c2) === 2, $c2);
	expect('0x staticipv4 leaves wss 0.0.0.0:8089', (bool) preg_match('/^bind=0\.0\.0\.0:8089$/m', $c2));
	expect('0x staticipv4 leaves commented tls alone', (bool) preg_match('/^;bind=0\.0\.0\.0:5061$/m', $c2));
	expect('0x staticipv4 change triggers restart', $getProp($gen, 'restartAsterisk') === true);

	// Case 3: unchanged re-run -> no restart
	$setProp($gen, 'restartAsterisk', false);
	$genTransportRef->invoke($gen);
	expect('0x unchanged bind does not trigger restart', $getProp($gen, 'restartAsterisk') === false);

	// Case 4: partial IP prefix mismatch -> fallback to 0.0.0.0, logs warning, triggers restart
	$stubHelper->logs = [];
	$setProp($gen, 'restartAsterisk', false);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => '192.0.2.7']);
	$genTransportRef->invoke($gen);
	$c4 = file_get_contents($outTransport);
	expect('0x partial IP prefix falls back to 0.0.0.0', preg_match_all('/^bind=0\.0\.0\.0:5060$/m', $c4) === 2);
	expect('0x missing IP logs warning', count($stubHelper->logs) === 1 && str_contains($stubHelper->logs[0][1], '192.0.2.7'));
	expect('0x fallback from static to 0.0.0.0 triggers restart', $getProp($gen, 'restartAsterisk') === true);

	// Case 5: invalid IPv4 / IPv6 / whitespace
	foreach (['not-an-ip', '::1', '999.0.0.1', ''] as $bad) {
		$setProp($gen, 'globals', ['staticipv4' => $bad]);
		expect("0x invalid '$bad' returns 0.0.0.0", $getBindAddrRef->invoke($gen) === '0.0.0.0');
	}
	$setProp($gen, 'globals', ['staticipv4' => ' 192.0.2.72 ']);
	expect('0x trimmed valid IPv4 returns 192.0.2.72', $getBindAddrRef->invoke($gen) === '192.0.2.72');

	// Case 6: uncommented [transport-tls], custom port, previously hardcoded IP
	$customTmpl = <<<'CONF'
[networks](!)
local_net=10.0.0.0/8

[transport-udp](networks)
type=transport
protocol=udp
bind=192.0.2.99:5160

[transport-tcp](networks)
type=transport
protocol=tcp
bind=0.0.0.0:5060

[transport-tls](networks)
type=transport
protocol=tls
bind=0.0.0.0:5061

[transport-wss](networks)
type=transport
protocol=wss
bind=0.0.0.0:8089
CONF;
	file_put_contents($tmplCopy, $customTmpl);
	$setProp($gen, 'restartAsterisk', false);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => '192.0.2.72']);
	$genTransportRef->invoke($gen);
	$c6 = file_get_contents($outTransport);
	expect('0x custom udp port rewritten', (bool) preg_match('/^bind=192\.0\.2\.72:5160$/m', $c6));
	expect('0x tcp rewritten', (bool) preg_match('/^bind=192\.0\.2\.72:5060$/m', $c6));
	expect('0x uncommented tls rewritten', (bool) preg_match('/^bind=192\.0\.2\.72:5061$/m', $c6));
	expect('0x wss still 0.0.0.0:8089', (bool) preg_match('/^bind=0\.0\.0\.0:8089$/m', $c6));
	expect('0x custom template change triggers restart', $getProp($gen, 'restartAsterisk') === true);

	// Clear staticipv4 -> reverts all three to 0.0.0.0:*
	$setProp($gen, 'restartAsterisk', false);
	$setProp($gen, 'globals', ['sendedomain' => 'NO', 'staticipv4' => null]);
	$genTransportRef->invoke($gen);
	$c6b = file_get_contents($outTransport);
	expect('0x clear reverts udp/tcp/tls to 0.0.0.0', $getBindLinesRef->invoke($gen, $c6b) === [
		'bind=0.0.0.0:5160',
		'bind=0.0.0.0:5060',
		'bind=0.0.0.0:5061',
		'bind=0.0.0.0:8089',
	]);
	expect('0x clear triggers restart', $getProp($gen, 'restartAsterisk') === true);

	// Case 7: genAsterisk source uses core restart when convenient on restartAsterisk
	expect('0x genAsterisk calls core restart when convenient', str_contains($genSrc, "core restart when convenient"));
	expect('0x genAsterisk resets restartAsterisk', str_contains($genSrc, '$this->restartAsterisk = false;'));
	expect('0x genAsterisk checks restartAsterisk before reload', (bool) preg_match('/if\s*\(\$this->restartAsterisk\)[\s\S]*?core restart when convenient[\s\S]*?else[\s\S]*?-rx \'reload\'/', $genSrc));
} finally {
	putenv("PATH=$origPath");
	putenv('FAKE_IP_ADDR_OUTPUT');
	putenv('PBX3_FLEET_MODE');
	array_map('unlink', glob("$binDir/*") ?: []);
	@rmdir($binDir);
	array_map('unlink', glob("$workdir/*") ?: []);
	@rmdir($workdir);
}

if ($fail > 0) {
	fwrite(STDERR, "\n$fail check(s) FAILED\n");
	exit(1);
}
echo "\nAll checks passed.\n";
