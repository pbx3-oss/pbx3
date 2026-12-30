#!/bin/bash
# Guarded factory reset for System → Factory reset.
# Run as root via syshelper. Requires --confirm FACTORY.
# Skips DHCP / SSH / LDAP / hostname (parked or install-time identity).
#
# Usage:
#   factory-reset.sh --confirm FACTORY [--db] [--firewall] [--profile solo|fleet]
#     [--backups] [--snapshots] [--greetings] [--voicemail] [--recordings]
#     [--cdrs] [--logs]

set -euo pipefail

if [ -f /opt/pbx3/scripts/bashconfig ]; then
	# shellcheck source=/opt/pbx3/scripts/bashconfig
	. /opt/pbx3/scripts/bashconfig
else
	SYSDB="${PBX3_FACTORY_SYSDB:-/opt/pbx3/db/sqlite.db}"
	DBSQL="${PBX3_FACTORY_DBSQL:-/opt/pbx3/db/db_sql}"
	SCRIPTS="${PBX3_FACTORY_SCRIPTS:-/opt/pbx3/scripts}"
	SYSONCE="${PBX3_FACTORY_ONCE:-/opt/pbx3/once}"
	SYSALWAYS="${PBX3_FACTORY_ALWAYS:-/opt/pbx3/always}"
	BACKUPS="${PBX3_FACTORY_BACKUPS:-/opt/pbx3/bkup}"
	SNAPSHOTS="${PBX3_FACTORY_SNAPSHOTS:-/opt/pbx3/snap}"
	DBDUMPS="${PBX3_FACTORY_DUMPS:-/opt/pbx3/db/db_database_dumps}"
fi

CONFIRM=""
DO_DB=0
DO_FIREWALL=0
DO_BACKUPS=0
DO_SNAPSHOTS=0
DO_GREETINGS=0
DO_VOICEMAIL=0
DO_RECORDINGS=0
DO_CDRS=0
DO_LOGS=0
PROFILE=""

die() { echo "factory-reset: $*" >&2; exit 1; }
log() { echo "factory-reset: $*"; }

while [ $# -gt 0 ]; do
	case "$1" in
		--confirm) CONFIRM="${2:-}"; shift 2 ;;
		--db) DO_DB=1; shift ;;
		--firewall) DO_FIREWALL=1; shift ;;
		--profile) PROFILE="${2:-}"; shift 2 ;;
		--backups) DO_BACKUPS=1; shift ;;
		--snapshots) DO_SNAPSHOTS=1; shift ;;
		--greetings) DO_GREETINGS=1; shift ;;
		--voicemail) DO_VOICEMAIL=1; shift ;;
		--recordings) DO_RECORDINGS=1; shift ;;
		--cdrs) DO_CDRS=1; shift ;;
		--logs) DO_LOGS=1; shift ;;
		*) die "unknown argument: $1" ;;
	esac
done

[ "$CONFIRM" = "FACTORY" ] || die "refusing to run without --confirm FACTORY"
[ "$(id -u)" -eq 0 ] || [ "${PBX3_FACTORY_ALLOW_NONROOT:-0}" = "1" ] || die "must run as root"

wipe_dir_contents() {
	local dir="$1"
	[ -d "$dir" ] || return 0
	find "$dir" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
}

reset_db() {
	command -v sqlite3 >/dev/null 2>&1 || die "sqlite3 required"
	[ -f "$SYSDB" ] || die "database not found: $SYSDB"
	[ -f "$DBSQL/sqlite_create_instance.sql" ] || die "missing instance schema"
	[ -f "$DBSQL/sqlite_create_laravel.sql" ] || die "missing laravel schema"
	[ -f "$DBSQL/sqlite_create_tenant.sql" ] || die "missing tenant schema"

	local work
	work=$(mktemp -d)
	cp -a "$SYSDB" "$work/old.db"
	mkdir -p "$DBDUMPS"
	cp -a "$SYSDB" "$DBDUMPS/pre-factory-reset.db"

	if [ -f "$SCRIPTS/apply-sqlite-add-serving-country.sh" ]; then
		/bin/sh "$SCRIPTS/apply-sqlite-add-serving-country.sh" "$work/old.db"
	fi

	sqlite3 "$work/old.db" ".mode insert globals" "SELECT * FROM globals;" > "$work/globals.sql" || true
	sqlite3 "$work/old.db" ".mode insert users" "SELECT * FROM users;" > "$work/users.sql" || true
	sqlite3 "$work/old.db" ".mode insert personal_access_tokens" "SELECT * FROM personal_access_tokens;" > "$work/tokens.sql" || true
	sqlite3 "$work/old.db" ".mode insert cluster" "SELECT * FROM cluster WHERE pkey='default';" > "$work/default_cluster.sql" || true

	rm -f "$SYSDB"
	sqlite3 "$SYSDB" < "$DBSQL/sqlite_create_instance.sql"
	sqlite3 "$SYSDB" < "$DBSQL/sqlite_create_laravel.sql"
	sqlite3 "$SYSDB" < "$DBSQL/sqlite_create_tenant.sql"
	if [ -f "$DBSQL/sqlite_message.sql" ]; then
		sqlite3 "$SYSDB" < "$DBSQL/sqlite_message.sql"
	fi

	local gcount
	gcount=$(sqlite3 "$SYSDB" "SELECT COUNT(*) FROM globals;" 2>/dev/null || echo 0)
	if [ "${gcount:-0}" -eq 0 ]; then
		sqlite3 "$SYSDB" "INSERT INTO globals(pkey) VALUES ('global');"
	fi

	if [ -d "$SYSONCE" ]; then
		for file in "$SYSONCE"/*; do
			[ -f "$file" ] || continue
			sqlite3 "$SYSDB" < "$file"
		done
	fi
	if [ -d "$SYSALWAYS" ]; then
		for file in "$SYSALWAYS"/*; do
			[ -f "$file" ] || continue
			sqlite3 "$SYSDB" < "$file"
		done
	fi

	if [ -s "$work/globals.sql" ]; then
		sqlite3 "$SYSDB" "DELETE FROM globals;"
		sqlite3 "$SYSDB" < "$work/globals.sql"
	fi
	if [ -s "$work/users.sql" ]; then
		sqlite3 "$SYSDB" "DELETE FROM users;"
		sqlite3 "$SYSDB" < "$work/users.sql" || true
	fi
	if [ -s "$work/tokens.sql" ]; then
		sqlite3 "$SYSDB" "DELETE FROM personal_access_tokens;" 2>/dev/null || true
		sqlite3 "$SYSDB" < "$work/tokens.sql" || true
	fi

	local defcnt
	defcnt=$(sqlite3 "$SYSDB" "SELECT COUNT(*) FROM cluster WHERE pkey='default';" 2>/dev/null || echo 0)
	if [ "${defcnt:-0}" -eq 0 ] && [ -s "$work/default_cluster.sql" ]; then
		sqlite3 "$SYSDB" < "$work/default_cluster.sql" || true
	fi

	if [ -x "$SCRIPTS/normalize-globals-identity.sh" ]; then
		/bin/sh "$SCRIPTS/normalize-globals-identity.sh" || true
	fi

	local owner="${HTTPOWNER:-www-data}"
	chown "$owner" "$SYSDB" 2>/dev/null || true
	chmod 664 "$SYSDB" 2>/dev/null || true
	rm -rf "$work"
	log "database reset; instance identity and admin users preserved"
}

reset_firewall() {
	local profile="$PROFILE"
	if [ "$profile" != "fleet" ] && [ "$profile" != "solo" ]; then
		profile=solo
		if grep -qE '^[[:space:]]*PBX3_FLEET_MODE=true' /opt/pbx3api/.env 2>/dev/null; then
			profile=fleet
		fi
	fi
	rm -f /etc/pbx3/firewall.allows.json
	if [ -x "$SCRIPTS/ufw-apply-baseline.sh" ] || [ -f "$SCRIPTS/ufw-apply-baseline.sh" ]; then
		/bin/bash "$SCRIPTS/ufw-apply-baseline.sh" "$profile"
	else
		die "missing ufw-apply-baseline.sh"
	fi
	log "firewall restored to $profile baseline"
}

if [ "$DO_DB" -eq 1 ]; then
	reset_db
fi
if [ "$DO_FIREWALL" -eq 1 ]; then
	reset_firewall
fi
if [ "$DO_BACKUPS" -eq 1 ]; then
	wipe_dir_contents "$BACKUPS"
	log "backups deleted"
fi
if [ "$DO_SNAPSHOTS" -eq 1 ]; then
	wipe_dir_contents "$SNAPSHOTS"
	log "snapshots deleted"
fi
if [ "$DO_GREETINGS" -eq 1 ]; then
	rm -rf /usr/share/asterisk/sounds/usergreeting* 2>/dev/null || true
	log "user greetings deleted"
fi
if [ "$DO_VOICEMAIL" -eq 1 ]; then
	if [ -d /var/spool/asterisk/voicemail ]; then
		find /var/spool/asterisk/voicemail -type f \( -name 'msg*' -o -name '*.txt' -o -name '*.wav' -o -name '*.WAV' \) -delete 2>/dev/null || true
	fi
	log "voicemail messages deleted"
fi
if [ "$DO_RECORDINGS" -eq 1 ]; then
	wipe_dir_contents /var/spool/asterisk/monitor
	log "recordings deleted"
fi
if [ "$DO_CDRS" -eq 1 ]; then
	if [ -f /var/log/asterisk/master.db ]; then
		sqlite3 /var/log/asterisk/master.db "DELETE FROM cdr;" 2>/dev/null || true
	fi
	: > /var/log/asterisk/cdr-csv/Master.csv 2>/dev/null || true
	log "CDRs deleted"
fi
if [ "$DO_LOGS" -eq 1 ]; then
	for f in /var/log/asterisk/messages /var/log/asterisk/full /var/log/asterisk/security \
		/var/log/asterisk/queue_log /var/log/asterisk/sip-debug; do
		[ -f "$f" ] && : > "$f"
	done
	log "Asterisk logs truncated"
fi

log "done"
