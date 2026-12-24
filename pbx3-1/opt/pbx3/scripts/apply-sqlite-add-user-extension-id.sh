#!/bin/sh
# Apply users.extension_id idempotently (desk-user self-service).
# Usage: apply-sqlite-add-user-extension-id.sh [/path/to/sqlite.db]
set -eu

DB="${1:-/opt/pbx3/db/sqlite.db}"

if [ ! -f "$DB" ]; then
	echo "skip extension_id: no DB at $DB" >&2
	exit 0
fi
command -v sqlite3 >/dev/null 2>&1 || {
	echo "skip extension_id: sqlite3 not found" >&2
	exit 0
}

has_col() {
	table="$1"
	col="$2"
	sqlite3 "$DB" "PRAGMA table_info($table);" | awk -F'|' '{print $2}' | grep -qx "$col"
}

if ! has_col users extension_id; then
	sqlite3 "$DB" "ALTER TABLE users ADD COLUMN extension_id TEXT DEFAULT NULL;"
	echo "added users.extension_id"
else
	echo "users.extension_id already present"
fi

sqlite3 "$DB" "CREATE UNIQUE INDEX IF NOT EXISTS users_extension_id_unique ON users(extension_id) WHERE extension_id IS NOT NULL;"
