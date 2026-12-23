#!/bin/sh
# Create the SPA/API log-retention override file so PHP-FPM (www-data) can write it.
# /opt/pbx3/var is root:root 0755 — www-data cannot create a new file there.
# Safe to re-run. Does not rewrite an existing override's contents.
set -eu

PATH_JSON="${PBX3_LOG_RETENTION_OVERRIDE:-/opt/pbx3/var/log-retention.json}"
ENV_FILE="${PBX3API_ENV:-/opt/pbx3api/.env}"

if [ -z "${PBX3_LOG_RETENTION_OVERRIDE:-}" ] && [ -f "$ENV_FILE" ]; then
	_from_env=$(grep -E '^[[:space:]]*PBX3_LOG_RETENTION_OVERRIDE=' "$ENV_FILE" 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '[:space:]' | tr -d '"' | tr -d "'")
	if [ -n "$_from_env" ]; then
		PATH_JSON="$_from_env"
	fi
fi

DIR=$(dirname "$PATH_JSON")
mkdir -p "$DIR"

if [ ! -f "$PATH_JSON" ]; then
	printf '%s\n' '{}' > "$PATH_JSON"
fi

chown www-data:www-data "$PATH_JSON"
chmod 664 "$PATH_JSON"
