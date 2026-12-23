#!/bin/bash
# Offline checks for fail2ban-ctl.sh (no live fail2ban required for whitelist/ignoreip).
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/.." && pwd)
CTL="$ROOT/fail2ban-ctl.sh"
fail=0
expect() {
	local label=$1
	shift
	if "$@"; then
		echo "OK   $label"
	else
		echo "FAIL $label"
		fail=$((fail + 1))
	fi
}

WORKDIR=$(mktemp -d)
trap 'rm -rf "$WORKDIR"' EXIT

export PBX3_F2B_JAILS="$WORKDIR/pbx3-jails.conf"
export PBX3_F2B_EXTRA="$WORKDIR/fail2ban-ignoreip.extra"
export PBX3_F2B_AST_OVERRIDE="$WORKDIR/zz-pbx3-asterisk.conf"
export PBX3_F2B_LAN_FILE="$WORKDIR/lan.cidr"

cat > "$PBX3_F2B_JAILS" <<'EOF'
[DEFAULT]
ignoreip = 127.0.0.1 224.0.1.0/24

[asterisk]
enabled   = false
EOF
echo "192.168.1.0/24" > "$PBX3_F2B_LAN_FILE"

chmod +x "$CTL"

# Invalid inputs
if "$CTL" whitelist-add 'not-an-ip' >/dev/null 2>&1; then
	echo "FAIL reject garbage whitelist"
	fail=$((fail + 1))
else
	echo "OK   reject garbage whitelist"
fi
if "$CTL" unban '8.8.8.8/32' >/dev/null 2>&1; then
	echo "FAIL unban rejects CIDR"
	fail=$((fail + 1))
else
	echo "OK   unban rejects CIDR"
fi

"$CTL" whitelist-add 203.0.113.10 >/dev/null
"$CTL" whitelist-add 198.51.100.0/24 >/dev/null
expect "whitelist lists host" grep -qxF 203.0.113.10 "$PBX3_F2B_EXTRA"
expect "ignoreip keeps LAN" grep -q '192.168.1.0/24' "$PBX3_F2B_JAILS"
expect "ignoreip keeps extra host" grep -q '203.0.113.10' "$PBX3_F2B_JAILS"
expect "ignoreip keeps extra cidr" grep -q '198.51.100.0/24' "$PBX3_F2B_JAILS"

"$CTL" apply-ignoreip >/dev/null
expect "apply-ignoreip preserves extras" grep -q '203.0.113.10' "$PBX3_F2B_JAILS"

"$CTL" whitelist-del 203.0.113.10 >/dev/null
if grep -q '203.0.113.10' "$PBX3_F2B_JAILS"; then
	echo "FAIL delete removes extra from ignoreip"
	fail=$((fail + 1))
else
	echo "OK   delete removes extra from ignoreip"
fi

expect "asterisk default off" test "$("$CTL" jail-asterisk status)" = "false"
"$CTL" jail-asterisk on >/dev/null
expect "asterisk override on" test "$("$CTL" jail-asterisk status)" = "true"
expect "override file enabled true" grep -q 'enabled = true' "$PBX3_F2B_AST_OVERRIDE"
"$CTL" jail-asterisk off >/dev/null
expect "asterisk override off" test "$("$CTL" jail-asterisk status)" = "false"

STATUS=$("$CTL" status)
expect "status json has service_running" python3 -c 'import json,sys; json.loads(sys.argv[1])["service_running"]' "$STATUS"
expect "status json asterisk off" python3 -c 'import json,sys; d=json.loads(sys.argv[1]); assert d["asterisk_jail_enabled"] is False' "$STATUS"
expect "status json whitelist cidr remains" python3 -c 'import json,sys; d=json.loads(sys.argv[1]); assert "198.51.100.0/24" in d["whitelist"]' "$STATUS"

if [ "$fail" -ne 0 ]; then
	echo "$fail failure(s)"
	exit 1
fi
echo "all fail2ban-ctl checks passed"
