#!/bin/bash
# Offline checks for phone-notify.sh template selection.
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/.." && pwd)
CTL="$ROOT/phone-notify.sh"
fail=0

chmod +x "$CTL"
export PBX3_NOTIFY_DRY_RUN=1

expect_cmd() {
	local label=$1
	local want=$2
	shift 2
	local got
	got=$("$CTL" "$@")
	if [[ "$got" == "$want" ]]; then
		echo "OK   $label"
	else
		echo "FAIL $label (got '$got')"
		fail=$((fail + 1))
	fi
}

expect_cmd 'snom notify reboots' 'pjsip send notify snom-reboot endpoint k16798' notify k16798 Snom
expect_cmd 'yealink sync autop' 'pjsip send notify yealink-check-cfg endpoint g14gsg' sync g14gsg 'Yealink T46U'
expect_cmd 'general sip notify' 'pjsip send notify general-check-cfg endpoint k16798' notify k16798 'General SIP'
expect_cmd 'general sip sync' 'pjsip send notify general-check-cfg endpoint k16798' sync k16798 'General SIP'

if "$CTL" notify 'bad;id' >/dev/null 2>&1; then
	echo "FAIL reject injection endpoint"
	fail=$((fail + 1))
else
	echo "OK   reject injection endpoint"
fi

exit "$fail"
