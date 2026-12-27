#!/bin/sh
# Add serving-country columns without changing existing numbering settings.
# Usage: apply-sqlite-add-serving-country.sh [/path/to/sqlite.db]
set -eu
DB="${1:-/opt/pbx3/db/sqlite.db}"
[ -f "$DB" ] || exit 0

add_col() {
	if ! sqlite3 "$DB" "PRAGMA table_info($1);" | awk -F'|' '{print $2}' | grep -qx "$2"; then
		sqlite3 "$DB" "ALTER TABLE $1 ADD COLUMN $2 TEXT;"
	fi
}
for c in serving_country_state serving_country serving_country_config; do add_col globals "$c"; done
for c in serving_country serving_country_config serving_country_prefixes allowed_numbers; do add_col cluster "$c"; done
# Per-trunk P-Asserted-Identity. NULL preserves existing behavior and overlays.
add_col trunks send_pai
