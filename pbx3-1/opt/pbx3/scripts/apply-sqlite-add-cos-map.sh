#!/bin/sh
# Apply trunks.cos_map idempotently (CoS mappings and non-emergency service codes).
# Usage: apply-sqlite-add-cos-map.sh [/path/to/sqlite.db]
set -eu

DB="${1:-/opt/pbx3/db/sqlite.db}"

if [ ! -f "$DB" ]; then
	echo "skip cos_map: no DB at $DB" >&2
	exit 0
fi
command -v sqlite3 >/dev/null 2>&1 || {
	echo "skip cos_map: sqlite3 not found" >&2
	exit 0
}

has_col() {
	table="$1"
	col="$2"
	sqlite3 "$DB" "PRAGMA table_info($table);" | awk -F'|' '{print $2}' | grep -qx "$col"
}

if has_col trunks cos_map; then
	echo "cos_map already present on trunks"
	exit 0
fi

sqlite3 "$DB" "ALTER TABLE trunks ADD COLUMN cos_map TEXT;"
echo "added trunks.cos_map"
