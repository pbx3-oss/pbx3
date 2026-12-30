#!/bin/sh
# Add normalized outbound destination columns to the CDR database.
# Run before Asterisk loads cdr_sqlite3_custom.conf with these columns.
# Usage: apply-sqlite-add-cdr-normalized.sh [/path/to/master.db]
set -eu
DB="${1:-/var/log/asterisk/master.db}"
[ -f "$DB" ] || exit 0

cols=$(sqlite3 -cmd '.timeout 5000' "$DB" "PRAGMA table_info(cdr);" | awk -F'|' '{print $2}')
[ -n "$cols" ] || exit 0

for c in dst_normalized dst_normalized_alt dst_tenant; do
	if ! printf '%s\n' "$cols" | grep -qx "$c"; then
		sqlite3 -cmd '.timeout 5000' "$DB" "ALTER TABLE cdr ADD COLUMN $c TEXT;"
	fi
done
