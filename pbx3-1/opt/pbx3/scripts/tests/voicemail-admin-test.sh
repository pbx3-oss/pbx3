#!/bin/bash
# Offline checks for voicemail-admin.sh (no Asterisk required).
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/.." && pwd)
CTL="$ROOT/voicemail-admin.sh"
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

export PBX3_VMAIL_CONF="$WORKDIR/voicemail.conf"
export PBX3_VMAIL_SPOOL="$WORKDIR/spool"
export PBX3_VMAIL_SKIP_RELOAD=1

chmod +x "$CTL"

cat > "$PBX3_VMAIL_CONF" <<'EOF'
[default]
[ct1n2j]
101 => 9999,Desk,,
102 => 102,Other,,
EOF

mkdir -p "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX" "$PBX3_VMAIL_SPOOL/ct1n2j/102/INBOX"
echo msg > "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX/msg0000.txt"
echo keep > "$PBX3_VMAIL_SPOOL/ct1n2j/102/INBOX/msg0000.txt"

if "$CTL" delete 'ct1n2j;rm' 101 >/dev/null 2>&1; then
	echo "FAIL reject injection context"
	fail=$((fail + 1))
else
	echo "OK   reject injection context"
fi

"$CTL" delete ct1n2j 101 >/dev/null
expect 'delete removes mailbox messages' test ! -f "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX/msg0000.txt"
expect 'delete leaves other mailbox' test -f "$PBX3_VMAIL_SPOOL/ct1n2j/102/INBOX/msg0000.txt"
expect 'delete keeps mailbox dir' test -d "$PBX3_VMAIL_SPOOL/ct1n2j/101"

"$CTL" reset-pin ct1n2j 101 >/dev/null
expect 'reset pin to mailbox number' grep -q '^101 => 101,Desk,,' "$PBX3_VMAIL_CONF"
expect 'reset leaves other pin' grep -q '^102 => 102,Other,,' "$PBX3_VMAIL_CONF"

"$CTL" set-pin ct1n2j 101 2468 >/dev/null
expect 'set pin writes chosen digits' grep -q '^101 => 2468,Desk,,' "$PBX3_VMAIL_CONF"

mkdir -p "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX" "$PBX3_VMAIL_SPOOL/ct1n2j/101/Old"
echo wav > "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX/msg0000.wav"
cat > "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX/msg0000.txt" <<'EOF'
callerid=Alice <100>
origtime=1700000000
duration=12
EOF
list=$("$CTL" list ct1n2j 101)
expect 'list includes new inbox message' grep -q '"status":"new"' <<<"$list"
"$CTL" mark-old ct1n2j 101 msg0000 >/dev/null
expect 'mark-old moves wav' test -f "$PBX3_VMAIL_SPOOL/ct1n2j/101/Old/msg0000.wav"
expect 'mark-old removes inbox wav' test ! -f "$PBX3_VMAIL_SPOOL/ct1n2j/101/INBOX/msg0000.wav"
"$CTL" delete-msg ct1n2j 101 Old msg0000 >/dev/null
expect 'delete-msg removes old wav' test ! -f "$PBX3_VMAIL_SPOOL/ct1n2j/101/Old/msg0000.wav"

if "$CTL" reset-pin ct1n2j 999 >/dev/null 2>&1; then
	echo "FAIL missing mailbox"
	fail=$((fail + 1))
else
	echo "OK   missing mailbox"
fi

exit "$fail"
