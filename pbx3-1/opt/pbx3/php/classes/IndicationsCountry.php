<?php
// Copyright (c) Aelintra Telecom Limited
//
// Licensed under the Apache License, Version 2.0 (the "License");
// you may not use this file except in compliance with the License.

/**
 * Map cluster.countrycode (ITU dial code) to Asterisk indications.conf country=.
 *
 * indications.conf is instance-wide. Commit uses the default tenant's dial code
 * (nationally homed instance — MULTI_LOCALE_INSTANCE_REQUIREMENTS.md §3.A).
 */
class IndicationsCountry
{
	/**
	 * Dial code → Asterisk 2-letter zone present in stock indications.conf.
	 * NANP 1 → us (sample has no [ca]). Shared +7 → ru.
	 *
	 * @var array<int,string>
	 */
	private const DIAL_TO_ZONE = [
		1 => 'us',
		7 => 'ru',
		27 => 'za',
		30 => 'gr',
		31 => 'nl',
		32 => 'be',
		33 => 'fr',
		34 => 'es',
		36 => 'hu',
		39 => 'it',
		41 => 'ch',
		43 => 'at',
		44 => 'uk',
		45 => 'dk',
		46 => 'se',
		47 => 'no',
		48 => 'pl',
		49 => 'de',
		52 => 'mx',
		55 => 'br',
		56 => 'cl',
		58 => 've',
		60 => 'my',
		61 => 'au',
		62 => 'id',
		63 => 'ph',
		64 => 'nz',
		65 => 'sg',
		66 => 'th',
		81 => 'jp',
		86 => 'cn',
		91 => 'in',
		351 => 'pt',
		358 => 'fi',
		359 => 'bg',
		370 => 'lt',
		372 => 'ee',
		420 => 'cz',
		886 => 'tw',
		972 => 'il',
	];

	public static function zoneForDialCode($dialCode): ?string
	{
		if ($dialCode === null || $dialCode === '') {
			$dialCode = 44;
		}
		if (!is_numeric($dialCode)) {
			return null;
		}
		$code = (int) $dialCode;
		return self::DIAL_TO_ZONE[$code] ?? null;
	}

	/**
	 * Rewrite country= in an indications.conf body. Returns null if unchanged/unusable.
	 */
	public static function rewriteContents(string $contents, string $zone): ?string
	{
		$zone = strtolower(trim($zone));
		if (!preg_match('/^[a-z]{2}$/', $zone)) {
			return null;
		}
		if (!preg_match('/^\[' . preg_quote($zone, '/') . '\]\s*$/m', $contents)) {
			return null;
		}
		if (!preg_match('/^country\s*=/m', $contents)) {
			return null;
		}
		$next = preg_replace('/^country\s*=\s*[A-Za-z]{2}\b/m', 'country=' . $zone, $contents, 1);
		if (!is_string($next) || $next === $contents) {
			return null;
		}
		return $next;
	}

	/**
	 * Apply mapped zone to indications.conf. Does not fail Commit on skip.
	 *
	 * @return array{ok:bool,changed:bool,zone:?string,reason:string}
	 */
	public static function applyToFile(string $path, $dialCode): array
	{
		$zone = self::zoneForDialCode($dialCode);
		if ($zone === null) {
			return ['ok' => true, 'changed' => false, 'zone' => null, 'reason' => 'unmapped dial code'];
		}
		if (!is_readable($path)) {
			return ['ok' => true, 'changed' => false, 'zone' => $zone, 'reason' => 'indications.conf not readable'];
		}
		$contents = file_get_contents($path);
		if ($contents === false) {
			return ['ok' => false, 'changed' => false, 'zone' => $zone, 'reason' => 'read failed'];
		}
		$next = self::rewriteContents($contents, $zone);
		if ($next === null) {
			$already = (bool) preg_match('/^country\s*=\s*' . preg_quote($zone, '/') . '\b/m', $contents);
			return [
				'ok' => true,
				'changed' => false,
				'zone' => $zone,
				'reason' => $already ? 'already set' : 'zone missing or country= line absent',
			];
		}
		if (!is_writable($path)) {
			return ['ok' => false, 'changed' => false, 'zone' => $zone, 'reason' => 'indications.conf not writable'];
		}
		if (file_put_contents($path, $next) === false) {
			return ['ok' => false, 'changed' => false, 'zone' => $zone, 'reason' => 'write failed'];
		}
		return ['ok' => true, 'changed' => true, 'zone' => $zone, 'reason' => 'updated'];
	}

	/** Default tenant (pkey=default) countrycode, else 44. */
	public static function defaultTenantDialCode(array $clusters)
	{
		foreach ($clusters as $row) {
			if (($row['pkey'] ?? '') === 'default') {
				$cc = $row['countrycode'] ?? 44;
				return ($cc === null || $cc === '') ? 44 : $cc;
			}
		}
		return 44;
	}
}
