#!/usr/bin/env bash
# Offline tests for sync-hostname-from-globals.sh hosts repair (no hostnamectl).
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname "$0")" && pwd)"
SYNC="$SCRIPT_DIR/../sync-hostname-from-globals.sh"
[[ -f "$SYNC" ]] || { echo "missing $SYNC" >&2; exit 1; }

fail() { echo "FAIL: $*" >&2; exit 1; }
ok() { echo "ok: $*"; }

WORKDIR=$(mktemp -d)
trap 'rm -rf "$WORKDIR"' EXIT

DB="$WORKDIR/sqlite.db"
HOSTS="$WORKDIR/hosts"
sqlite3 "$DB" "CREATE TABLE globals (pkey TEXT, shortuid TEXT, fqdn TEXT); INSERT INTO globals VALUES ('global','bfk7zk','bfk7zk.example.test');"

# Clone name left on 127.0.1.1 while hostname already matches shortuid.
cat > "$HOSTS" <<'EOF'
# cloud-init manage_etc_hosts
127.0.1.1 pbx3-solo-01 pbx3-solo-01
127.0.0.1 localhost
EOF

PBX3_SYNC_SYSDB="$DB" \
PBX3_ETC_HOSTS="$HOSTS" \
PBX3_HOSTNAME_CURRENT="bfk7zk" \
PBX3_SYNC_HOSTNAME_NO_SET=1 \
bash "$SYNC" >/dev/null

grep -q $'^127.0.1.1\tbfk7zk$' "$HOSTS" || fail "expected 127.0.1.1 bfk7zk, got: $(grep '^127.0.1.1' "$HOSTS" || true)"
grep -q 'pbx3-solo-01' "$HOSTS" && fail "clone name still in hosts"
ok "repairs 127.0.1.1 when hostname already matches"

# Missing 127.0.1.1 line is inserted.
cat > "$HOSTS" <<'EOF'
127.0.0.1 localhost
EOF

PBX3_SYNC_SYSDB="$DB" \
PBX3_ETC_HOSTS="$HOSTS" \
PBX3_HOSTNAME_CURRENT="bfk7zk" \
PBX3_SYNC_HOSTNAME_NO_SET=1 \
bash "$SYNC" >/dev/null

grep -q $'^127.0.1.1\tbfk7zk$' "$HOSTS" || fail "expected inserted 127.0.1.1 bfk7zk"
ok "inserts missing 127.0.1.1 line"

echo "PASS: sync-hostname-from-globals-test"
