#!/usr/bin/env php
<?php
/**
 * Offline GenAst CoS checks after +E.164 CAGI deny (no Asterisk /opt required).
 *
 * 1) Source shape: phones use tenant $cos_context; no COS_* emit.
 * 2) Profile convert still fingerprints junctions.
 * 3) convert-cos-e164-prefixes rewrites legacy Asterisk tokens.
 *
 * Run: php pbx3-1/opt/pbx3/scripts/tests/genclass-cos-profiles-test.php
 */
$root = dirname(__DIR__, 2);
$genClass = "$root/php/classes/GenClass.php";
$phoneTmpl = "$root/etc/asterisk/templates/pjsip_phone.tmpl";
$webrtcTmpl = "$root/etc/asterisk/templates/pjsip_webrtc.tmpl";
$apply = "$root/scripts/apply-sqlite-add-cos-profiles.sh";
$convert = "$root/scripts/convert-cos-profiles.sh";
$e164 = "$root/scripts/convert-cos-e164-prefixes.php";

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
expect('no per-phone opencos emit', strpos($src, 'opencos]') === false);
expect('no per-phone closedcos emit', strpos($src, 'closedcos]') === false);
expect('no CALLERID opencos dispatch', strpos($src, 'CALLERID(num)}opencos') === false);
expect('no COS_ profile context assignment', strpos($src, "'COS_'") === false && strpos($src, '"COS_"') === false);
expect('resolveCosProfilePkey present', strpos($src, 'function resolveCosProfilePkey') !== false);
expect('cos_context token in xlate', strpos($src, '$cos_context') !== false);
expect('cos_context always tenant', strpos($src, '$cosContext = $clst;') !== false);
expect('genExtensionsCoS stub', preg_match('/function genExtensionsCoS\(\)\s*\{\s*\/\/ CoS deny is CAGI/', $src) === 1);
expect('genExtensionsCosTests stub', strpos($src, 'CoS deny contexts retired') !== false);

$pt = file_get_contents($phoneTmpl);
$wt = file_get_contents($webrtcTmpl);
expect('phone tmpl uses $cos_context', strpos($pt, 'context=$cos_context') !== false);
expect('webrtc tmpl uses $cos_context', strpos($wt, 'context=$cos_context') !== false);
expect('phone tmpl not legacy COS_$clst alone', !preg_match('/context=COS_\$clst\s*$/m', $pt));
expect('e164 convert script present', is_file($e164));

// --- fixture DB + profile convert ---
$workdir = sys_get_temp_dir() . '/cos-genast-' . bin2hex(random_bytes(4));
mkdir($workdir, 0700, true);
$db = "$workdir/test.db";

$pdo = new PDO('sqlite:' . $db);
$pdo->exec(<<<'SQL'
CREATE TABLE cluster (
  shortuid TEXT,
  pkey TEXT,
  countrycode TEXT DEFAULT '44'
);
CREATE TABLE cos (
  pkey TEXT NOT NULL,
  cluster TEXT DEFAULT 'default',
  dialplan TEXT,
  defaultopen TEXT DEFAULT 'NO',
  defaultclosed TEXT DEFAULT 'NO',
  orideopen TEXT DEFAULT 'NO',
  orideclosed TEXT DEFAULT 'NO'
);
CREATE TABLE ipphone (
  id TEXT PRIMARY KEY,
  pkey TEXT NOT NULL,
  cluster TEXT DEFAULT 'default',
  active TEXT DEFAULT 'YES'
);
CREATE TABLE ipphonecosopen (
  cluster TEXT, ipphone_pkey TEXT, cos_pkey TEXT,
  PRIMARY KEY (cluster, ipphone_pkey, cos_pkey)
);
CREATE TABLE ipphonecosclosed (
  cluster TEXT, ipphone_pkey TEXT, cos_pkey TEXT,
  PRIMARY KEY (cluster, ipphone_pkey, cos_pkey)
);
CREATE TABLE tt_help_core (
  pkey TEXT PRIMARY KEY,
  displayname TEXT,
  htext TEXT
);
INSERT INTO cluster (shortuid, pkey, countrycode) VALUES ('tenanta', 'TenantA', '44');
INSERT INTO cos (pkey, cluster, dialplan, defaultopen, defaultclosed, orideopen, orideclosed) VALUES
  ('Intl', 'tenanta', '_00.', 'YES', 'YES', 'NO', 'NO'),
  ('HR_Premium', 'tenanta', '_09.', 'YES', 'YES', 'YES', 'YES'),
  ('HR_UK070', 'tenanta', '_070. _+4470. _076.', 'YES', 'YES', 'YES', 'YES'),
  ('LocalOnly', 'tenanta', '_9.', 'NO', 'NO', 'NO', 'NO');
INSERT INTO ipphone (id, pkey, cluster) VALUES
  ('1', '1001', 'tenanta'),
  ('2', '1002', 'tenanta'),
  ('3', '1003', 'tenanta'),
  ('4', '1004', 'tenanta');
INSERT INTO ipphonecosopen VALUES ('tenanta','1001','Intl'),('tenanta','1002','Intl');
INSERT INTO ipphonecosclosed VALUES ('tenanta','1001','Intl'),('tenanta','1002','Intl');
INSERT INTO ipphonecosopen VALUES ('tenanta','1003','LocalOnly');
INSERT INTO ipphonecosclosed VALUES ('tenanta','1003','LocalOnly'),('tenanta','1003','Intl');
INSERT INTO tt_help_core (pkey, displayname, htext) VALUES
  ('cosdialplan', 'Dialplan', 'Asterisk');
SQL);

passthru('bash ' . escapeshellarg($apply) . ' ' . escapeshellarg($db), $rc1);
passthru('bash ' . escapeshellarg($convert) . ' ' . escapeshellarg($db), $rc2);
expect('apply+convert exit 0', $rc1 === 0 && $rc2 === 0);

$nProf = (int) $pdo->query("SELECT count(*) FROM cos_profile WHERE cluster='tenanta'")->fetchColumn();
$nPhone = (int) $pdo->query("SELECT count(*) FROM ipphone WHERE cluster='tenanta'")->fetchColumn();
expect("profiles O(fingerprints) not O(phones) ($nProf < $nPhone)", $nProf >= 2 && $nProf < $nPhone);

passthru('php ' . escapeshellarg($e164) . ' ' . escapeshellarg($db), $rc3);
expect('e164 convert exit 0', $rc3 === 0);

$intl = (string) $pdo->query("SELECT dialplan FROM cos WHERE pkey='Intl'")->fetchColumn();
$prem = (string) $pdo->query("SELECT dialplan FROM cos WHERE pkey='HR_Premium'")->fetchColumn();
$uk = (string) $pdo->query("SELECT dialplan FROM cos WHERE pkey='HR_UK070'")->fetchColumn();
expect('Intl _00. → INTL', $intl === 'INTL');
expect('PREMIUM _09. → +449', $prem === '+449');
expect('HR_UK070 → +4470 +4476', $uk === '+4470 +4476');
$help = (string) $pdo->query("SELECT displayname FROM tt_help_core WHERE pkey='cosdialplan'")->fetchColumn();
expect('help displayname Prefixes', $help === 'Prefixes');

passthru('php ' . escapeshellarg($e164) . ' ' . escapeshellarg($db), $rc4);
$intl2 = (string) $pdo->query("SELECT dialplan FROM cos WHERE pkey='Intl'")->fetchColumn();
expect('e164 convert idempotent', $rc4 === 0 && $intl2 === 'INTL');

$staff = $pdo->query("SELECT cos_profile FROM ipphone WHERE pkey='1001'")->fetchColumn();
$unrest = $pdo->query("SELECT cos_profile FROM ipphone WHERE pkey='1004'")->fetchColumn();
expect('Staff ≠ Unrestricted profile', $staff && $unrest && $staff !== $unrest);

array_map('unlink', glob("$workdir/*") ?: []);
@rmdir($workdir);

if ($fail > 0) {
	fwrite(STDERR, "FAILED $fail check(s)\n");
	exit(1);
}
echo "PASS: genclass-cos-profiles-test\n";
exit(0);
