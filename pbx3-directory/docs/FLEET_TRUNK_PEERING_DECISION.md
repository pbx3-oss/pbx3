# Fleet trunk and peering placement — architecture decision

**Status:** Locked (2026-07-09)  
**Audience:** Product, fleet implementers (pbx3, pbx3api, pbx3spa, pbx3cagi, pbx3sbc, control-plane)  
**Supersedes:** Ad-hoc “trunks on node vs SBC” discussion; aligns **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §3 with **`pbx3sbc/workingdocs/PEERING-PLAN.md`**.

---

## 1. Decision summary

| Deployment | Where carrier trunks live | Where phones register | Tenant move cutover |
|------------|---------------------------|------------------------|---------------------|
| **Fleet** (catalog + SBC tier) | **SBC only** (`pbx3sbc`, OpenSIPS `drouting`) | SBC (stable FQDN / pool) | SBC `domain.setid` repoint — **no carrier/DNS change** |
| **Solo / Rule 6** (no fleet SBC) | **Node** (today’s model) | Node FQDN | DNS + trunk alignment per **`TENANT_MIGRATION_RUNBOOK.md`** |

**Fleet rule:** Nodes are **not** carrier endpoints. Every fleet node has a fixed **`Egress`** trunk (and optional **`EgressFailover`**) to the SBC pool only. Carrier selection, DID mapping, LCR, and PSTN failover live on the **SBC**.

**Explicitly rejected for fleet:** Long-term hybrid (phones via SBC, carriers direct to node). That preserves migration friction, split cutover surfaces, and per-node public SIP exposure.

---

## 2. Rationale

### 2.1 Tenant mobility

Outbound routes store real trunk `pkey` values in `route.path1..path4`. Trunks are **instance-owned** and **excluded** from the tenant export mini-DB. After import, `path1='ael3'` dangles unless that trunk exists on the destination — invisible to a panel admin.

With SBC-fronted peering:

- Tenant miniDB carries **dialplan policy** (what may egress).
- **`path1`** is always **`Egress`** on fleet nodes (not operator-chosen).
- Move = data export/import + SBC repoint; **no trunk remap**, no virtual-trunk map table.

### 2.2 Single edge for signaling

Phones already register to the SBC (`tenant.pbx3.com` → SBC → node). Inbound carrier INVITEs naturally land on the same edge. Keeping trunks on nodes would require a second cutover (carrier IP / DID reprovision) on every move.

### 2.3 Acceptable tradeoff: SBC as PSTN choke point

Moving trunks to the SBC **does** concentrate PSTN failure domain on the edge tier. That is intentional for fleet product shape — the same tier that already owns phone registration. Mitigation is **redundant SBC instances (active–passive + VIP)** with **local projected routing DBs**, not distributing carriers back onto nodes — see §6.

**Principle (unchanged):** Runtime call path (phone → SBC → node → carrier) must survive control-plane or catalog outages. Management path (Fleet Console, S3 mutations) is best-effort for *changes*, not a runtime dependency for established calls.

### 2.4 Founding principle — replaceable edge; one-way catalog (Rules 7–8)

**`DESIGN_RULES.md`** Rules **7** and **8** are fleet founding constraints:

1. **SIP is the runtime API** — phones, carriers, and nodes integrate via standard SIP/RTP. The edge is a **discrete component** behind **`SbcFleetAdapter`**, not hard-wired to pbx3sbc/OpenSIPS internals.
2. **Fleet metadata feeds the SPA; not the reverse** — S3/catalog (`instance-index`, `meta.json`, optional `dids.json`) is an **ops signpost** for pickers and orchestration. Schemas hold **fleet facts**, not SPA routes, form keys, or panel layout. After instance select, panel truth is the **node API**.

**Swap story:** catalog intent (S3) → adapter projects to edge → SIP to nodes. Replace edge = new adapter implementation; nodes, tenant DB, and orchestrator job model unchanged.

**Customer-operated edge:** supported in principle — same adapter contract or documented manual projection; PBX3 nodes remain standard **`Egress`** downstream peers.

---

## 3. Layer ownership

| Layer | Owns | Does not own |
|-------|------|----------------|
| **SBC** (`pbx3sbc`) | Carrier gateways (trusted-peer IP ACL), **inbound DID delivery** (compiled → node/setid), outbound prefix → carrier, inbound `is_from_gw`, tenant `domain` → dispatcher `setid`; `uac_registrant` only when a carrier requires it; **number dialect** normalize/render per Peer | Tenant extensions, IVR, queues, per-tenant egress *policy*, **inroute regex behaviour** |
| **Node** (fleet instance) | Extensions, dialplan, CoS, route auth/CLID, **`Egress`** trunk to SBC | Carrier trunks, LCR, `path2`–`path4` failover to carriers |
| **Tenant miniDB** | Route `dialplan` patterns, **`inroutes.pkey`** (Asterisk regex/mask), auth PIN, CLID, active flags; `path1` = `Egress` | Carrier names, registration credentials, SBC delivery rows |
| **Fleet Console / control plane** | Orchestrates move, S3 catalog, `SbcFleetAdapter.repointTenant` | Per-call routing (never in hot path) |

### Call flows (fleet)

**Extension → extension (on-node or cross-tenant via SBC):**

```text
Phone → SBC (usrloc / dispatcher) → Node Asterisk → dialplan
```

**Extension → PSTN:**

```text
Phone → SBC → Node Asterisk
    → tenant route dialplan match + policy (auth, CoS, CLID)
    → seize Egress trunk → SBC
    → SBC: $rU length > 7 → do_routing("0") → carrier
```

**Inbound PSTN:**

```text
Carrier → SBC (is_from_gw — trusted peer IP)
    → SBC delivery lookup: DID → dispatcher setid (compiled projection)
    → Asterisk backend on that node
    → tenant inroutes: pkey regex match (block, singleton, or split range — one mechanism)
    → openroute / closeroute / IVR / extension (unchanged tenant logic)
```

Peering script detail: **`pbx3sbc/workingdocs/PEERING-PLAN.md`**.

---

## 4. Phase A — fleet `Egress` trunk (nodes)

Phase A ships **before** SBC peering Phases 1–4. Goal: every fleet node dials PSTN **only** via SBC, even if carrier selection on SBC is not live yet.

### 4.1 Instance trunks (fleet AMI / onboarding)

| Trunk `pkey` | Purpose | Cardinality |
|--------------|---------|-------------|
| **`Egress`** | Primary signalling peer to SBC pool | **1 per instance** (required on fleet nodes) |
| **`EgressFailover`** | Secondary SBC pool member | **0–1** (optional) — **seed only today**; cagi failover **not implemented** |

**Future — trunk availability & SBC failover:** Edge box HA — **`SBC_HA_FAILOVER_REQUIREMENTS.md`**. Node qualify / optional EgressFailover — **`FLEET_EGRESS_AVAILABILITY_REQUIREMENTS.md`**. Lab uses **`qualify_frequency=0`** because SBC does not answer OPTIONS for Egress qualify; production needs OPTIONS handling and visible trunk health.

**Properties (conceptual — align with existing trunk schema / generator):**

- **Peer URI:** SBC stable edge FQDN (VIP/EIP) from directory `sbc-fleet.sip_proxy_fqdn` — **`SBC_HA_FAILOVER_REQUIREMENTS.md`**. Lab may use explicit member URI.
- **Scope:** Instance-level, **not** tenant-scoped. Identical on every node in the fleet (template / onboarding seed).
- **Auth:** Typically IP-trust / no registration (node ↔ SBC is fleet-internal). Carrier registration is SBC-side only.
- **UFW / firewall:** Node accepts SIP **from SBC source IP(s) only** on fleet nodes (replaces `fqdninspect` STRING match for fleet posture).

### 4.2 Route model (fleet nodes)

| Field | Fleet behaviour |
|-------|-----------------|
| **`dialplan`** | Unchanged — primary egress *permission* filter |
| **`path1`** | Always **`Egress`** (hidden in SPA or implicit default) |
| **`path2`–`path4`** | Unused — carrier failover is SBC-side |
| **SPA trunk picker** | Hidden on fleet nodes; shown on solo (Rule 6) |

**pbx3cagi:** Load route policy (auth, etc.) from tenant DB; dial via `Egress` — **no trunk failover loop** on the node. See **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §11.3.

### 4.3 Fleet detection

Fleet vs solo behaviour is gated by instance posture (e.g. directory / fleet flag in instance meta, or presence of `Egress` trunk template). Solo installs keep today’s trunk picker and real carrier trunks on the node.

### 4.3.1 Two postures — trunk panel visibility (2026-07-13; create lock 2026-08-10)

| Posture | Node trunks panel | Carrier / PJSIP peers |
|---------|-------------------|------------------------|
| **Solo** (no SBC) | **Show** real carrier trunks (old behaviour) — the node *is* the PSTN edge | On the node |
| **Fleet** | Show **`Egress`** (+ later **EgressFailover**) as the node’s PSTN face — status/SBC host — **not** SBC/Twilio peers | On **SBC admin** (Peers / Registrations / Number routes / DID aliases) |

**Fleet Create vs Edit (locked 2026-08-10; Egress edit surface 2026-09-03):**

| Action | Fleet | Solo |
|--------|-------|------|
| **Create** trunk | **Hidden / API 403** — carriers are SBC-side | Allowed |
| **Edit** trunk | **Allowed** for manufactured **`Egress`** / **`EgressFailover`** — **narrow surface** below | Allowed (full form) |
| **Delete** | **Hidden / API 403** for manufactured Egress trunks | Allowed |

**Fleet manufactured Egress edit surface (2026-09-03):** `Egress` / `EgressFailover` are **seeded system peers**, not carrier trunks. Naive operators must not rewrite peer identity.

| Editable | Locked (readonly / hidden; API ignores or rejects) |
|----------|-----------------------------------------------------|
| **Transform** (primary — habit → fleet wire) | Name (`pkey`), Technology, Host, SIP registration, Peername, Username, Trunkname, Password, PJSIP overlay |
| Caller ID, In prefix, Device recording, Call progress | Privileged, Match |
| Common name, Description | **Active** forced **YES** (Active=NO drops GenAst fleet mode); **Delete** blocked |

Host / VIP changes: reseed / onboard (`seed-fleet-egress-trunk.sh`), not Trunks → Edit. SPA shows Host readonly so operators can still “see the wire.”

Hiding carrier trunks on a fleet node is **correct** (carrier peering is SBC-side). Hiding *everything* with no Egress stand-in is a UX gap — operators lose “see the wire” confidence. Do **not** put carrier Peers back on the golden trunks list under fleet posture.

**Rejected:** per-ITSP “provider profiles” / wizards (Twilio pack, etc.). Too many providers, each different; profiles rot. Keep generic SIP objects on the SBC (and solo node trunks as today). Detail: **`pbx3sbc/workingdocs/PEERING-PLAN.md`** §0.1.

### 4.4 Phase A deliverables (checklist)

- [x] Fleet AMI / onboarding: **`seed-fleet-egress-trunk.sh`** seeds `Egress` (+ optional `EgressFailover`).
- [x] Generator uses trusted peer template for `Egress` host (existing `pjsip_trunk_trusted.tmpl`).
- [x] **pbx3cagi:** fleet mode — single `Egress` dial; no multi-trunk failover on node.
- [x] **pbx3spa / pbx3api:** `GET fleet-posture`; route panels hide trunk paths on fleet nodes.
- [x] Move preflight: **`FleetPreflightService`** verifies active `Egress` trunk.

---

## 5. SBC peering (carriers + DIDs)

Implementation follows **`pbx3sbc/workingdocs/PEERING-PLAN.md`** (Phases 0–6). This decision doc does not duplicate that plan; it **locks placement**:

| Concern | Owner |
|---------|--------|
| `dr_gateways`, `dr_rules`, `dbaliases`; `registrant` only if needed | **pbx3sbc** schema + `pbx3sbc-admin` CRUD |
| OpenSIPS route branches (`FROM_CARRIER`, `do_routing("0")`, etc.) | **pbx3sbc** `opensips.cfg.template` |
| Group IDs | Outbound = **0**, inbound DID = **1** |
| PSTN vs internal from Asterisk | `$rU` length **> 7** → carrier; **≤ 6** → endpoint path |

**Build order after Phase A Egress:**

1. Peering Phase 0 — tables + `drouting` module (no route change).
2. Phases 1–2 — outbound to carrier (+ failover).
3. Phases 3–5 — inbound carrier ID, **DID delivery projection** to backend setid.
4. Phase 6 — polish, `dr_groups` multi-tenant if needed.

**Validated baseline:** Inter-extension via SBC on **`sbc.pbx3.com`** (tenant **`dhbm8x`** → Golden **`08jzwn`**, 2026-07-08). Peering extends the same edge.

### 5.1 Operational caveats (locked)

#### Carrier authentication — trusted peer is the default

Most **Tier 2 and above** carriers use **IP-trusted peering**, not SIP registration:

- Carrier signalling IPs live in **`dr_gateways`**; inbound identification via **`is_from_gw(-1, "n")`**.
- Outbound is relay to the same gateway addresses — no REGISTER handshake.
- **`uac_registrant`** / **`registrant`** table is for the **minority** of carriers that require client registration. Implement the module and admin CRUD, but do **not** design the happy path around registration.
- **pbx3sbc-admin:** gateway CRUD is the primary carrier onboarding surface; registrant rows are an advanced/per-carrier option.

#### DID mapping — two layers; regex lives on the node

Inbound DID handling is **not** one problem solved in one place. Split **delivery** (which node receives the carrier INVITE) from **behaviour** (what Asterisk does with the call).

| Layer | Question | Mechanism | Authoring |
|-------|----------|-----------|-----------|
| **SBC** | Which **node/backend** gets this DID? | `dr_rules` (groupid **1**) — **compiled projection**, not hand-typed | Fleet orchestrator / reconcile job from catalog + `inroutes` |
| **Node (tenant)** | Where does the call **go** (ext, IVR, queue)? | **`inroutes.pkey`** — Asterisk-format **regex/mask** | Tenant admin (existing inbound-route panels) |

**On the node, one expression type covers everything.** `inroutes.pkey` is documented as *“inbound number, CLID or mask (in Asterisk format)”* — a **regex**, not a fixed contiguous block assumption. A tenant can define:

- a **block** (`_+441234567XXX`),
- a **singleton** (`_+441234567890`),
- or a **split / non-contiguous range** (multiple rows, or one pattern with alternation),

without a separate “singleton vs block” data model on Asterisk. That flexibility **stays on the node**; the SBC does not replicate dialplan semantics.

**SBC delivery projection (author once, derive):** see **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §11.9–§11.10.

- **Source of truth for behaviour:** tenant `inroutes` (regex `pkey` + `openroute`/`closeroute`/CLIP/transform).
- **Source of truth for homing:** S3 directory (`tenant → node` in `meta.json`; optional **`dids.json`** for reseller/trunker — see **`DID_ASSIGNMENT_DESIGN.md`**).
- **SBC rows are derived:** `DID → tenant → node → setid` — regenerated on **move** / Fleet reassign, never independently edited under fleet. SBC must **not** offer edit/delete of `fleet=did` rows — **`FLEET_DID_HOP1_LOCK.md`**.

**Default SBC projection:** one `dr_rules` row per active inbound DID (full E.164 as prefix → tenant’s current `setid`). Longest-prefix with a full number is effectively exact match — works for scattered singletons without `alias_db`.

**Optional compression:** when reconcile detects a **contiguous** set of `inroutes` DIDs for one tenant, collapse to one prefix rule — an optimisation only, never assumed at design time.

**`alias_db` / Filament DID aliases:** PEERING-PLAN fallback when `do_routing("1")` finds no match — **not** the primary fleet model. **Direction 2026-07-29:** retire from the product surface (confusing parallel inventory; anything useful is Number route + PBX inroutes). See **`SBC_PRODUCT_TRACKS.md`** § Product direction — retire Filament DID aliases. Do not teach operators to maintain prefix + alias side by side.

**Tenant move:** `inroutes` regex rows travel in the tenant miniDB; SBC delivery rows are **bulk-regenerated** to the new `setid` in the same job as `domain.setid`. No carrier reprovision.

#### Dispatcher destinations — literal IP only (locked 2026-07-30)

Fleet Asterisk backends (dispatcher `destination`, Domain Routes destinations, Peers with role **Asterisk** / Number-route targets) must be **`sip:<IPv4|IPv6>:port`**, not a DNS name.

OpenSIPS **can** resolve a hostname when *sending* to the node, but reverse-path logic (`GET_DOMAIN_FROM_SOURCE_IP`, “is this from fleet Asterisk?”) compares packet **`$si`** to the stored destination / `attrs`. A hostname row does not match the source IP (seen on golden).

**Product rule:** Filament + `FleetNodeProvisioner` reject DNS in those fields. Carrier **outbound** Peers may still use FQDN (Route53). Optional `attrs` `source_ip=` remains useful when destination IP and signaling source ever diverge; it does not license hostname destinations.

---

## 6. SBC high availability — fleet prerequisite

**Settled 2026-07-14;** SLA / promote detail locked **2026-07-20** in **`SBC_HA_FAILOVER_REQUIREMENTS.md`**.

A single SBC is acceptable for **lab / golden validation**. **Production fleet** label requires **≥2 SBC hosts** for redundancy — not for signaling capacity. A signaling-only OpenSIPS box handles far more call setup than we expect unless media is anchored at the edge (see §6.1 — **do not** put RTP on the SBC by default).

| Requirement | Notes |
|-------------|--------|
| **Active–passive pair (preferred)** | Two identical `pbx3sbc` images; **one VIP / EIP** (or equivalent single phone-facing address) on the active member; warm standby for box failure. Idle capacity is insurance, not waste to monetize via active–active. **Detail:** **`SBC_HA_FAILOVER_REQUIREMENTS.md`**. |
| **No shared live routing DB** | Shared MySQL/RDS only relocates the SPOF and forces owning a resilient DB. **Product rule:** call path must not depend on a live shared DB. Each member has a **local** DB; directory/S3 remains home-of-record; standby stays warm via projection / rebuild from catalog (see §6.0). |
| **Local DB (current)** | Lab and product path today: **MariaDB** per SBC member (OpenSIPS `db_mysql`). **SQLite + Litestream** is **parked** — see §6.0. |
| **Directory record** | `sbc-fleet` with `sip_proxy_fqdn` (**VIP / stable edge name**), `admin_api_url`, `member_hosts` — see **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §4.1 |
| **Node `Egress` / `EgressFailover`** | Point at the stable SBC address (VIP). Optional second URI for break-glass. **Availability:** fleet nodes must **qualify** Egress via OPTIONS; SBC must respond — see **`FLEET_EGRESS_AVAILABILITY_REQUIREMENTS.md`**. |
| **RTO / nines** | Promote + re-register **~15–20 min**; ~4 nines aspirational and **surface-dependent**. Control plane: **managed \| auto** promote modes — **`SBC_HA_FAILOVER_REQUIREMENTS.md`** (reopened 2026-07-21). |

**Rejected as default:** shared live MySQL behind an SRV “identical pool,” DNS **SRV as primary phone HA**, and horizontal scale-out of signaling for volume. SRV / active–active remains a later ops option if drills prove we need it — not the product direction.

**Not a blocker for:** Peering on single `sbc.pbx3.com`, Phase A Egress on golden/bzy54n, lab mobility.

**Is a blocker for:** “production fleet” SLA claims before active–passive + failover rehearsal are documented and tested (promote drill gate in **`SBC_HA_FAILOVER_REQUIREMENTS.md`**).

### 6.0 Local DB engine — MariaDB now; SQLite + Litestream **parked** (2026-07-20)

**Current (do this):** Each SBC member runs a **local MariaDB** store (OpenSIPS `db_mysql` + `pbx3sbc-admin`). Call path = local DB only. Directory/S3 remains HoR; rebuild / promote = **re-project from catalog** plus **MariaDB backup/restore** — v1 backup path shipped (**`SBC_BACKUP_RESTORE_REQUIREMENTS.md`**); restore drill still the production gate. Not Litestream.

**Parked (do not chase):** Earlier direction (**2026-07-14**) preferred **SQLite** (`db_sqlite`) + optional **Litestream** WAL→S3 for single-file portability. **Parked 2026-07-20** — no spike, no cutover, no Litestream work while the edge is MariaDB. Litestream is SQLite-only and **irrelevant** to the current engine. Revisit only on an explicit product ask.

| Piece | Status |
|-------|--------|
| **MariaDB (local)** | **Active** — lab `sbc.pbx3.com` and product path |
| **SQLite + Litestream** | **Parked** — historical portability idea only |
| **Directory / S3 HoR** | Unchanged — catalog authoritative; edge is projection |
### 6.1 WebRTC / WSS endpoints (fleet edge)

**Settled 2026-07-14** (product framing). **SBC lab green 2026-08-03:** browser WSS → SBC → **ordinary SIP UDP home** → RTP bypass; **home TCP 8089 can stay closed** (proven on golden).

**Business driver:** Same **stable edge** for webphones as desk phones — **endpoint setup simplicity** (one WSS/SIP proxy forever; instance move = edge repoint). Not a requirement to make last-gen backends understand WebRTC (they already do).

#### The model (proxy-registrar, not a WSS tunnel)

OpenSIPS terminates **SIP-over-WSS** for browsers only. Toward fleet homes it speaks **classic SIP (UDP 5060)** — same dispatcher / domain / usrloc story as desk phones. That is intentional and powerful:

- **One WSS cert/port** for all tenants (e.g. `sbc.pbx3.com:8089`)
- **No per-instance public TCP 8089** for SBC clients
- Home “WebRTC” endpoints = **UDP + fleet `outbound_proxy` + `webrtc=yes`** (media/ICE/DTLS) — not client-facing WSS on the node
- Track‑A / SIP homes can share the edge without speaking WSS to the world

```text
Browser ──WSS :8089──► SBC ──SIP UDP :5060──► Home Asterisk
Browser ◄════ media ICE/DTLS-SRTP (bypass SBC) ════╝
```

#### Signaling vs media (do not conflate)

Browser WebRTC **always** has a media path (ICE → DTLS-SRTP). **SIP-over-WSS** is only signaling. Terminating WSS on an SBC and forwarding classic SIP to the home instance does **not** by itself put RTP through the SBC, and does **not** make a non-WebRTC Asterisk speak browser media.

| Path | Role |
|------|------|
| **SIP over WSS** | Call control client ↔ **SBC only** |
| **SIP UDP** | SBC ↔ **home instance** (REGISTER / INVITE / …) |
| **DTLS-SRTP / ICE** | Audio — usually home Asterisk ↔ browser (bypass) |

#### Backend compatibility

| Backend | Webphone (browser) |
|---------|-------------------|
| **PBX3** | Supported — fleet edge path above (UDP + `webrtc=yes`); optional singleton-direct instance WSS for lab |
| **Last-gen previous PBX** | SIP-capable homes share the same edge/WSS story once media is WebRTC-capable on the home; beta also used instance WSS |
| **Older previous PBX (no WebRTC media)** | Signaling-only WSS→UDP gateway does **not** yield browser audio. Full support would need a **media gateway** (e.g. rtpengine). **May never be worth it** — separate go/no-go, not implied by WSS-on-SBC. |

#### RTP at the edge

**Default remains RTP bypass** (signaling only at SBC). Do not anchor media for capacity or “because SBCs do media.” Revisit media anchoring only for a concrete need (e.g. WebRTC↔legacy non-WebRTC protocol translation, topology hiding). That is a **separate project** from active–passive HA and from WSS signaling normalization. Research: **`RTPENGINE_SELECTIVE_ENGAGE.md`** (selective engage, load model — not locked).

#### Today (lab / product)

| Layer | WebRTC / WSS |
|-------|----------------|
| **pbx3sbc** | **W1 lab green on the SBC** — pbx3sbc **`main`**; checklist **`pbx3sbc/workingdocs/~/GiT/pbx3-ops/devdocs/oss-move/WEBRTC_W1_SBC_LAB.md`**. Live: **:8089/ws**; SDP media rewrite skipped for WSS/ICE (RTP bypass). |
| **Instance (Asterisk)** | **Fleet edge:** `transport-udp` + `outbound_proxy` + `webrtc=yes` (`pjsip_webrtc.tmpl`); PrepDial tenant-FQDN Dial. **Public TCP 8089 not required** for SBC clients. Optional **singleton-direct** lab: instance `transport-wss` `:8089`. |

Client: **`wss://sbc.pbx3.com:8089/ws`** + SIP user = shortuid + **SIP domain = tenant** (need not match WSS host).

**SIP domain ≠ DNS (desk already; W1 must respect):** Fleet does **not** require a public A record for each tenant FQDN. The tenant string is the **SIP domain / registrar name**; OpenSIPS **`domain`** table maps it to setid → home node. Prefer clients (and SPA **line test**) with **WSS host = shared edge**, **SIP domain = tenant**. Collapsed UIs may force optional public tenant DNS + LE — a tradeoff, not the default desk model. Lab: **`WEBRTC_WSS_LAB.md`** § Fleet edge W1 architecture · § SIP domain vs next hop.

**Media strategy for WebRTC-capable homes:** prefer **Asterisk-anchored / bypass SBC**. RTPEngine at edge only if a future requirement forces protocol translation (e.g. older non-WebRTC backend + browser).

**TURN/STUN:** app / MSP concern; not pbx3sbc v1. **ICE fail observability:** none proactive today (parked referback — **`WEBRTC_WSS_LAB.md`** § Parked — ICE failure observability).

#### Implementation order (historical — phases 1–4 done for SBC lab)

```text
1. UDP edge stable     — soak, peering, Phase A
2. TLS on SBC          — LE on sbc FQDN
3. WSS listener        — proto_wss; SIP toward home; RTP stays bypass  [lab green]
4. Provision template  — wss://sbc…; home webrtc tmpl UDP + proxy
5. Media gateway        — only if non-WebRTC backends need browser (optional / maybe never)
```

**Does not block:** SBC soak (UDP phones), peering, Phase A Egress, move wizard v1 (UDP endpoints).

### 6.2 SIP TLS hardphones (mid-term — not today)

**Locked 2026-08-25** in **`SBC_PRODUCT_TRACKS.md`** gap **#1**. Do **not** implement until scheduled.

Same proxy-registrar pattern as §6.1 WSS:

```text
Phone ──SIP TLS :5061──► SBC ──SIP UDP :5060──► Home / most carriers
```

- **Outbound proxy** on the phone = edge FQDN (`sbc.pbx3.com`) so existing **LE** certs apply; **SIP domain** stays tenant.
- **Mix OK:** TLS desks + UDP Peers; home Asterisk stays UDP.
- **RTP bypass** remains default. Optional home **SDES SRTP** and **rtpengine** are separate (not MVP).
- **Effort ballpark:** ~2–4 d lab / ~1 wk productize — see tracks doc.

---

## 7. Solo / direct-to-node (Rule 6)

Per **`DESIGN_RULES.md`** Rule 6: single-box installs stay frictionless — no catalog, no SBC, no forced `Egress` abstraction.

- Real carrier trunks on the node.
- Route `path1`–`path4` and SPA trunk picker **unchanged**.
- Tenant migration (if ever needed) uses **`TENANT_MIGRATION_RUNBOOK.md`** — DNS cutover + trunk pkey alignment on destination.

Fleet features (Fleet Console, SBC repoint move wizard) are **opt-in** when org + directory + SBC are provisioned.

---

## 8. Break-glass and migration paths

| Scenario | Path |
|----------|------|
| **Fleet tenant move (happy path)** | Export/import + `SbcFleetAdapter.repointTenant` |
| **Fleet SBC down (calls in flight)** | Existing dialogs may complete; new registrations/PSTN need SBC — fail over to standby SBC / HA address |
| **Fleet SBC down (prolonged)** | Emergency: point carrier at node IP + temporary node trunks — **unsupported product path**, ops runbook only |
| **Non-SBC fleet member** | **`TENANT_MIGRATION_RUNBOOK.md`** (S8.5–S8.6) — DNS + manual catalog |

---

## 9. Implementation sequence (locked order)

```text
1. SBC soak          — more tenants/handsets on current edge (in progress); brand list: **`pbx3sbc/workingdocs/SBC_SOAK_ENDPOINT_REFERENCE.md`**
2. Phase A           — Egress trunk on fleet nodes; SPA/cagi fleet route behaviour
3. SBC peering 0–4   — carrier outbound + inbound DID → backend (PEERING-PLAN)
4. B′ control plane  — gatekeeper, §2.6.1 IAM (done), Fleet Console shell
5. Phase C           — move wizard (SBC repoint + tenant export/import)
6. WebRTC / WSS      — §6.1; after UDP edge proven; interim = node :8089 (beta); SBC WSS = endpoint simplicity
```

**Deferred:** S7 recordings S3 until B′ gatekeeper. Solo trunk model unchanged throughout. **WebRTC fleet mobility** deferred to step 6 (interim hybrid supported / in beta).

---

## 10. Open items (not blocking this decision)

| Item | Owner | Note |
|------|--------|------|
| SBC active–passive runbook | pbx3sbc fleet docs | **Requirements locked (2026-07-20):** **`SBC_HA_FAILOVER_REQUIREMENTS.md`** — VIP/EIP + warm standby; local DB; sync + promote drill; implement later |
| **SBC local DB — SQLite + Litestream** | pbx3sbc | §6.0 — **parked (2026-07-20)**; current engine **MariaDB**; do not spike unless reopened |
| `GET_DOMAIN_FROM_SOURCE_IP` hostname gap | pbx3sbc | **Noted** — store Asterisk source IP in dispatcher `attrs`; optional polish |
| **WebRTC / WSS on SBC** | pbx3sbc | §6.1 — `proto_wss` + TLS on VIP; RTP bypass; **interim/beta:** node `:8089` |
| Older non-WSS previous PBX webphone | Product | Needs media gateway — optional / maybe never; not implied by WSS-on-SBC |
| Phone TLS termination | Product | SBC vs node — overlaps §6.1 TLS track |
| `sbc-fleet.v0.json` schema | pbx3-directory | Directory contract for adapter; `sip_proxy_fqdn` = VIP / stable edge name |
| **Restricted fleet member** (cloud hybrid REGISTER) | Product | **DOA 2026-12-05** — SUID auth ≠ old pkey; heritage phones need identity change anyway. Stub **`RESTRICTED_FLEET_MEMBER_REQUIREMENTS.md`**. |
---

## 11. References

| Document | Role |
|----------|------|
| **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §2–§3 | SBC-required fleet, egress model, Phase A scope |
| **`pbx3sbc/workingdocs/PEERING-PLAN.md`** | OpenSIPS `drouting` implementation phases |
| **`FLEET_SYSTEM_OVERVIEW.md`** | Stakeholder runtime vs management path |
| **`IMPLEMENTATION_PLAN.md`** § S8.10 | Program schedule |
| **`TENANT_MIGRATION_RUNBOOK.md`** | Direct-to-node / break-glass migration |
| **`DID_ASSIGNMENT_DESIGN.md`** | Mode A (inroutes-only) vs Mode B (central registry); S3 layout; projection |
| **`pbx3sbc/docs/MASTER-PROJECT-PLAN.md`** §4 | TLS & WebRTC on OpenSIPS (planned) |
| **`DESIGN_RULES.md`** Rule 6 | Solo frictionless path |
| **`DESIGN_RULES.md`** Rules 7–8 | Replaceable edge; catalog → SPA one-way |
| **`ARCHITECTURE_REVIEW_SCORECARD.md`** | Drills, dimension scores, red-team checklist |
| **`SBC_HA_FAILOVER_REQUIREMENTS.md`** | VIP/EIP + warm standby; RTO / promote drill (2026-07-20) |
| **`SBC_BACKUP_RESTORE_REQUIREMENTS.md`** | Cold DR (≠ HA promote) |

---

## 12. Change log

| Date | Change |
|------|--------|
| 2026-09-03 | §4.3.1 — fleet Egress / EgressFailover **narrow edit surface** (transform + dialplan knobs); lock peer identity; Delete + Active=NO blocked |
| 2026-07-20 | §6 — HA detail → **`SBC_HA_FAILOVER_REQUIREMENTS.md`** (VIP/EIP promote, 15–20 min RTO, reject SRV primary, Occam over seconds) |
| 2026-07-20 | §6.0 — **park** SQLite + Litestream; current local engine **MariaDB**; Litestream irrelevant while on MariaDB |
| 2026-07-14 | §6.0 — prefer **SQLite** on-box for portability + **Litestream** for S3/standby WAL; lab stays MySQL until soak. §6 HA/WebRTC settlements earlier same day. |
| 2026-07-14 | §6 HA settled: **active–passive + VIP**; **no shared live DB**. §6.1: webphone SIP≠media; beta = node WSS; PBX3 + last-gen previous PBX OK; SBC WSS for endpoint simplicity; RTP bypass; older previous PBX needs media GW (maybe never) |
| 2026-07-13 | §4.3.1 — solo vs fleet trunk panel; reject ITSP profiles; DNS outbound / IP inbound → **PEERING-PLAN** §0.1 |
| 2026-07-09 | **`FLEET_EGRESS_AVAILABILITY_REQUIREMENTS.md`** — future OPTIONS qualify, EgressFailover, trunk health; §4/§6 cross-links |
| 2026-07-09 | §2.4 founding Rules 7–8 — replaceable edge; SIP runtime API; catalog → SPA one-way |
| 2026-07-09 | §6.1 WebRTC/WSS — out of v1; interim node :8089; target WSS on SBC |
| 2026-07-09 | DID: two-layer model — regex `inroutes` on node; SBC delivery projection only; per-DID default |
| 2026-07-09 | Caveats: trusted-peer default (not registration); SRV pool HA preference; dispatcher IP lookup noted |
| 2026-07-09 | Initial decision doc — fleet = SBC peering only; solo = node trunks; Phase A Egress spec; HA prerequisite |
