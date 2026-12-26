#!/bin/sh
# Offline check: ensure-log-retention-override.sh creates a writable override
# without clobbering an existing file. chown www-data needs root + the www-data user.
set -eu

ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
SCRIPT="$ROOT/ensure-log-retention-override.sh"
fail=0

expect() {
	_label=$1
	_cond=$2
	if [ "$_cond" -eq 0 ]; then
		echo "OK  $_label"
	else
		echo "FAIL $_label"
		fail=$((fail + 1))
	fi
}

if [ ! -x "$SCRIPT" ]; then
	echo "FAIL ensure script missing or not executable: $SCRIPT"
	exit 1
fi

if [ "$(id -u)" -ne 0 ] || ! id www-data >/dev/null 2>&1; then
	echo "SKIP ensure-log-retention-override (need root + www-data)"
	exit 0
fi

TMP=$(mktemp -d)
chmod 755 "$TMP"
trap 'rm -rf "$TMP"' EXIT
OVERRIDE="$TMP/log-retention.json"

PBX3_LOG_RETENTION_OVERRIDE="$OVERRIDE" PBX3API_ENV="$TMP/missing.env" "$SCRIPT"
expect 'creates override file' "$([ -f "$OVERRIDE" ]; echo $?)"
expect 'www-data owns override' "$([ "$(stat -c '%U:%G' "$OVERRIDE")" = 'www-data:www-data' ]; echo $?)"
expect 'www-data can write override' "$(sudo -u www-data test -w "$OVERRIDE"; echo $?)"

printf '%s\n' '{"local_days":{"syslog":14}}' > "$OVERRIDE"
chown www-data:www-data "$OVERRIDE"
PBX3_LOG_RETENTION_OVERRIDE="$OVERRIDE" PBX3API_ENV="$TMP/missing.env" "$SCRIPT"
expect 're-run keeps existing contents' "$(grep -q '"syslog":14' "$OVERRIDE"; echo $?)"

exit "$fail"
