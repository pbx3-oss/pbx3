#!/bin/bash
#
# Instance Fail2ban helpers for the SPA panel (syshelper / root).
# Does not manage SBC Fail2ban.
#
# Usage:
#   fail2ban-ctl.sh status
#   fail2ban-ctl.sh unban <ip> [jail]
#   fail2ban-ctl.sh whitelist-list
#   fail2ban-ctl.sh whitelist-add <ip|cidr>
#   fail2ban-ctl.sh whitelist-del <ip|cidr>
#   fail2ban-ctl.sh apply-ignoreip [lan_cidr]
#   fail2ban-ctl.sh jail-asterisk on|off|status
#
set -euo pipefail

JAILS="${PBX3_F2B_JAILS:-/etc/fail2ban/jail.d/pbx3-jails.conf}"
EXTRA="${PBX3_F2B_EXTRA:-/etc/pbx3/fail2ban-ignoreip.extra}"
AST_OVERRIDE="${PBX3_F2B_AST_OVERRIDE:-/etc/fail2ban/jail.d/zz-pbx3-asterisk.conf}"
LAN_FILE="${PBX3_F2B_LAN_FILE:-/etc/pbx3/lan.cidr}"
KNOWN_JAILS="sshd asterisk recidive pbx3-api-badbots"

cmd=${1:-}
shift || true

valid_ip_or_cidr() {
	local v=$1
	case "$v" in
		*[!0-9./]*) return 1 ;;
	esac
	echo "$v" | grep -Eq '^([0-9]{1,3}\.){3}[0-9]{1,3}(/([0-9]|[12][0-9]|3[0-2]))?$' || return 1
	python3 - "$v" <<'PY'
import ipaddress, sys
raw = sys.argv[1]
try:
    if "/" in raw:
        ipaddress.IPv4Network(raw, strict=False)
    else:
        ipaddress.IPv4Address(raw)
except Exception:
    sys.exit(1)
PY
}

valid_ipv4() {
	local v=$1
	case "$v" in
		*/*) return 1 ;;
	esac
	valid_ip_or_cidr "$v"
}

get_lan_cidr() {
	if [ -n "${1:-}" ]; then
		echo "$1"
		return
	fi
	if [ -f "$LAN_FILE" ]; then
		tr -d ' \t\r\n' < "$LAN_FILE"
		return
	fi
	python3 - <<'PY' 2>/dev/null || true
import ipaddress, subprocess
out = subprocess.check_output(["ip", "-4", "-o", "addr", "show", "scope", "global"], text=True)
for line in out.splitlines():
    parts = line.split()
    if "inet" in parts:
        iface = ipaddress.ip_interface(parts[parts.index("inet") + 1])
        print(f"{iface.network.network_address}/{iface.network.prefixlen}")
        break
PY
}

read_extras() {
	[ -f "$EXTRA" ] || return 0
	grep -E '^[0-9]' "$EXTRA" 2>/dev/null || true
}

reload_fail2ban() {
	if command -v fail2ban-client >/dev/null 2>&1; then
		fail2ban-client -t >/dev/null 2>&1 && fail2ban-client reload >/dev/null 2>&1 || true
	fi
}

apply_ignoreip() {
	local lan
	lan=$(get_lan_cidr "${1:-}")
	[ -e "$JAILS" ] || { echo "missing $JAILS" >&2; return 1; }
	local line="ignoreip = 127.0.0.1/8 ::1"
	[ -n "$lan" ] && line="$line $lan"
	line="$line 224.0.1.0/24"
	local e
	while read -r e; do
		[ -z "$e" ] && continue
		case " $line " in
			*" $e "*) ;;
			*) line="$line $e" ;;
		esac
	done < <(read_extras)
	python3 - "$JAILS" "$line" <<'PY'
import os, sys
path, line = sys.argv[1], sys.argv[2]
# Follow jail.d symlink so the package file stays the home of record.
real = os.path.realpath(path)
text = open(real, encoding="utf-8", errors="replace").read().splitlines(True)
out = []
replaced = False
for raw in text:
    if raw.lstrip().lower().startswith("ignoreip"):
        nl = "\n" if raw.endswith("\n") else ""
        out.append(line + nl)
        replaced = True
    else:
        out.append(raw)
if not replaced:
    if out and not out[-1].endswith("\n"):
        out[-1] += "\n"
    out.append(line + "\n")
open(real, "w", encoding="utf-8").writelines(out)
PY
	reload_fail2ban
	echo "$line"
}

asterisk_enabled() {
	local src=""
	if [ -f "$AST_OVERRIDE" ]; then
		src=$AST_OVERRIDE
	elif [ -e "$JAILS" ]; then
		src=$JAILS
	else
		echo false
		return
	fi
	python3 - "$src" <<'PY'
import re, sys
text = open(sys.argv[1], encoding="utf-8", errors="replace").read()
# Last [asterisk] enabled= wins in this file.
enabled = None
in_ast = False
for raw in text.splitlines():
    line = raw.strip()
    if line.startswith("[") and line.endswith("]"):
        in_ast = line.lower() == "[asterisk]"
        continue
    if in_ast:
        m = re.match(r"enabled\s*=\s*(\S+)", line, re.I)
        if m:
            enabled = m.group(1).lower() in ("true", "yes", "1", "on")
print("true" if enabled else "false")
PY
}

jail_list() {
	fail2ban-client status 2>/dev/null | sed -n 's/.*Jail list:[[:space:]]*//p' | tr ',' ' ' | xargs -n1 echo 2>/dev/null || true
}

emit_status_json() {
	python3 - "$JAILS" "$EXTRA" "$AST_OVERRIDE" "$(asterisk_enabled)" <<'PY'
import json, os, re, subprocess, sys

jails_path, extra_path, override_path, ast_enabled = sys.argv[1:5]
known = ["sshd", "asterisk", "recidive", "pbx3-api-badbots"]

def run(args):
    try:
        p = subprocess.run(args, capture_output=True, text=True)
        return p.returncode, p.stdout, p.stderr
    except FileNotFoundError:
        return 127, "", "not found"

def service_running():
    rc, out, _ = run(["systemctl", "is-active", "fail2ban"])
    if rc == 0 and out.strip() == "active":
        return True
    rc, out, err = run(["fail2ban-client", "ping"])
    return rc == 0

def extras():
    out = []
    if os.path.isfile(extra_path):
        for line in open(extra_path, encoding="utf-8", errors="replace"):
            tok = line.strip()
            if tok and tok[0].isdigit():
                out.append(tok)
    return out

def ignoreip():
    if not os.path.exists(jails_path):
        return []
    text = open(jails_path, encoding="utf-8", errors="replace").read()
    m = re.search(r"(?im)^\s*ignoreip\s*=\s*(.+)$", text)
    if not m:
        return []
    return [t for t in m.group(1).split() if t]

def parse_jail(name):
    rc, out, err = run(["fail2ban-client", "status", name])
    info = {
        "name": name,
        "enabled": False,
        "currently_failed": 0,
        "currently_banned": 0,
        "banned_ips": [],
    }
    if rc != 0:
        return info
    info["enabled"] = True
    m = re.search(r"Currently failed:\s*(\d+)", out)
    if m:
        info["currently_failed"] = int(m.group(1))
    m = re.search(r"Currently banned:\s*(\d+)", out)
    if m:
        info["currently_banned"] = int(m.group(1))
    m = re.search(r"Banned IP list:\s*(.*)$", out, re.M)
    if m:
        info["banned_ips"] = [ip for ip in m.group(1).split() if ip]
    return info

running = service_running()
active = []
if running:
    rc, out, _ = run(["fail2ban-client", "status"])
    m = re.search(r"Jail list:\s*(.*)$", out, re.M)
    if m:
        active = [j.strip() for j in m.group(1).split(",") if j.strip()]

names = []
for n in known + active:
    if n not in names:
        names.append(n)

jails = []
banned = {}
for name in names:
    info = parse_jail(name) if running else {
        "name": name,
        "enabled": False,
        "currently_failed": 0,
        "currently_banned": 0,
        "banned_ips": [],
    }
    if name == "asterisk":
        info["enabled"] = ast_enabled == "true"
        if not info["enabled"]:
            info["currently_failed"] = 0
            info["currently_banned"] = 0
            info["banned_ips"] = []
    elif name not in active:
        info["enabled"] = False
    jails.append(info)
    for ip in info["banned_ips"]:
        banned.setdefault(ip, []).append(name)

print(json.dumps({
    "service_running": running,
    "asterisk_jail_enabled": ast_enabled == "true",
    "jails": jails,
    "banned": [{"ip": ip, "jails": js} for ip, js in sorted(banned.items())],
    "whitelist": extras(),
    "ignoreip": ignoreip(),
}, separators=(",", ":")))
PY
}

case "$cmd" in
	status)
		emit_status_json
		;;

	unban)
		ip=${1:-}
		jail=${2:-}
		valid_ipv4 "$ip" || { echo "invalid ip" >&2; exit 2; }
		if [ -n "$jail" ]; then
			case "$jail" in
				*[!a-zA-Z0-9_-]*) echo "invalid jail" >&2; exit 2 ;;
			esac
			fail2ban-client set "$jail" unbanip "$ip" >/dev/null 2>&1 || true
		else
			for j in $(jail_list); do
				[ -z "$j" ] && continue
				fail2ban-client set "$j" unbanip "$ip" >/dev/null 2>&1 || true
			done
		fi
		echo "unban $ip done"
		;;

	whitelist-list)
		read_extras
		;;

	whitelist-add)
		ip=${1:-}
		valid_ip_or_cidr "$ip" || { echo "invalid ip/cidr" >&2; exit 2; }
		mkdir -p "$(dirname "$EXTRA")"
		touch "$EXTRA"
		chmod 644 "$EXTRA" 2>/dev/null || true
		if grep -qxF "$ip" "$EXTRA" 2>/dev/null; then
			echo "already listed: $ip"
		else
			echo "$ip" >> "$EXTRA"
			echo "added: $ip"
		fi
		apply_ignoreip >/dev/null
		;;

	whitelist-del)
		ip=${1:-}
		valid_ip_or_cidr "$ip" || { echo "invalid ip/cidr" >&2; exit 2; }
		[ -f "$EXTRA" ] || { echo "nothing to delete"; exit 0; }
		grep -vxF "$ip" "$EXTRA" > "$EXTRA.tmp" || true
		mv "$EXTRA.tmp" "$EXTRA"
		chmod 644 "$EXTRA" 2>/dev/null || true
		echo "removed: $ip"
		apply_ignoreip >/dev/null
		;;

	apply-ignoreip)
		apply_ignoreip "${1:-}"
		;;

	jail-asterisk)
		sub=${1:-status}
		case "$sub" in
			on|true|YES|yes)
				mkdir -p "$(dirname "$AST_OVERRIDE")"
				cat > "$AST_OVERRIDE" <<'EOF'
# Operator override from System → Fail2ban. Package default in pbx3-jails.conf stays fleet-off.
[asterisk]
enabled = true
EOF
				chmod 644 "$AST_OVERRIDE"
				reload_fail2ban
				echo "asterisk jail enabled"
				;;
			off|false|NO|no)
				mkdir -p "$(dirname "$AST_OVERRIDE")"
				cat > "$AST_OVERRIDE" <<'EOF'
# Operator override from System → Fail2ban. Package default in pbx3-jails.conf stays fleet-off.
[asterisk]
enabled = false
EOF
				chmod 644 "$AST_OVERRIDE"
				reload_fail2ban
				echo "asterisk jail disabled"
				;;
			status)
				asterisk_enabled
				;;
			*)
				echo "usage: jail-asterisk on|off|status" >&2
				exit 2
				;;
		esac
		;;

	*)
		echo "usage: $0 status|unban|whitelist-list|whitelist-add|whitelist-del|apply-ignoreip|jail-asterisk" >&2
		exit 2
		;;
esac
