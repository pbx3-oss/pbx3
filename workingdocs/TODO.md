# PBX3 ToDo list

**Last updated:** 2026-12-28 (0ag serving-locale fleet identity and remaining cases)
**Branch:** Product **`main`** (feature branch + PR only). Private session state: **`~/GiT/pbx3-ops`**. Cloud SPA: **https://app.pbx3.com** (prefer Pages over Vite for multi-PBX hop).

**New session:** suggested “what next?” + open items named in handoff Resume. Closed ledger: **`archive/TODO_DONE_LOG.md`**.

### Suggested “what next?” order

0af. **CoS after +E.164 (CAGI deny)** — feature branches **`feat/cos-e164-cagi`**. Lock: **`COS_E164_CAGI_REQUIREMENTS.md`**. Deny in CAGI OutVoip after Mangle; phones stay on tenant context; seeds are `+` prefixes / `INTL`. Lab convert rewrites legacy Asterisk tokens. Phase 1 non-`+E.164` handling committed on **`feat/cos-non-e164`** (**`SERVING_LOCALE_DISCUSSION_TODO.md`** item **8**); ship CAGI deb before the matching pbx3/API/SPA change.  
0ag. **Serving-locale numbering plan** — **`SERVING_LOCALE_NUMBERING_PLAN_PROPOSAL.md`**. Items **1–13** locked in **`SERVING_LOCALE_DISCUSSION_TODO.md`**. Phase 1 (item **8**) committed on **`feat/cos-non-e164`**; phase 2 (items **10–13**), phase 3 (items **1**, **2**, **3**, **6**), phase 4 (item **7**), and outbound caller identity (item **14**) committed on **`feat/country-presets`**, with SBC changes on **`feat/country-emergency`**. Phase 5 (item **4**, fraud detection and tenant allowed numbers) committed on **`feat/country-presets`**. Phase 6 (items **5**, **9**, upgrades, country changes, and tenant moves) committed on **`feat/country-presets`**, with SBC admin changes on **`feat/country-emergency`**. Phase 7 solo lab run completed with **aelintra/sipplabs** (`feat/serving-country-pack`); fixes for shared-trunk numbering, extension barring, and the 141 prefix committed on **`feat/country-presets`**; awaiting review. Fleet lab found and fixed receive-path bugs (SBC short-call marker, tenant-FQDN `SbcDomainRoute`), fleet ordinary outbound identity (CAGI treated Egress as an external caller), six-digit service codes (`_XXXXXX` plus Egress `cos_map`), and short inbound caller ID (`123` was prefixed with `+`). Fleet inbound caller ID, hairpin forwards, withheld, and GB service codes then passed with a simulated carrier. **Left:** replace the SBC UK-only inbound national CLI fallback (item **1 Later**); fleet country change and tenant move still need a matching carrier and a second home. Before release, decide how to handle existing extensions that store the legacy `ipphone.abstimeout` default of 1440 seconds, which now limits outbound calls; implement configurable per-carrier caller identity and verify hairpin calls with real carriers (item **14**).
0ah. **First-run setup panel** — separate scoping topic for novice Linux users. **`FIRST_RUN_SETUP_PANEL.md`**. Not scoped or scheduled.
0ae. **SPA visual design pass** — on **`main`** (spa **#40**, api **#14**, pbx3 **#46**, docs **#7**). Locks: **`pbx3spa/workingdocs/PANEL_PATTERN.md`** (FormSelect height, primary blue, system UI font, monospace for datablocks only, Save vs Commit cue). Extension provision recovery is **Once** + **Save** (Reset to Once removed). Spec: **`PROVISIONING_SERVER_REQUIREMENTS.md`**. Timezone dual help stays as-is. **Left:** live inspect Fleet FormSelect and the tenant switcher (no Gatekeeper on solo; switcher is non-admin only). Prefer **https://app.pbx3.com** for Fleet.  
0t. **OSS bug reporting — email fallback** — create a dedicated bug-report mailbox (operator). Default path remains **GitHub Issues** on **`pbx3-oss/*`** (account required); email = side door for people without GitHub / private detail. Then wire into README / CONTRIBUTING / SECURITY as appropriate. See **#39**.  
0y. **sail65 → pbx3spa panel & variable gap triage** — walk through **`pbx3spa/workingdocs/SAIL65_PANEL_GAP_AUDIT.md`** (captured 2026-12-18) and mark each disconnect **Deliberate**, **Erroneous**, or **Deferred**. **Pass 1 (2026-12-18/19):** all 5 **Erroneous** fixes shipped (~~`globals.edomain` in `NetworkView` + move `sendedomain` from `SysglobalsEditView` → `NetworkView`~~; ~~`ipphone.abstimeout` default `1440` → `NULL` bug + API/SPA allow~~; ~~`ipphone.provisionwith` solo `IP`\|`FQDN`~~; ~~`ipphone.pkey` rename~~; ~~`cluster.int_ring_delay`~~). **Deliberate:** `route.auth`/`alternate`, `globals.operator`/`sysop`, `globals.abstimeout` (unused at runtime; removed from `SysglobalsEditView`, API allowlist kept for TLS test script), `hostname`, `cluster.devicerec` (unused at runtime; `cluster.callrecord_1` owns tenant default), `OTR`/`OTRR` removal, `play_busy`/`play_congested` binary-only (`SIGNAL` not in `pbx3cagi`), multicast paging `page`/`sarkmcast` (will not port; leftover `page` table stays). **0z (2026-12-22):** hid unused `MONITORING_FIELDS`. ~~Minor cleanup crumbs~~ **done (2026-12-23):** unused `editOperator`/`editSysop` SPA round-trip + `GenClass` `OPERATOR`/`SYSOP` export dropped; API allowlist kept. **Pass 2 (2026-12-20):** §2–§6 triaged. **Erroneous implemented:** seed `cluster.syspass` from `globals.syspass` at create, then runtime CAGI + `*30*`/`*31*` use `cluster.syspass`; hide `globals.sipflood`; expose/update `cluster.active` and skip generation when Inactive; Extension Save writes/clears AstDB `srktwin`; strip stale `SIGNAL` help; ~~`cluster.countrycode` → `indications.conf`~~ (Commit maps default tenant dial code to Asterisk `country=`). **2026-12-23:** Extension **Delete voicemail** / **Reset voicemail PIN**, **Reboot** / **Sync**, and Extensions/Custom Apps **xref** implemented on feature branches. Custom extension (`cdialstring`) will not be ported. Logs keeps the SIP text/pcap list for test review. **Deferred keep-list triaged 2026-12-23** (audit **§9**). **0y to-do implemented 2026-12-23**; merged to **`main` 2026-12-24** (pbx3 **#39**, api **#11**, spa **#31**): tenant `padminpass`/`puserpass`; Day timers `datemonth`/`month`; Extensions bulk create; LE Remove; Agents list extras; Conferences live status; factory reset. **Out of 0y** — `users.endpoint` / user authorization / privileges → **0ad**. **Deferred** — `blind_busy`, `bounce_alert`, LDAP (parked), IAX2 (needed later for older-system migrate), Network IPv6, `sipcapClear`, `sarkshell`, `sark3pcerts` until provisioning is offered. **Deliberate / won't do** — `dynamicfeatures` (SPA); `adopt`; `sarkwallboard` (live board belongs on Home). **2026-12-22:** Queue `greetnum` labelled **Pre-queue greeting** with sail65 `preannounce` help (column/API unchanged). Queue `strategy` labelled **Queue Strategy** with help key `queuestrategy` (route `strategy` hunt/balance help unchanged). sail65 `sarksplash` locked as Instance **Home**; leftover Dashboard labels → Home. CDR load graphs stay **0ab**.
0z. **Call recording / monitoring rationalisation (`MixMonitor`-only)** — **Lock (2026-12-22):** treat Asterisk `Monitor` as gone; capture is MixMonitor only (no in/out merge, no pause/resume). Spec: **`pbx3-directory/docs/RECORDINGS_STORAGE_DESIGN.md`** § MixMonitor-only. Merged to **`main`**. **Lab (2026-12-23):** live DID → queue with tenant `None` + queue `Inbound` records after CAGI looks up `queue.devicerec` by queue pkey (`agi_extension`). SIPp **`aelintra/sipplabs`** `./run-0z-record-pack.sh` **15/15** on px1 solo: tenant default + extension/queue overrides, inbound and outbound. CAGI queue-pkey lookup **#3** and floor **1.0.0-26** (**#4**, InNormalize + 0z) are on `main`.  
0aa. **Instance Fail2ban panel in the SPA** — **Code on feature branches `feat/0aa-instance-fail2ban` (pbx3 / pbx3api / pbx3spa):** System → Fail2ban shows jail status, banned IPs, unban, ignoreip whitelist, and Asterisk jail enable. Privileged work is `fail2ban-ctl.sh` via syshelper. Whitelist extras live in `/etc/pbx3/fail2ban-ignoreip.extra` and survive `setip`. Asterisk jail stays package-off; enable writes `jail.d/zz-pbx3-asterisk.conf`. Fleet enable asks for confirm. SBC admin Fail2ban is unchanged. Mail toggle from sail65 is out of this slice. `fail2ban.log` stays under **System → Logs**. **Lab (2026-12-23) px1 solo:** panel look OK; Asterisk jail left off. Audit: **`pbx3spa/workingdocs/SAIL65_PANEL_GAP_AUDIT.md` §6**. Jail: **`pbx3-1/opt/pbx3/etc/fail2ban/jail.d/pbx3-jails.conf`**.  
0m. **Singleton local install** — local home as **solo** (no fleet/SBC). **px1 solo** floor installed for soak (Rule 6) — host map in ops **`LAB_INVENTORY.md`**. MkDocs: **Sign in** / **Solo trial** / **Cannot log in**. Prior desk harness (Panasonic) was on retired Parallels singleton; re-soak on px1 when scheduled. **Provision security:** solo left as shipped — **no** forced home mTLS; operator sources vendor CAs (**`pbx3-docs` `admin/phone-provisioning-security`**). ~~**Solo S3**~~ — **parked:** local archive preferred; Fleet S7 unchanged. STT (**0l**) still open if Pharma/PV needs it.  
0u. **Singleton WebRTC — ICE host-map audio proof** — test **as shipped** on **px1 solo** (not retired Parallels): `icesupport` + `[ice_host_candidates]`, **no** `stunaddr` change. **Decision:** green two-way audio → **keep**; red/flaky → reconsider Asterisk `stunaddr`. Prerequisites: WebRTC ext; solo WSS **`:8089`** bind; Line quality Register→call→audio. Notes: **`WEBRTC_WSS_LAB.md`**. Host prep: **`~/GiT/pbx3-ops/TODO_OPS.md`**.
0k. **Phone provisioning — reinstate** — **A–C10** + rehome + **#23b** + brand mules + **ghost-call knobs** + ~~**#23c snomXml**~~ + ~~**#23e expand preview**~~. **Panasonic** + expand-preview cleartext on **`main`**. **Assist, not core.** ~~Solo/fleet mTLS policy~~ — **locked 2026-11-14:** solo as-is; fleet edge mTLS optional when CAs tipped; operator owns vendor CAs (**§8** + MkDocs security discussion). ~~**Domainless / SBC-realm handset AoR**~~ — **parked 2026-12-01:** keep **SIP domain = tenant FQDN** + outbound proxy = SBC; move/conversion via provisioning, not edge `suid→tenant` redesign (`pbx3-directory/docs/SBC_PRODUCT_TRACKS.md`). Brand tracks: **`FANVIL_…`** · **`GRANDSTREAM_…`** · **`POLY_…`**. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md`**.
0l. **Audio transcription (pluggable)** — provider interface for VM + recordings; choose backend; solo vs fleet S3 plumbing. Potential first-out driver: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`**.  
0e. **Customer migrate ETL v2 — more fixture tests** — offline migrate + optional lab load; CDR→sipplabs when ready (private **`aelintra/sark-to-pbx3`**). **MkDocs (2026-11-12):** run sequences + full `bin/` command reference (`--serving-cc`, etc.) on ETL **`main`** (**#3**). **Schema pin + auto-handle (2026-11-12):** `sql/target` verbatim pin + prefer live DDL + CI **`schema-pin`** (ETL **#4** / **#5**). REQUIREMENTS **#11** named-pickup **mapping** still open (schema presence ≠ map). **Also:** **#14** / **#15**. **2026-12-23:** **#15** already rewrites DiD keys to `+E.164`; **solo** migrate still needs carrier-trunk `inbound_transform` (fleet leaves it empty). Reminder lives in private ETL **`workingdocs/TODO.md`**. Product: **`NUMBER_WIRE_POLICY.md`** migrate row. **Built-tenant fleet ingest V1** shipped: lock **`FLEET_BUILT_TENANT_INGEST_REQUIREMENTS.md`** · `tenant:ingest-built` · MkDocs **`fleet/ingest-compatible-db`** (CLI + enroll + DID hop-1; **§0** rename `pkey=default` before ingest). SPA ingest panel = later (I5). Tip/host: **`~/GiT/pbx3-ops/TODO_OPS.md`**.  
0e2. **Migrate → provision continuity lab** — assess Device-drop / empty `provision` / operator touch before expanding ETL (**#23c** dual-family shipped — classic `snom.*` stays for migrate). Spec: **`MIGRATE_PROVISION_CONTINUITY_LAB.md`** (product stub) · private **`sark-to-pbx3/docs/MIGRATE_PROVISION_CONTINUITY_LAB.md`**. **Lock (2026-12-05):** manually provisioned/managed desks **stay on sail65** until shortuid identity can be applied — PBX3 AoR ≠ old pkey; see **`RESTRICTED_FLEET_MEMBER_REQUIREMENTS.md`** (DOA hybrid) · **0v**.
0h. **Trunk carrier-face normalization** — describe / transform / normalize inbound+outbound Peer face so homes stay carrier-agnostic (fleet wire `+E.164`). Stub: **`pbx3-directory/docs/TRUNK_CARRIER_FACE_NORMALIZATION_REQUIREMENTS.md`**. **Solo inbound on `main`:** `trunks.inbound_transform` + CAGI `InNormalize` + GenAst `in-<pkey>`. **Lab (2026-12-23) px1 solo:** dummy-trunk smoke rewrote national and already-`+` DIDs; live carrier DID kept as `+E.164` with trunk `0:+44`; PSTN call matched Ingress and reached queue `1000`. Fleet Peer dialect / §5.4 remain. Solo migrate companion stays **0e**.  
0j. **Docs / info tidy (after office build-out)** — parked **2026-08-30**. Operator continues building the office system and files issues as found; then one tidy pass: (1) **`tt_help_core` quality** — each exposed `?` should cover *what it is*, *what it is for*, *format* when non-obvious (start high-friction: Fleet DIDs, Inbound/Class, Trunks/transform, Tenants); SoT stays SPA help, not a hand-maintained field encyclopedia. (2) **MkDocs SPA map** — Tenant / Instance System / Fleet “where do I start / how panels fit” (+ screenshots); thin workflow pages, optional short formats cheat sheet; no duplicate per-field digest. Prior coverage work: **`FIELD_HELP_*_EXPOSED.md`** (wiring done). **2026-12-25:** office fixture started as a later screenshot source (named tenant, desks, IVR, hours, drama DIDs). **MkDocs SPA screenshots parked** until screen design is settled; documentation review is a separate exercise.  
5d. **Outbound drouting group per home** — **parked past first candidate (2026-08-19):** design accepted; most customers do not need multi-country trunks for v1. Later out: **`ORIGIN_OUTBOUND_ROUTING_DESIGN.md`**. Spec: **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md` §9**. Lab workaround (park Twilio rule) stays lab-only until then.  
6. **pbx3api `.deb`** — **deferred** (packaging week); clone-at-tag / tip is enough. Cadence lock: **cagi** deb-first; **pbx3** floors + tip between; **`REPOS_AND_RELEASES.md`** § Packaging cadence · try-it packaging posture.  
6a. **Home / package versioning** — **should-do before a painful break** (not first-out). Know which home is on which **pbx3 / cagi / api** floor+tip; survive mixed floors; plan for a future breaking change without tribal memory. Open item below · **`REPOS_AND_RELEASES.md`**.  
8. **Toll fraud / velocity** — plan **Accepted**; **WP0 + WP3 + WP1** done (2026-08-11). Remainder deferred (V4 / SBC floor / Wangiri). Spec: **`FLEET_TOLL_FRAUD_VELOCITY_IMPLEMENTATION_PLAN.md`**.  
9. **Multi-AZ lab** — instances in **different AZs** (WebRTC / RTP proof).  
10. **pbx3cagi Phase 4** — optional domain file splits / named cmd enums (cosmetic structure; no feature change). Phases **0–3.2** done on `main`. Parked; unblocked when wanted. Spec: **`pbx3cagi/workingdocs/REFACTOR_PLAN.md`**.  
12. **Instance shadowing** / S10.7 / S8.9 (parked).  
13. **AMI wallboard** — **won't-do as a separate panel (2026-12-23).** Live board features belong on Instance **Home**. CDR load graphs stay **0ab**.
14. **Fleet node health ≠ Asterisk** (parked — also **N3** on first-out checklist).  
15a. **Gatekeeper auth.sqlite backups** — **should-do** before multi-user / first real MSP ops. Local SQLite (`GATEKEEPER_AUTH_DB`) holds fleet users, tokens, TOTP, notify prefs, health/edge state — **no backup today**. **Regular** copy to org bucket `control/` (not Litestream; matches single-host + rebuild posture). Open item below · **`CONTROL_HOST.md`**.  
16. **Fleet auth cookie/SSO (blocked)**.  
18. **S7+** attested PCI — customer ask.  
19. **SBC Track A lab** — third-party PBX (± FreePBX/previous PBX) behind SBC — still open. **`SBC_PRODUCT_TRACKS.md`** Track A.  
19b. **SBC SIP TLS (hardphones)** — **mid-term, not today.** Posture locked **2026-08-25**: TLS :5061 phones ↔ SBC; UDP homes/carriers; reuse `sbc.pbx3.com` LE; mix OK. Spec: **`SBC_PRODUCT_TRACKS.md`** gap **#1** · **`FLEET_TRUNK_PEERING_DECISION.md`** §6.2.  
20. **Grafana / door-knock geo** (parked).  
21. **Pre-first-release — SPA bundle diet** (parked — **N1**).  
23. **Provisioning — reinstate (instance-local)** — **A–C10** + rehome green (2026-10-02). Assist-not-core. Brand tracks: Fanvil / GS / Poly sub-projects (parked). Spec: **`PROVISIONING_SERVER_REQUIREMENTS.md`**. 
23b. **Fleet tenant moves — docs review + more soaks** — **docs review done (2026-10-02):** MkDocs **`fleet/tenant-move`**. **2026-10-06:** cutover/rollback auto-project DID hop-1 (`TenantMoveRunner` + `DidInventory::projectToSbc` setid override). **More soaks** remain operator. **2026-10-08:** custom MOH files pack with `tenant:export` (branch **`feat/tenant-move-moh-media`**).  
23d. **Tenant move — wipe-time CDR harvest (future)** — in-flight legs finish on source; CDR is canonical and home-local. Intent locked: before wipe, scoped dump + **`rsync`/scp** + `uniqueid` merge into dest `master.db` (fail closed; no whole-`master.db` rsync). **Not** a fleet CDR warehouse. Spec: **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md` §9.1** · MkDocs **`fleet/tenant-move`**.
24. **SPA list action icons component** (parked).  
25. **Number wire Phase 2 / D2–D4** (parked) — companion **0h** trunk carrier-face stub.  
27. **Instance API digest deepen** (optional).  
30. **Optional SBC media plane / rtpengine** (parked) — selective engage only; load model in **`pbx3-directory/docs/RTPENGINE_SELECTIVE_ENGAGE.md`**. Triggers: LAN-edge / Track A / Peer; see try-it Appendix A.  
31. **Incident notify (parked)** — tenant callout teams → ConfBridge + optional SMS; previous PBX `mcstcaller` heritage. Spec: **`INCIDENT_NOTIFY_REQUIREMENTS.md`**. Est. **~5–7 d** v1 (voice MVP **~4–5 d**). Not first-out.  
36. **Legacy PBX admin panels — open backlog** — **`pbx3spa/workingdocs/LEGACY_PBX_PANEL_BACKLOG.md`**. **P1 CoS (Class of Service): done pending lab sign-off (2026-08-23)**. **Reports:** inline Export PDF/CSV on Greetings, Day/Holiday timers, Route profiles, CoS only. **Tenant custom MOH:** lab green (2026-08-25) — upload/play/delete + `moh reload` (no Commit for file swaps); Custom MOH Active still Save. **Recordings:** panel shipped (R1/R1.5/S7); unified list filters + play spinner **done (2026-08-26)**. **Extension named call/pickup groups:** `named_call_group` + `named_pickup_group` — lock **`EXTENSION_NAMED_PICKUP_GROUPS.md`**; **pickup manual L3 OK** lab `.31`; sipplab pack pending. **BLF SUBSCRIBE:** tmpl `allow_subscribe=yes` + `subscribe_context=$clst`; **Snom BLF OK** lab `.31`; **Yealink** — phone config under investigation (Asterisk assumed OK). **Parking:** `parkinghints=yes` + **`parkedcallreparking=both`**; fleet timeout FQDN Dial + COS `901`–`903` + `*5` preferred — golden OK (2026-09-26). ETL: **`~/GiT/private offline migrate tool`**. **PJSIP config wizard:** won't-do. **P2+ (2026-12-23):** factory reset **implemented** (System → Factory reset); shell / LDAP / pcap deferred; wallboard won't-do as a panel (Home). **Third-party certs:** deferred until provisioning is offered.
37. **Audio transcription (pluggable)** — provider interface; choose backend. Potential first-out: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`** · **0l**.  
38. **Instance API security — industry review** — **should-do / not scheduled (2026-10-04):** baseline (Sanctum + abilities + cluster scope + opt-in TOTP + HTTPS + fail2ban badbots) is mid-tier OK; backlog vs best practice: login/2FA rate-limit, token TTL/rotation, MFA-required for admins, optional `:44300` IP allowlist (SPA tradeoff), BFF/cookie later. Spec: **`INSTANCE_API_SECURITY_REVIEW.md`**. Not first-out.
39. **OSS bug reporting — email fallback (#0t)** — operator creates dedicated address; publish as fallback beside GitHub Issues on **`pbx3-oss`**. Not a helpdesk substitute.
40. **Singleton WebRTC — ICE host-map audio proof (#0u)** — lab test **as shipped** on **`.148`**; green → keep; red → reconsider `stunaddr`. **`WEBRTC_WSS_LAB.md`**.  
0ab. **Home CDR load metrics** — daily load graph, max concurrent, arrival/departure on Instance **Home**. No separate pbx3 Dashboard (sail65 `sarksplash` → Home). Spec: **`HOME_CDR_LOAD_REQUIREMENTS.md`**. Not scheduled.  
0ac. **Solo SIP hostname inspect (silent drop)** — **Lock (2026-12-23):** singleton/direct only. UDP **5060** kernel inspect: accept if payload names instance/tenant FQDN, or source is a resolved carrier `trunks.host`; else DROP + log, no SIP reply. UFW stays the source allow-list; inspect uses `iptables-legacy -m string` beside nftables. Firewall switch, default **Off**. Fleet unchanged (SBC). Spec: **`SOLO_SIP_HOSTNAME_INSPECT_REQUIREMENTS.md`**. Not scheduled — after basic system functions are stabilised.

**SIPp lab work** (pack teardown, traffic profiles, soak) lives in **[aelintra/sipplabs](https://github.com/aelintra/sipplabs)** `workingdocs/TODO.md` — not here.

---

## Open items

- [ ] **Tenant CLID blacklist — Phase 2 (parked, optional):** Desk feature code → email block **request** → tenant admin approves in SPA. **Not required** unless customers ask; spec sketch: **`CLID_BLACKLIST_REQUIREMENTS.md`** § Phase 2.

- [ ] **SBC SIP TLS — hardphones (mid-term, locked 2026-08-25):** Not building today. Phone ↔ SBC **TLS :5061**; SBC ↔ home/carriers **UDP**; reuse edge LE for **`sbc.pbx3.com`** (outbound proxy); mix TLS desks + UDP Peers OK. Effort ~2–4 d lab / ~1 wk productize. Spec: **`SBC_PRODUCT_TRACKS.md`** gap **#1** · **`FLEET_TRUNK_PEERING_DECISION.md`** §6.2. Out of MVP: SDES SRTP, carrier mTLS, rtpengine.

- [ ] **OUI soft-fill `provision` (code on `main` 2026-10-07):** API mapper + `manuf.txt`/`getmaclist` Poly filter merged (pbx3 **#69** · pbx3api **#10**). **Lab E2E open** — tip home, blank-provision MAC Save (Poly/Yealink/Snom), preserve non-empty, unknown no-op. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.4**. Edge RSA dual-cert also on **`main`** (pbx3sbc **#12**).

- [ ] **Migrate → provision continuity lab (#0e2 — 2026-10-04):** Offline inventory (+ optional lab load) for stock vs feature-rich SARK desks after v2 Device-drop. Spec **`MIGRATE_PROVISION_CONTINUITY_LAB.md`** · private **`sark-to-pbx3/docs/MIGRATE_PROVISION_CONTINUITY_LAB.md`**. Still useful; **not** a blocker for **#23c** dual-family (classic `snom.*` stays).

- [ ] **Singleton local install (#0m — 2026-09-08):** Lab solo reachable. MkDocs LAN/snakeoil on **`main`** (docs **#15**). **2026-11-14:** Panasonic desk REGISTER + LCD Name green; ETL schema ALTERs; provision PRs merged. **Provision mTLS:** locked leave-as-is + MkDocs **`phone-provisioning-security`**. **Solo S3 parked 2026-11-14** — local spool/archive + age/mount; home-owned S3 only if/when a customer needs it. Rule 6 · try-it.

- [ ] **Singleton WebRTC — ICE host-map audio proof (#40 / 0u — 2026-11-19):** On **`.148`**, test product `rtp.conf` **as shipped** (`icesupport` + `[ice_host_candidates]`, no STUN/ICE config change). Prep: WebRTC extension + solo WSS `:8089` bind (currently `:8088` only). Line quality test → two-way audio. **Green = keep** (no sail65 STUN reinvent). **Red = then** reconsider Asterisk `stunaddr`. **`WEBRTC_WSS_LAB.md`** · ops **`TODO_OPS.md`**.

- [ ] **WebRTC ICE failure observability (parked 2026-11-20 — not now):** No proactive warn/log when host+srflx ICE fails (Line test `getStats` is on-demand only). Revisit if field no-audio cases need it; no TURN product path yet. Note: **`WEBRTC_WSS_LAB.md`** § Parked — ICE failure observability.

- [ ] **Audio transcription — pluggable STT (#37 / 0l — 2026-09-08):** Simple interface + adapter(s); local spool (± S3). Solo vs fleet S3 plumbing isolated. Potential first-out: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`** · **`RECORDINGS_STORAGE_DESIGN.md`**.

- [ ] **Named pickup — sipplab L1 pack (2026-08-24):** Manual L3 **pickup OK** lab `.31` — see **`EXTENSION_NAMED_PICKUP_GROUPS.md`** § Lab status. Unattended **`./run-pickup-pack.sh`** still pending. **BLF:** Snom OK; Yealink config TBD (not blocking pickup).

- [ ] **Queue member Dial options — per queue (locked 2026-10-20):** Curated SPA/API toggles + allowlist (not free text); default `cktT`; operators may drop e.g. **`c`**. CAGI loads per-queue string (ceiling charset). Needs `_PBX3_QUEUE_SUID`. Spec: **`QUEUE_MEMBER_DIAL_OPTIONS_REQUIREMENTS.md`**. Note: **`AST_CONFIG_GENERATOR_SUBPROJECT.md` §5.2.1**.

- [ ] **pbx3api `.deb` (deferred 2026-08-11):** Optional long-haul apt polish — **not** scheduled. Clone-at-tag / tip is enough. Packaging cadence lock: **cagi** deb-first; **pbx3** release floors + tip between (no new main deb for every biggish patch); **api** stays tip. Spec: **`REPOS_AND_RELEASES.md`** § Packaging cadence · **`FLEET_TRYIT_DEPLOYMENT_REQUIREMENTS.md`** packaging posture · D6.
- [ ] **Fleet SPA — edge host health scrape (parked 2026-07-30):** Multi-edge load/mem/disk (and later door-knock country rollups) via Gatekeeper ← edge summary cron → S3 HoR → Fleet overlay. **Not** browser→SBC polling; **not** on-SBC heatmaps. Checklist in **`pbx3sbc-admin/workingdocs/HOME_SYSTEM_AND_FLEET_SCRAPE.md`**.

- [ ] **Door-knock geo heat / map (parked 2026-07-30):** Do **not** geolocate on every Home poll on the SBC. Prefer Fleet scrape path above. Edge keeps single-row geo on Door-knock View only.

- [ ] **Grafana / Homer — fleet view only, unmodified (parked 2026-07-30):** Stance locked. **SBC Home = Filament** (in-box). **Grafana** (and Homer if ever) = optional **fleet / multi-instance** observability later — operator-installed **unmodified** OSS (AGPL); no fork, no bundling into product installer, no on-licensing end users. If a use case needs modifying Grafana/Homer, **don’t do that use case**. Not next.

- [ ] **Pre-first-release — SPA production bundle diet (parked 2026-08-03):** Do **before first product release**, not now. Prefer: (1) **dynamic `import()` of line-test + JsSIP** only when Line test opens; (2) **route-level code-split** for heavy views; (3) optional split of `marked`/`dompurify` off the critical path. Repo: **pbx3spa**.

- [ ] **Backup ZIP: include `/etc/asterisk` (optional later):** Today backups cover media + DB; full Asterisk tree would help disaster recovery.
- [ ] **Extension phone image SPA (slice F) — shelved 2026-08-27:** Wait on OEM/partner portal assets (Yealink/Grandstream/…); private phoneimages repo §9.0 when ready. Handset **text** is enough until then. Spec: **`EXTENSION_PHONE_IMAGE_FROM_UA_REQUIREMENTS.md`**.

- [ ] **Extension — last register Via (support hint, 2026-08-27):** AstDB `via_addr`/`via_port` (often LAN) — optional Handset read-only later. Fleet public NAT is SBC `location.received` (ops knowledge; **no** dedicated query just for SPA). Spec: **`EXTENSION_PHONE_IMAGE_FROM_UA_REQUIREMENTS.md`** §5.1.

- [ ] **SPA list action icons — shared component (parked 2026-08-03):** Extract small **`ListEditIcon` / `ListDeleteIcon`** (or combined row-actions) in **pbx3spa** and reuse everywhere. Not urgent polish.

- [ ] **Multi-AZ fleet lab (open 2026-08-03):** Need instances in **different AZs** for WebRTC / RTP proof. Notes: **`WEBRTC_WSS_LAB.md`** Next.

- [ ] **`ipphone.desc` vs `description` — clarify / rename (parked 2026-07-29):** Schema has both; SPA/GenAst roles misaligned. Proper fix later — do not drive-by.

- [ ] **SBC Track A lab — third-party PBX (± FreePBX) behind SBC (2026-07-28):** Prove REGISTER / calls via the SBC or scratch pbx3sbc. Capture recipe / gaps — **`SBC_PRODUCT_TRACKS.md`** Track A. Foreign-PBX→pbx3 data migrate is a separate ETL later.

- [ ] **pbx3cagi Phase 4 — domain file splits (parked; optional):** Split handlers by domain (`agi_cf` / `agi_agents` / `agi_ivr` / …), named `switchdig` enums, small config module. **No intended behaviour change** — structure only; gate `make test`. Phases **0–3.2** already on `main`. Spec: **`pbx3cagi/workingdocs/REFACTOR_PLAN.md`**.

- [ ] **Gatekeeper auth.sqlite backups (#15a — 2026-09-25):** Ops continuity only (not call path). Daily or post-change **`sqlite3 .backup` / file copy** of `GATEKEEPER_AUTH_DB` → org S3 `control/{id}/…` + N-day retention + restore note in **`CONTROL_HOST.md`**. **Not Litestream** (parked elsewhere; overkill for low-churn control DB under single-host rebuild doctrine). Optional local rotate on-box. Not first-out.

- [ ] **Instance API security — industry review (#38 — 2026-10-04):** Capture only — not scheduled. Baseline OK for shared SPA→home; candidates **H1–H6** in **`INSTANCE_API_SECURITY_REVIEW.md`** (login throttle, token TTL, MFA policy, optional `:44300` allowlist, BFF, WAF). Lock before implementing anything that breaks **`app.pbx3.com`**.

- [ ] **Fleet instance health includes Asterisk (parked, pre-live 2026-07-27):** Gatekeeper node badge uses HTTP **`/up`** only. Extend probe for call-plane liveness before production. Do not block dial-alias.

- [ ] **AMI wallboard feed (#13 — won't-do as a panel 2026-12-23):** No separate wallboard. If live queue/agent board is needed, put it on Instance **Home**.

- [ ] **Line test — Asterisk-leg RTCP twin (parked 2026-08-26):** Browser `getStats` is enough for now. Future: AMI/RTCP (or hangup QoS) section beside the SPA report; multi-channel correlation is the hard part. Spec: **`pbx3spa/workingdocs/WSS_LINE_TEST_REQUIREMENTS.md`** §11.

- [ ] **Drain affordance — tenant-scoped “up calls” + wipe-when-drained (nice-to-have, parked 2026-07-23):** Not built. Best-effort AMI overlay on move jobs.

- [ ] **Tenant move — wipe-time CDR harvest (#23d — locked intent 2026-10-07):** Future slice. Before source wipe: tenant-scoped source `master.db` → dest by **`uniqueid`** diff; fail closed. Canonical accounting — must ship eventually; not a warehouse. Spec: **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md` §9.1**.

- [ ] **Inbound DISA vs CALLBACK (#8c — locked 2026-10-20):** Drop DISA; hide CALLBACK (future); secure dial-tone later ≠ classic DISA. Spec: **`DISA_CALLBACK_REQUIREMENTS.md`**. SPA/API on branches **`feat/hide-disa-callback`** / **`feat/reject-disa-callback`** (hide controls + clear on save; API reject). Related: #8 toll fraud.

- [ ] **Docs / info tidy — help quality + MkDocs SPA map (2026-08-30, #0j):** After office build-out. (1) Pass exposed `tt_help_core` for *what / what for / format*. (2) MkDocs Tenant·Instance·Fleet “where to start / how panels fit” + screenshots; no hand-maintained field encyclopedia. Issues filed during build-out feed this pass. **2026-12-25:** screenshot-source office fixture started. MkDocs SPA screenshots parked until screen design is settled; docs review is a separate exercise.

- [ ] **Outbound drouting group per home (#5d — parked past first out, 2026-08-19):** design accepted (**`ORIGIN_OUTBOUND_ROUTING_DESIGN.md`**). Not first-candidate. Spec: **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md` §9**.

- [ ] **Number wire Phase 2 / D2–D4 (parked 2026-08-06):** Phase 1 = node Mangle (**D1 = C** locked). Do not strip node Mangle until Phase-2 gate. Specs: **`NUMBER_WIRE_POLICY.md`**, **`NUMBER_WIRE_STANDARD_DRAFT.md`**. Companion: trunk carrier-face stub above.

- [ ] **Incident notify (parked 2026-08-11):** Tenant callout → ConfBridge + optional SMS. Spec: **`INCIDENT_NOTIFY_REQUIREMENTS.md`**. Est. ~5–7 d v1.

- [ ] **Fleet auth — cookie sessions / SSO (deferred — settled stance 2026-07-14):** Try-it-out auth is enough. Design: **`FLEET_AUTH_COOKIE_SSO.md`**. **Channel constraints** (SSO must not collapse planes / SPA→SBC): **`pbx3-directory/docs/FLEET_HTTP_COMMS.md`** § Direction — SSO.

- [ ] **Phase S10 — remaining:** **S10.7**/S10.2b orchestrated IAM onboard/rebuild — **parked**. Mode 4 + Mac scripts stay. Plan: **`IMPLEMENTATION_PLAN.md`** § Phase S10.

- [ ] **S10.7 — Orchestrated onboard / rebuild (parked 2026-07-15):** Interim: agent-assisted Mode 4. Design: **`SELF_SERVICE_REBUILD_DESIGN.md`**.

- [ ] **SBC Fail2ban — carrier inbound Peer auto-whitelist (deferred until next carrier onboard):** Edge-authored (Rule 13). Ban→email already shipped. Spec: **`PEERING-PLAN.md`** §0.1 · **`FLEET_OPS_NOTIFICATION_REQUIREMENTS.md`** § Fail2ban.

- [ ] **Instance shadowing (parked — framing locked 2026-07-21):** Spec: **`pbx3-directory/docs/INSTANCE_SHADOWING_REQUIREMENTS.md`**.

- [ ] **Downstream peer registration edge (future — not next):** Spec: **`pbx3-directory/docs/DOWNSTREAM_PEER_REGISTRATION_REQUIREMENTS.md`**.

- [ ] **Fleet slug / org bucket naming (cosmetic — fix later):** Product should choose a **neutral fleet slug** at provision. Design note: **`OPS_S3_RUNBOOK.md`**.

- [ ] **Phase S8 — Fleet (optional polish):** **S8.1–S8.6 shipped**. Remaining optional: LE Sync post-cutover; **`move-tenant.sh`**. See **`TENANT_MIGRATION_RUNBOOK.md`**.

- [ ] **S7+ — Attested PCI / scale (deferred):** Do not start without customer ask.

- [ ] **OSS bug reporting — email fallback (#39 / 0t — 2026-11-14):** Create dedicated bug-report mailbox. Issues on **`pbx3-oss/*`** stay primary; email = no-GitHub / private side door. Then README / CONTRIBUTING / SECURITY pointers.
- [ ] **Golden `pkey='default'` layout (investigate, low priority):** Does SPA tenant-create-only provisioning ever skip creating `default`?

- [ ] **pbx3api astamis `PJSIPShowEndpoint/{id}`:** Singular action not whitelisted — fix when implementing live endpoint query.

- [ ] **Fleet endpoint shortuid lookup — backup-derived index (parked 2026-08-20):** Do **not** catalog every extension/IVR suid on create (Rule 1). Optional later: amalgamate thin rows from latest instance `backup.zip` → e.g. `catalog/endpoint-index.json` for ops “where is this suid?”. Note: **`~/GiT/pbx3-ops/devdocs/pbx3/pbx3-directory/docs/BACKUP_DERIVED_ENDPOINT_INDEX_NOTE.md`**.

- [ ] **Home / package versioning (parked 2026-08-21 — should-do):** Not urgent today; **emotional later** if a breaking package/schema change lands and we cannot answer “who is on what?” We already have floors + tips (`TODO_OPS`, catalog `package_version`) but no operator-facing inventory / mixed-floor policy / upgrade path. Scope when scheduled: per-home reported versions (pbx3, cagi, api tip/deb), Fleet or ops visibility, rules for mixed floors, and how a breaking roll is announced/gated. Cadence backdrop: **`REPOS_AND_RELEASES.md`**. Competitive reminder only: **`~/GiT/nonGitStuff/obsidian/Ring2all.md`**.

- [ ] **LDAP — parked (2026-08-26):** SPA tenant LDAP section removed (create/edit). Schema/API/`tenantAdvanced.js` LDAP defs kept. Reinstate notes: **`pbx3spa/workingdocs/LDAP_TENANT_PANEL_PARKED.md`**. Includes known debt: **`LDAPHelperClass`** reads `globals` but LDAP columns are on **`cluster`**.

- [ ] **SPA — no Keychain on device/SIP secrets (code done 2026-08-28; operator verify):** Safari was offering iCloud Keychain save for SIP/device passwords (extension edit). Fix: never `type=password` for non-login secrets — extension SIP uses text + bullets; other panels use FormField **`obscure`** (text + disc CSS + `autocomplete=off`). Real login/account/user/fleet password fields **unchanged** (Keychain OK there). Tip: **pbx3spa `de04219`**. **Tick as you smoke (Save / leave panel — no “save password?”):**
  - [x] Extensions → Edit — SIP Password (`053c0f9`; operator OK)
  - [ ] Line quality test — SIP password
  - [ ] Trunks → Create — Password
  - [ ] Trunks → Edit — Password
  - [ ] Network → SMTP — Auth password (+ Auth user)
  - [ ] Tenants → Create — Advanced — Spy pass / Sys pass
  - [ ] Tenants → Edit — Advanced — Spy pass / Sys pass

- [ ] **Call recording MixMonitor-only (#0z — locked 2026-12-22):** On `main`. Queue `SetRecord` lookup is queue pkey. Live DID queue override + sipplabs **15/15** green. CAGI **#3** and floor **1.0.0-26** on `main`. Spec: **`pbx3-directory/docs/RECORDINGS_STORAGE_DESIGN.md`** § MixMonitor-only.

- [ ] **Instance hostname resolvable in `/etc/hosts`:** Installer sets hostname to `globals.shortuid` and writes `127.0.1.1`. Cloud-init `manage_etc_hosts` on cloned guests can rewrite that line to the clone name. Asterisk `ast_find_ourip` then logs `Unable to lookup '<shortuid>'`. Fix on `main` (pbx3 **#31**): `sync-hostname-from-globals.sh` repairs hosts even when hostname already matches; `pbx3-hostname.service` runs after `cloud-config.service`. Lab reboot persist proven.

- [ ] **Home CDR load metrics (#0ab — locked 2026-12-21, not scheduled):** Daily load graph, max concurrent, arrival/departure on **Home**. Keep existing Home CDR widgets; do not add a Dashboard panel. Spec: **`HOME_CDR_LOAD_REQUIREMENTS.md`**.
- [ ] **Solo SIP hostname inspect (#0ac — locked 2026-12-23, not scheduled):** Silent-drop UDP **5060** on solo when the packet does not name our FQDN (carrier host pass). Firewall switch default Off. After basic system functions are stabilised. Spec: **`SOLO_SIP_HOSTNAME_INSPECT_REQUIREMENTS.md`**.

- [ ] **SPA visual design pass (#0ae — on `main` 2026-12-25):** Spa **#40**, api **#14**, pbx3 **#46**, docs **#7**. Locks: **`pbx3spa/workingdocs/PANEL_PATTERN.md`**. Save vs Commit cue shipped. Timezone dual help stays as-is. **Left:** live inspect Fleet FormSelect and the tenant switcher.

- [ ] **SPA dark mode (parked 2026-12-25):** Stay light-only for now. If scheduled, do it last, after screen design is settled. Estimate then: about 9–13 days. SBC Filament is a separate surface.

- [ ] **SPA hygiene (deferred — after S8 / R1 / core panels):** Route lazy-loading + shared list/detail patterns later.

- [ ] **Customer migrate routines (revisit, low priority — end of list):** Normalize/repair remains in pbx3; ETL is private under Aelintra. other-PBX migrate separate later.

---

## Closed items

Checked-off ledger lives in **`archive/TODO_DONE_LOG.md`**. Do not re-grow a closed list here.
