#!/bin/bash
#
# Send a PJSIP NOTIFY to a registered desk (syshelper / root).
#
# Usage:
#   phone-notify.sh notify <endpoint> [device]
#   phone-notify.sh sync <endpoint> [device]
#
# notify = reboot / check-sync (sail65 Notify).
# sync   = vendor check-cfg (sail65 Sync).
# Endpoint is the PJSIP shortuid. Optional third arg is harvested
# handset vendor/model (or the device type) for template selection.
#
set -euo pipefail

AST="${PBX3_ASTERISK_EXEC:-/usr/sbin/asterisk}"

usage() {
	echo "Usage: $0 notify|sync <endpoint> [device]" >&2
	exit 2
}

valid_token() {
	local v=$1
	[[ "$v" =~ ^[A-Za-z0-9_-]+$ ]]
}

pick_template() {
	local action=$1
	local device
	device=$(printf '%s' "${2:-}" | tr '[:upper:]' '[:lower:]')
	case "$action" in
		notify)
			case "$device" in
				*snom*) echo snom-reboot ;;
				*yealink*) echo yealink-reboot ;;
				*) echo general-check-cfg ;;
			esac
			;;
		sync)
			case "$device" in
				*snom*) echo snom-check-cfg ;;
				*yealink*) echo yealink-check-cfg ;;
				*panasonic*) echo panasonic-check-cfg ;;
				*fanvil*) echo fanvil-check-cfg ;;
				*poly*) echo polycom-check-cfg ;;
				*aastra*) echo aastra-check-cfg ;;
				*digium*) echo digium-check-cfg ;;
				*) echo general-check-cfg ;;
			esac
			;;
		*)
			return 1
			;;
	esac
}

action=${1:-}
endpoint=${2:-}
device=${3:-}
[[ -n "$action" && -n "$endpoint" ]] || usage
[[ "$action" == "notify" || "$action" == "sync" ]] || usage
valid_token "$endpoint" || { echo "invalid endpoint" >&2; exit 2; }

template=$(pick_template "$action" "$device")
# Asterisk 20 CLI: pjsip send notify <type> endpoint <peer>
cmd="pjsip send notify ${template} endpoint ${endpoint}"

if [[ "${PBX3_NOTIFY_DRY_RUN:-}" == "1" ]]; then
	echo "$cmd"
	exit 0
fi

[[ -x "$AST" ]] || { echo "asterisk not executable" >&2; exit 1; }
out=$("$AST" -rx "$cmd" 2>&1) || true
printf '%s\n' "$out"
if ! printf '%s\n' "$out" | grep -q 'Sending NOTIFY'; then
	exit 1
fi
