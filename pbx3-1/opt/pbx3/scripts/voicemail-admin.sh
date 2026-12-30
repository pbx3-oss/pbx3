#!/bin/bash
#
# Instance voicemail mailbox admin for the SPA (syshelper / root).
#
# Usage:
#   voicemail-admin.sh delete <context> <mailbox>
#   voicemail-admin.sh reset-pin <context> <mailbox>
#   voicemail-admin.sh set-pin <context> <mailbox> <pin>
#   voicemail-admin.sh list <context> <mailbox>
#   voicemail-admin.sh stage-audio <context> <mailbox> <folder> <msgid>
#   voicemail-admin.sh mark-old <context> <mailbox> <msgid>
#   voicemail-admin.sh delete-msg <context> <mailbox> <folder> <msgid>
#
# Context is the tenant voicemail context (cluster shortuid). Mailbox is the
# extension pkey. PIN reset writes the mailbox number, matching sail65.
#
set -euo pipefail

CONF="${PBX3_VMAIL_CONF:-/opt/pbx3/etc/asterisk/configs/voicemail.conf}"
SPOOL="${PBX3_VMAIL_SPOOL:-/var/spool/asterisk/voicemail}"
AST="${PBX3_ASTERISK_EXEC:-/usr/sbin/asterisk}"
STAGE_DIR="${PBX3_VMAIL_STAGE:-/tmp}"

usage() {
	echo "Usage: $0 delete|reset-pin <context> <mailbox>" >&2
	echo "       $0 set-pin <context> <mailbox> <pin>" >&2
	echo "       $0 list <context> <mailbox>" >&2
	echo "       $0 stage-audio|delete-msg <context> <mailbox> <folder> <msgid>" >&2
	echo "       $0 mark-old <context> <mailbox> <msgid>" >&2
	exit 2
}

valid_token() {
	local v=$1
	[[ "$v" =~ ^[A-Za-z0-9_-]+$ ]]
}

valid_folder() {
	[[ "$1" == "INBOX" || "$1" == "Old" ]]
}

valid_msgid() {
	[[ "$1" =~ ^msg[0-9]{4}$ ]]
}

valid_pin() {
	[[ "$1" =~ ^[0-9]{3,10}$ ]]
}

reload_voicemail() {
	if [[ "${PBX3_VMAIL_SKIP_RELOAD:-}" == "1" ]]; then
		return 0
	fi
	if [[ -x "$AST" ]]; then
		"$AST" -rx 'voicemail reload' >/dev/null 2>&1 || true
	fi
}

json_escape() {
	local s=$1
	s=${s//\\/\\\\}
	s=${s//\"/\\\"}
	s=${s//$'\n'/ }
	s=${s//$'\r'/ }
	printf '%s' "$s"
}

txt_field() {
	local file=$1
	local key=$2
	local line
	line=$(grep -E "^${key}=" "$file" 2>/dev/null | head -n 1 || true)
	printf '%s' "${line#*=}"
}

find_audio() {
	local dir=$1
	local msgid=$2
	local ext
	for ext in wav WAV gsm ulaw alaw g722; do
		if [[ -f "$dir/${msgid}.${ext}" ]]; then
			printf '%s' "$dir/${msgid}.${ext}"
			return 0
		fi
	done
	return 1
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
	set-pin)
		pin=${4:-}
		valid_pin "$pin" || { echo "invalid pin" >&2; exit 2; }
		[[ -f "$CONF" ]] || { echo "voicemail.conf missing" >&2; exit 1; }
		tmp=$(mktemp)
		awk -v ctx="[$context]" -v box="$mailbox" -v pin="$pin" '
			BEGIN { inctx=0; found=0 }
			/^\[/ {
				inctx = ($0 == ctx)
				print
				next
			}
			inctx && $0 ~ ("^" box "[[:space:]]*=>") {
				sub(/=>[[:space:]]*[^,]*/, "=> " pin)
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
		echo "pin-set"
		;;
	list)
		dir="$SPOOL/$context/$mailbox"
		printf '['
		first=1
		for folder in INBOX Old; do
			[[ -d "$dir/$folder" ]] || continue
			shopt -s nullglob
			for txt in "$dir/$folder"/msg[0-9][0-9][0-9][0-9].txt; do
				msgid=$(basename "$txt" .txt)
				audio=""
				if audio=$(find_audio "$dir/$folder" "$msgid"); then
					:
				else
					audio=""
				fi
				status="old"
				[[ "$folder" == "INBOX" ]] && status="new"
				caller=$(json_escape "$(txt_field "$txt" callerid)")
				orig=$(json_escape "$(txt_field "$txt" origtime)")
				dur=$(json_escape "$(txt_field "$txt" duration)")
				[[ $first -eq 1 ]] || printf ','
				first=0
				printf '{"id":"%s/%s","folder":"%s","msgid":"%s","status":"%s","callerid":"%s","origtime":"%s","duration":"%s","playable":%s}' \
					"$folder" "$msgid" "$folder" "$msgid" "$status" "$caller" "$orig" "$dur" \
					$([[ -n "$audio" ]] && echo true || echo false)
			done
			shopt -u nullglob
		done
		printf ']\n'
		;;
	stage-audio)
		folder=${4:-}
		msgid=${5:-}
		valid_folder "$folder" || { echo "invalid folder" >&2; exit 2; }
		valid_msgid "$msgid" || { echo "invalid msgid" >&2; exit 2; }
		src=$(find_audio "$SPOOL/$context/$mailbox/$folder" "$msgid") || {
			echo "message audio not found" >&2
			exit 4
		}
		ext=${src##*.}
		dest="$STAGE_DIR/pbx3-vmail-${context}-${mailbox}-${folder}-${msgid}.$$.$ext"
		cp "$src" "$dest"
		chmod 644 "$dest"
		printf '%s\n' "$dest"
		;;
	mark-old)
		msgid=${4:-}
		valid_msgid "$msgid" || { echo "invalid msgid" >&2; exit 2; }
		inbox="$SPOOL/$context/$mailbox/INBOX"
		old="$SPOOL/$context/$mailbox/Old"
		mkdir -p "$old"
		if [[ -d "$inbox" ]]; then
			shopt -s nullglob
			for f in "$inbox/${msgid}".*; do
				mv "$f" "$old/"
			done
			shopt -u nullglob
		fi
		reload_voicemail
		echo "marked-old"
		;;
	delete-msg)
		folder=${4:-}
		msgid=${5:-}
		valid_folder "$folder" || { echo "invalid folder" >&2; exit 2; }
		valid_msgid "$msgid" || { echo "invalid msgid" >&2; exit 2; }
		dir="$SPOOL/$context/$mailbox/$folder"
		if [[ -d "$dir" ]]; then
			shopt -s nullglob
			rm -f "$dir/${msgid}".*
			shopt -u nullglob
		fi
		reload_voicemail
		echo "msg-deleted"
		;;
	*)
		usage
		;;
esac
