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
for c in serving_country serving_country_config serving_country_prefixes allowed_numbers serving_country_transform; do add_col cluster "$c"; done
sqlite3 -cmd '.timeout 5000' "$DB" 'CREATE TABLE IF NOT EXISTS serving_country_audit (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 created_at TEXT NOT NULL,
 actor TEXT NOT NULL,
 tenant TEXT,
 action TEXT NOT NULL,
 from_country TEXT,
 to_country TEXT,
 details TEXT NOT NULL
);'
# Per-trunk P-Asserted-Identity. NULL preserves existing behavior and overlays.
add_col trunks send_pai
# Per-trunk From / PAID / Diversion overrides. Empty uses the default identity recipe.
add_col trunks identity_policy
