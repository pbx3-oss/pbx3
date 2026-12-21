#!/usr/bin/env php
<?php
/**
 * Add or remove the secondary Static IPv4 (/32) on the first UP interface.
 *
 * sail65 Network Save called NetHelperClass::set_staticIPV4(), which ran
 * `ip a delete $old/32` then `ip a add $new`. pbx3 Save only wrote the DB.
 *
 * Usage:
 *   apply-staticipv4.php --sync
 *   apply-staticipv4.php --old <ipv4-or-empty> --new <ipv4-or-empty>
 *
 * --sync reads globals.staticipv4 and adds it when missing. It does not
 * delete other addresses (boot / Commit recovery).
 *
 * Env (tests):
 *   PBX3_SYSDB   sqlite path (default /opt/pbx3/db/sqlite.db)
 *   PBX3_IP_BIN  ip binary (default /sbin/ip, then /bin/ip, then PATH)
 */
declare(strict_types=1);

function pbx3_staticipv4_normalize($value): string
{
	$ip = trim((string) $value);
	if ($ip === '' || strcasecmp($ip, 'null') === 0) {
		return '';
	}
	return $ip;
}

function pbx3_staticipv4_valid(string $ip): bool
{
	return $ip === '' || (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
}

function pbx3_staticipv4_ip_bin(): string
{
	$override = getenv('PBX3_IP_BIN');
	if (is_string($override) && $override !== '') {
		return $override;
	}
	foreach (['/sbin/ip', '/bin/ip', '/usr/sbin/ip'] as $bin) {
		if (is_executable($bin)) {
			return $bin;
		}
	}
	return 'ip';
}

function pbx3_staticipv4_run(array $args): array
{
	$cmd = escapeshellcmd(pbx3_staticipv4_ip_bin());
	foreach ($args as $arg) {
		$cmd .= ' ' . escapeshellarg((string) $arg);
	}
	$out = [];
	$code = 0;
	exec($cmd . ' 2>&1', $out, $code);
	return [$code, implode("\n", $out)];
}

function pbx3_staticipv4_iface(): string
{
	[$code, $out] = pbx3_staticipv4_run(['-o', 'link', 'show', 'up']);
	if ($code !== 0) {
		throw new RuntimeException('could not list interfaces: ' . $out);
	}
	foreach (preg_split('/\R/', $out) as $line) {
		if (preg_match('/^\d+:\s+([^:]+):/', $line, $m)) {
			$name = $m[1];
			if ($name === 'lo' || str_starts_with($name, 'lo@')) {
				continue;
			}
			if (!preg_match('/^[A-Za-z0-9._-]+$/', $name)) {
				continue;
			}
			return $name;
		}
	}
	throw new RuntimeException('no UP interface found');
}

function pbx3_staticipv4_on_iface(string $ip): bool
{
	[$code, $out] = pbx3_staticipv4_run(['-4', '-o', 'addr', 'show']);
	if ($code !== 0) {
		throw new RuntimeException('could not list addresses: ' . $out);
	}
	return (bool) preg_match('/\binet ' . preg_quote($ip, '/') . '\//', $out);
}

function pbx3_staticipv4_has_slash32(string $ip, string $iface): bool
{
	[$code, $out] = pbx3_staticipv4_run(['-4', '-o', 'addr', 'show', 'dev', $iface]);
	if ($code !== 0) {
		throw new RuntimeException('could not list addresses on ' . $iface . ': ' . $out);
	}
	return (bool) preg_match('/\binet ' . preg_quote($ip, '/') . '\/32\b/', $out);
}

function pbx3_staticipv4_apply(string $oldIp, string $newIp): void
{
	$oldIp = pbx3_staticipv4_normalize($oldIp);
	$newIp = pbx3_staticipv4_normalize($newIp);
	if (!pbx3_staticipv4_valid($oldIp) || !pbx3_staticipv4_valid($newIp)) {
		throw new InvalidArgumentException('Static IPv4 must be a valid IPv4 address');
	}
	if ($oldIp === '' && $newIp === '') {
		return;
	}

	$iface = pbx3_staticipv4_iface();

	if ($oldIp !== '' && $oldIp !== $newIp && pbx3_staticipv4_has_slash32($oldIp, $iface)) {
		[$code, $out] = pbx3_staticipv4_run(['addr', 'del', $oldIp . '/32', 'dev', $iface]);
		if ($code !== 0) {
			throw new RuntimeException('failed to remove ' . $oldIp . '/32: ' . $out);
		}
	}

	if ($newIp !== '' && !pbx3_staticipv4_on_iface($newIp)) {
		[$code, $out] = pbx3_staticipv4_run(['addr', 'add', $newIp . '/32', 'dev', $iface]);
		if ($code !== 0) {
			throw new RuntimeException('failed to add ' . $newIp . '/32: ' . $out);
		}
	}
}

function pbx3_staticipv4_db_value(): string
{
	$db = getenv('PBX3_SYSDB');
	if (!is_string($db) || $db === '') {
		$db = '/opt/pbx3/db/sqlite.db';
	}
	if (!is_readable($db)) {
		return '';
	}
	$pdo = new PDO('sqlite:' . $db, null, null, [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
	]);
	$row = $pdo->query('SELECT staticipv4 FROM globals LIMIT 1')->fetch(PDO::FETCH_ASSOC);
	return pbx3_staticipv4_normalize($row['staticipv4'] ?? '');
}

function pbx3_staticipv4_sync(): void
{
	$ip = pbx3_staticipv4_db_value();
	if ($ip === '') {
		return;
	}
	if (!pbx3_staticipv4_valid($ip)) {
		throw new InvalidArgumentException('globals.staticipv4 is not a valid IPv4 address');
	}
	pbx3_staticipv4_apply('', $ip);
}

function pbx3_staticipv4_main(array $argv): int
{
	$sync = false;
	$old = null;
	$new = null;
	for ($i = 1; $i < count($argv); $i++) {
		$arg = $argv[$i];
		if ($arg === '--sync') {
			$sync = true;
			continue;
		}
		if ($arg === '--old' && isset($argv[$i + 1])) {
			$old = $argv[++$i];
			continue;
		}
		if ($arg === '--new' && isset($argv[$i + 1])) {
			$new = $argv[++$i];
			continue;
		}
		fwrite(STDERR, "unknown argument: $arg\n");
		return 2;
	}

	try {
		if ($sync) {
			pbx3_staticipv4_sync();
			return 0;
		}
		if ($old === null || $new === null) {
			fwrite(STDERR, "usage: apply-staticipv4.php --sync | --old <ip> --new <ip>\n");
			return 2;
		}
		pbx3_staticipv4_apply((string) $old, (string) $new);
		return 0;
	} catch (Throwable $e) {
		fwrite(STDERR, $e->getMessage() . "\n");
		return 1;
	}
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
	exit(pbx3_staticipv4_main($argv));
}
