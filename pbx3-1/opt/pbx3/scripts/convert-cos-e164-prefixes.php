#!/usr/bin/env php
<?php
/**
 * Idempotent convert: legacy Asterisk CoS dialplan tokens → +E.164 prefixes / INTL.
 * Usage: convert-cos-e164-prefixes.php [/path/to/sqlite.db]
 *
 * COS_E164_CAGI_REQUIREMENTS.md — CAGI matches + prefixes after Mangle.
 */
declare(strict_types=1);

$dbPath = $argv[1] ?? '/opt/pbx3/db/sqlite.db';
if (!is_file($dbPath)) {
	fwrite(STDERR, "convert-cos-e164-prefixes: no DB at $dbPath\n");
	exit(1);
}

$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$hasCos = (int) $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='cos'")->fetchColumn();
if ($hasCos < 1) {
	echo "convert-cos-e164-prefixes: no cos table\n";
	exit(0);
}

$ccByCluster = [];
$hasCluster = (int) $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='cluster'")->fetchColumn();
if ($hasCluster > 0) {
	foreach ($pdo->query('SELECT shortuid, pkey, countrycode FROM cluster') as $row) {
		$cc = preg_replace('/\D+/', '', (string) ($row['countrycode'] ?? '')) ?: '44';
		if (!empty($row['shortuid'])) {
			$ccByCluster[(string) $row['shortuid']] = $cc;
		}
		if (!empty($row['pkey'])) {
			$ccByCluster[(string) $row['pkey']] = $cc;
		}
	}
}

function convert_cos_token(string $tok, string $cc): ?string
{
	$tok = trim($tok);
	if ($tok === '') {
		return null;
	}
	if (strcasecmp($tok, 'INTL') === 0) {
		return 'INTL';
	}
	if (preg_match('/^\+[0-9]{1,15}$/', $tok) === 1) {
		return $tok;
	}

	$t = $tok;
	if ($t !== '' && $t[0] === '_') {
		$t = substr($t, 1);
	}
	if ($t !== '' && substr($t, -1) === '.') {
		$t = substr($t, 0, -1);
	}
	$t = str_replace(['X', 'Z', 'N', 'x', 'z', 'n'], '', $t);
	if ($t === '') {
		return null;
	}
	if ($t[0] === '+' && preg_match('/^\+[0-9]{1,15}$/', $t) === 1) {
		return $t;
	}

	// UK personal / premium / mobile — same destinations regardless of serving CC.
	static $ukSpecial = [
		'070' => '+4470',
		'076' => '+4476',
		'07' => '+447',
		'0900' => '+44900',
		'09' => '+449',
	];
	if (isset($ukSpecial[$t])) {
		return $ukSpecial[$t];
	}

	if ($t === '00' || $t === '011') {
		return 'INTL';
	}
	if (str_starts_with($t, '00') && preg_match('/^00[0-9]+$/', $t) === 1) {
		return '+' . substr($t, 2);
	}
	if (str_starts_with($t, '011') && preg_match('/^011[0-9]+$/', $t) === 1) {
		return '+' . substr($t, 3);
	}

	if ($cc === '1' && preg_match('/^[0-9]+$/', $t) === 1) {
		if ($t[0] === '1') {
			return '+' . $t;
		}
		return '+1' . $t;
	}

	if ($t[0] === '0' && $cc !== '' && $cc !== '1' && preg_match('/^0[0-9]+$/', $t) === 1) {
		return '+' . $cc . substr($t, 1);
	}

	if (preg_match('/^[0-9]+$/', $t) === 1) {
		return '+' . $t;
	}

	fwrite(STDERR, "convert-cos-e164-prefixes: leaving unconverted token '$tok'\n");
	return $tok;
}

function convert_cos_dialplan(string $dialplan, string $cc): string
{
	$out = [];
	$seen = [];
	foreach (preg_split('/\s+/', trim($dialplan)) ?: [] as $tok) {
		$conv = convert_cos_token((string) $tok, $cc);
		if ($conv === null || $conv === '') {
			continue;
		}
		if (isset($seen[$conv])) {
			continue;
		}
		$seen[$conv] = true;
		$out[] = $conv;
	}
	return implode(' ', $out);
}

$rows = $pdo->query('SELECT rowid, cluster, dialplan FROM cos')->fetchAll(PDO::FETCH_ASSOC);
$upd = $pdo->prepare('UPDATE cos SET dialplan = ? WHERE rowid = ?');
$changed = 0;
foreach ($rows as $row) {
	$cluster = (string) ($row['cluster'] ?? '');
	$cc = $ccByCluster[$cluster] ?? '44';
	$old = (string) ($row['dialplan'] ?? '');
	$new = convert_cos_dialplan($old, $cc);
	if ($new !== $old) {
		$upd->execute([$new, $row['rowid']]);
		$changed++;
	}
}

$hasHelp = (int) $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='tt_help_core'")->fetchColumn();
if ($hasHelp > 0) {
	$pdo->exec("UPDATE tt_help_core SET displayname='Prefixes', htext='Enter the number prefixes this rule blocks, starting with + and the country dialing code, separated by spaces (for example +4470 +1264). Every number starting with one of these prefixes is blocked. To block all international calls, select Block all international calls. This blocks every external number outside the tenant country dialing code: for example, numbers outside +44 for the United Kingdom and outside +1 for the United States. The United States, Canada, and other countries and territories share +1. The stored value for this option is INTL.' WHERE pkey='cosdialplan'");
	$pdo->exec("UPDATE tt_help_core SET htext='Stable key for this Class of Service rule. SPA-created rules use the system UID automatically; product seeds may use a stable name (e.g. HR_UK070). Not editable after create.' WHERE pkey='cosname'");
	$pdo->exec("UPDATE tt_help_core SET htext='Use this field to set your Emergency number (e.g. 911, 999, 112). Class of Service skips deny when the dialled digits match one of these numbers.' WHERE pkey='emergency'");
}

echo "convert-cos-e164-prefixes: updated $changed cos row(s) on $dbPath\n";
exit(0);
