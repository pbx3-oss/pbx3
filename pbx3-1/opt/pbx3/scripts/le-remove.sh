#!/bin/bash
# Remove the Let's Encrypt certificate for this instance and fall back via apply-active-cert.sh.
# Used by DELETE /certificates/letsencrypt. Run as root (syshelper).
# Does not remove a purchased custom certificate.

set -euo pipefail

LE_DOMAIN_FILE="/opt/pbx3/etc/identity/le-domain"
TLS_ACTIVE_JSON="/opt/pbx3/etc/identity/tls-active.json"
APPLY_SCRIPT="/opt/pbx3/scripts/apply-active-cert.sh"
LE_LIVE_BASE="/etc/letsencrypt/live"

domain=""
if [ -f "$LE_DOMAIN_FILE" ]; then
	domain=$(tr -d '\n' < "$LE_DOMAIN_FILE")
fi
if [ -z "$domain" ] && [ -n "${1:-}" ]; then
	domain="$1"
fi

if [ -n "$domain" ]; then
	if command -v certbot >/dev/null 2>&1; then
		certbot delete --cert-name "$domain" --non-interactive 2>&1 || true
	fi
	rm -rf "${LE_LIVE_BASE}/${domain}" 2>/dev/null || true
fi

rm -f "$LE_DOMAIN_FILE"
# apply-active-cert.sh rewrites tls-active.json (custom → LE → snakeoil).
if [ -x "$APPLY_SCRIPT" ] || [ -f "$APPLY_SCRIPT" ]; then
	/bin/sh "$APPLY_SCRIPT"
else
	echo "le-remove: missing $APPLY_SCRIPT" >&2
	exit 1
fi

echo "Let's Encrypt certificate removed."
