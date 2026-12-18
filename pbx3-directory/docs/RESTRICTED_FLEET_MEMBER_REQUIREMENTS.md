# Restricted fleet member (parked / DOA)

**Status:** **DOA for heritage cutover** (2026-12-05) — parked. Not building.  
**Related:** **`FLEET_TRUNK_PEERING_DECISION.md`** · **`SBC_PRODUCT_TRACKS.md`** (domainless / SBC-realm AoR — parked) · **`MIGRATE_PROVISION_CONTINUITY_LAB.md`** · TODO **0v**

---

## Killer (2026-12-05)

Hybrid REGISTER (direct desks + portable via SBC; cloud home; restricted catalog member) was attractive to avoid mass outbound-proxy / SBC re-aim.

**Stopper:** PBX3 endpoints auth as **shortuid (SUID)**, not the old SARK **pkey** / dialable name. Unprovisioned heritage phones still REGISTERing as the old identity **will not match** after ETL — solo or fleet, SBC or direct.

So “don’t touch the phones” fails at **identity**, before UFW/SBC topology matters. Onboarding requires at least username/password (and usually server) change — provisioning, manual SIP UI, or a future domainless/`suid`-realm product (parked).

**Operator call:** plan is **DOA**; do not spend mule/challenger effort on this posture for migrate-without-handset-change.

**Cutover lock (2026-12-05):** Sites whose desks are **manually provisioned / manually managed** (no RPS/stream re-aim) **stay on sail65** until those handsets can be given PBX3 **shortuid** identity (or a future dual-auth shim is deliberately built). PBX3 ETL/solo mule is fine for dialplan/UI A/B; it is **not** a drop-in REGISTER target for untouched heritage phones.

---

## Original intent (archive)

Cloud home (public SIP face): heritage desks REGISTER **direct** (site CIDR in UFW); portable softphone/WebRTC via **SBC**; optional catalog **restricted** member (**no** happy-path tenant move). Trial was to be current software, no guardrails.

Kept here so the idea is not rediscovered without the SUID note.
