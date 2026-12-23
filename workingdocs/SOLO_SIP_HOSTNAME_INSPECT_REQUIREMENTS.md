# Solo SIP hostname inspect — requirements

**Status:** Locked **2026-12-23**. **Not scheduled** — after basic system functions are stabilised.  
**Repos when built:** **pbx3** (inspect apply script, FQDN/carrier list, installer/solo posture) · **pbx3api** (Firewall GET/PUT for the switch + accepted-name list) · **pbx3spa** (Firewall panel). Fleet homes unchanged.  
**Related:** [`UFW_SHOREWALL_MIGRATION.md`](UFW_SHOREWALL_MIGRATION.md) **F0–F2** · [`LETSENCRYPT_PER_TENANT_FQDN.md`](LETSENCRYPT_PER_TENANT_FQDN.md) §9 (historical Shorewall STRING) · [`HOME_SIP_LOGGING_REQUIREMENTS.md`](HOME_SIP_LOGGING_REQUIREMENTS.md) · TODO **0aa** (Fail2ban panel) · **0m** (solo install).

---

## 1. Purpose

Give a **singleton / solo** home the same class of door-knocker defence sail65 had with Shorewall `fqdninspect`: inbound UDP SIP that does **not** name this PBX is **silently dropped** and logged. Scanners must not receive a SIP reply.

Fleet already has this class of control on the **SBC** (unknown domain / scanner → log + drop, no SIP reply). Fleet homes stay **`:5060` from SBC IP(s) only**. This lock is **solo/direct only**.

---

## 2. Why this shape

| Fact | Implication |
|------|-------------|
| UFW cannot match SIP payload | Source allow-list stays UFW. Hostname inspect is a sidecar. |
| Native nftables has no `xt_string` equivalent | Cannot search for a hostname at an arbitrary offset. Fixed-offset nft match is a poor copy of sail65. |
| `iptables-legacy -m string --algo bm` still does the Shorewall job | Untidy next to UFW/nftables; acceptable for the mid-term on Ubuntu 24.04. |
| PJSIP / Asterisk answer SIP | Any inspect that runs *after* the packet reaches Asterisk advertises a SIP stack (`401` / `403` / `404`). Silent drop must happen in the kernel, before Asterisk. |
| Fail2ban is reactive | First knocks still reach Asterisk unless the kernel drops them. Fail2ban remains the second stage for sources that already know the FQDN and then guess credentials. |
| Hardphone SIP TLS is mid-term | Short-term traffic is **UDP 5060**, including manually configured desks. TLS payload cannot be hostname-inspected. |
| Local SBC on the singleton | Would silent-drop, and would add OpenSIPS, a DB, and a second SIP hop. Rejected as the first path: simplest is the kernel filter. |

eBPF can do the same silent drop later if `xt_string` disappears. It is not the v1 tool.

---

## 3. Locks

| # | Lock |
|---|------|
| **S0** | **Scope = solo/direct.** Fleet profile does **not** install or apply hostname inspect. Fleet SIP face remains the SBC + UFW “5060 from SBC”. |
| **S1** | **Surface = UDP 5060** (or `globals.bindport` if that remains the SIP bind). v1 does **not** inspect TCP 5060 or TLS 5061. |
| **S2** | **Silent drop.** A UDP 5060 datagram that fails inspect is **DROP**ed. No SIP reply, no ICMP. Log the source as a possible incursion. |
| **S3** | **Match = our hostnames already in the DB.** Accept if the payload contains `sip:<fqdn>` for **`globals.fqdn`** or any non-null **`cluster.fqdn`**. Operator does **not** type a URL. Same name list sail65 `fqdninspect` used. |
| **S4** | **UFW stays the source allow-list** (**F0**, **F5**, **F10**). Inspect runs on packets UFW has already allowed toward SIP. Default solo SIP source remains the LAN CIDR until the operator widens it. |
| **S5** | **Mechanism:** keep the system `iptables` alternative on **`iptables-nft`**. Inspect apply calls **`/usr/sbin/iptables-legacy`** in its **own table**. Do not rewrite UFW’s nftables rules. Do not bring Shorewall back (**F7**). |
| **S6** | **Operator control = Firewall panel switch**, default **Off**. Presence of an FQDN does **not** turn inspect on. Phones aimed at a raw IP, and LAN-only solo, must keep working until the operator enables it. |
| **S7** | **Firewall panel shows accepted names read-only** (instance FQDN + tenant FQDNs). No iptables/nft editor. |
| **S8** | **Carrier pass:** inbound INVITE often arrives as `sip:<DID>@<public-IP>` and may omit our hostname. When inspect is On, UDP 5060 from each resolved **`trunks.host`** (IP, or A/AAAA of a carrier hostname) is accepted **without** the hostname match. `host=dynamic` / registration trunks do not get a source pass until a concrete peer IP exists. |
| **S9** | **Refresh** the inspect rules when the switch changes, when tenant FQDNs are created/updated/deleted, and when trunk host/active state changes. |
| **S10** | **Fail2ban stays behind inspect.** Inspect drops nameless scanners. Fail2ban still bans credential guessing on packets that were admitted. Solo `[asterisk]` jail enable remains **0aa** / operator; this lock does not replace that panel. |
| **S11** | **Default Off on install and on migrate.** ETL **M2** (`fqdninspect='NO'`) stays. sail65 YES does not auto-enable inspect on the new home. |
| **S12** | **Lab gate before ship:** on a solo box, prove `iptables-legacy -m string` + `xt_string` coexist with UFW nftables; FQDN REGISTER/INVITE pass; IP-only scanner SIP is dropped with no reply; carrier DID INVITE from trunk host passes; inspect Off restores today’s UFW-only path. |

**Reuse:** `globals.fqdninspect` YES/NO may remain the stored switch (API already allows it). SPA exposes it on **Firewall**, not Network / System Globals.

---

## 4. Packet path (solo, inspect On)

1. Datagram arrives on UDP **5060**.
2. **UFW / nftables:** source must be allowed (LAN CIDR, or a widened Firewall source). Else drop.
3. **iptables-legacy inspect table:**
   - source is a resolved carrier `trunks.host` → accept
   - else payload contains `sip:<accepted-fqdn>` → accept
   - else **LOG + DROP**
4. **Asterisk** sees only accepted packets. REGISTER / INVITE / auth as today.
5. Failed auth / unidentified requests can still feed Fail2ban.

Inspect **Off:** skip step 3. Behaviour is today’s UFW + Asterisk + Fail2ban.

---

## 5. Operator

Firewall panel (solo only):

- **SIP hostname inspect** — Off / On (default Off)
- **Accepted names** — read-only list
- Warning when turning On: phones must register to the FQDN; desks still pointed at the raw IP will stop; enable when SIP is reachable beyond a trusted LAN

Fleet Firewall panel: hide or no-op the switch.

Logs: inspect drops should be visible under existing **System → Logs** (syslog / a dedicated inspect log). Exact log file is an implement choice; the operator must be able to see that a source was dropped as a possible incursion.

---

## 6. Non-goals (v1)

- Restoring Shorewall.
- Payload inspect inside UFW or native nftables.
- PJSIP `match_header` / `match_request_uri` / Contact ACL as the door-knocker control (those still send SIP replies).
- Local OpenSIPS / SBC / Docker on the singleton.
- SIP TLS hostname inspect.
- TCP 5060 inspect.
- IPv6 hostname inspect (UFW remains dual-stack for the allow-list; v1 inspect is IPv4 unless lab shows otherwise).
- eBPF.
- Auto-on because SIP source is `any`.
- Changing fleet home SIP posture.

---

## 7. Implement order when scheduled

1. Lab-prove **S12** coexistence on px1 solo (or another solo).
2. **pbx3** apply script: build accept names + carrier IPs; install/flush the legacy table; log prefix; hook refresh points (**S9**).
3. **pbx3api** Firewall (or sysglobals) expose switch + accepted names; solo-only.
4. **pbx3spa** Firewall switch + read-only names + warning.
5. MkDocs solo: when to turn inspect On; FQDN vs IP registration; carrier DID@IP pass.
6. Optional later: Fail2ban jail on the inspect log; IPv6; TCP; TLS; eBPF if `xt_string` goes away.
