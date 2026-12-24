#!/bin/bash
#
# Instance voicemail mailbox admin for the SPA (syshelper / root).
#
# Usage:
#   voicemail-admin.sh delete <context> <mailbox>
#   voicemail-admin.sh reset-pin <context> <mailbox>
#
# Context is the tenant voicemail context (cluster shortuid). Mailbox is the
# extension pkey. PIN reset writes the mailbox number, matching sail65.
#
set -euo pipefail

CONF="${PBX3_VMAIL_CONF:-/opt/pbx3/etc/asterisk/configs/voicemail.conf}"
SPOOL="${PBX3_VMAIL_SPOOL:-/var/spool/asterisk/voicemail}"
AST="${PBX3_ASTERISK_EXEC:-/usr/sbin/asterisk}"

usage() {
	echo "Usage: $0 delete|reset-pin <context> <mailbox>" >&2
	exit 2
}

valid_token() {
	local v=$1
	[[ "$v" =~ ^[A-Za-z0-9_-]+$ ]]
}

reload_voicemail() {
	if [[ "${PBX3_VMAIL_SKIP_RELOAD:-}" == "1" ]]; then
		return 0
	fi
	if [[ -x "$AST" ]]; then
		"$AST" -rx 'voicemail reload' >/dev/null 2>&1 || true
	fi
}

cmd=${1:-}
context=${2:-}
mailbox=${3:-}
[[ -n "$cmd" && -n "$context" && -n "$mailbox" ]] || usage
valid_token "$context" || { echo "invalid context" >&2; exit 2; }
valid_token "$mailbox" || { echo "invalid mailbox" >&2; exit 2; }

case "$cmd" in
	delete)
		dir="$SPOOL/$context/$mailbox"
		if [[ -d "$dir" ]]; then
			# Keep the mailbox directory; drop messages and nested folders' files.
			find "$dir" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
		fi
		reload_voicemail
		echo "deleted"
		;;
	reset-pin)
		[[ -f "$CONF" ]] || { echo "voicemail.conf missing" >&2; exit 1; }
		tmp=$(mktemp)
		awk -v ctx="[$context]" -v box="$mailbox" '
			BEGIN { inctx=0; found=0 }
			/^\[/ {
				inctx = ($0 == ctx)
				print
				next
			}
			inctx && $0 ~ ("^" box "[[:space:]]*=>") {
				# mailbox => PIN,name,email[,options]
				sub(/=>[[:space:]]*[^,]*/, "=> " box)
				found=1
			}
			{ print }
			END { if (!found) exit 3 }
		' "$CONF" > "$tmp" || {
			rm -f "$tmp"
			echo "mailbox not in voicemail.conf — Commit first" >&2
			exit 3
		}
		cat "$tmp" > "$CONF"
		rm -f "$tmp"
		reload_voicemail
		echo "reset"
		;;
	*)
		usage
		;;
esac
