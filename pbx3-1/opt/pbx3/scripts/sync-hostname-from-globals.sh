#!/bin/bash
# Set system hostname and 127.0.1.1 in /etc/hosts from globals.shortuid.
#
# After backup restore on a fresh EC2, installer.sh may have set a throwaway hostname
# (e.g. mgp30c) before restore-backup-zip.sh replaced sqlite.db with the fleet identity.
# Cloud-init manage_etc_hosts on cloned guests can rewrite 127.0.1.1 to the clone name
# even when the hostname already matches shortuid. Always repair hosts.

set -eu

if [ -n "${PBX3_SYNC_SYSDB:-}" ]; then
    SYSDB="$PBX3_SYNC_SYSDB"
else
    . /opt/pbx3/scripts/bashconfig
fi
_hosts_file="${PBX3_ETC_HOSTS:-/etc/hosts}"

_lc_label() {
    echo "$1" | tr -d '[:space:]' | tr '[:upper:]' '[:lower:]'
}

_sync_hosts() {
    if [ ! -f "$_hosts_file" ]; then
        return 0
    fi
    sed -i.bak 's/^127\.0\.1\.1[[:space:]].*/127.0.1.1\t'"$_g_short"'/' "$_hosts_file"
    rm -f "${_hosts_file}.bak"
    grep -q '^127\.0\.1\.1[[:space:]]' "$_hosts_file" || {
        # Insert after localhost when the Debian/cloud 127.0.1.1 line is missing.
        if grep -q '^127\.0\.0\.1[[:space:]]' "$_hosts_file"; then
            awk -v h="$_g_short" '
                { print }
                !done && $1 == "127.0.0.1" { print "127.0.1.1\t" h; done=1 }
            ' "$_hosts_file" > "${_hosts_file}.pbx3" && mv "${_hosts_file}.pbx3" "$_hosts_file"
        else
            printf '127.0.1.1\t%s\n' "$_g_short" >> "$_hosts_file"
        fi
    }
}

if [ ! -e "$SYSDB" ]; then
    echo "ERROR: database not found: $SYSDB" >&2
    exit 1
fi

_g_short=$(sqlite3 "$SYSDB" "SELECT COALESCE(shortuid,'') FROM globals WHERE pkey='global' LIMIT 1;" 2>/dev/null || true)
if [ -z "$_g_short" ]; then
    _g_fqdn=$(sqlite3 "$SYSDB" "SELECT COALESCE(fqdn,'') FROM globals WHERE pkey='global' LIMIT 1;" 2>/dev/null || true)
    if [ -n "$_g_fqdn" ] && echo "$_g_fqdn" | grep -q '\.'; then
        _g_short=$(_lc_label "$(echo "$_g_fqdn" | cut -d. -f1)")
    fi
fi

if [ -z "$_g_short" ]; then
    echo "sync-hostname-from-globals: no shortuid in globals" >&2
    exit 1
fi

_current="${PBX3_HOSTNAME_CURRENT:-$(hostname 2>/dev/null || true)}"
if [ "$_current" != "$_g_short" ] && [ -z "${PBX3_SYNC_HOSTNAME_NO_SET:-}" ]; then
    if /usr/bin/hostnamectl set-hostname "$_g_short" 2>/dev/null; then
        :
    else
        echo "$_g_short" > /etc/hostname
        hostname "$_g_short" 2>/dev/null || true
    fi
    echo "sync-hostname-from-globals: set hostname to $_g_short (was ${_current:-unknown})"
else
    echo "sync-hostname-from-globals: hostname already $_g_short"
fi

_sync_hosts
echo "sync-hostname-from-globals: hosts 127.0.1.1 -> $_g_short"
