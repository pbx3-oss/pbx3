# PBX3 ToDo list

**Last updated:** 2026-12-20 (0y Pass 2: countrycode → indications.conf on Commit)
**Branch:** Product **`main`** (feature branch + PR only). Private session state: **`~/GiT/pbx3-ops`**. Cloud SPA: **https://app.pbx3.com** (prefer Pages over Vite for multi-PBX hop).  

### Suggested “what next?” order

0r. ~~**S6.2 shared admin SPA on GitHub Pages**~~ — **done (2026-09-28):** **`https://app.pbx3.com`**; catalog CORS on org bucket; runtime fleet catalog switch (not one build per bucket); builders do **not** host their own SPA. Locks: **`DESIGN_RULES.md`** SPA hosting · **`OPEN_SOURCE_GITHUB_SETUP.md`** · MkDocs install/sign-in.  
0s. ~~**Branch-before-change**~~ — **done (2026-09-28):** no land on **`main`** without feature branch + PR (all `pbx3-oss` repos). Lock: **`REPOS_AND_RELEASES.md`** § Branch policy · **`OPEN_SOURCE_GITHUB_SETUP.md`**. SPA `main` = Pages prod.  
0t. **OSS bug reporting — email fallback** — create a dedicated bug-report mailbox (operator). Default path remains **GitHub Issues** on **`pbx3-oss/*`** (account required); email = side door for people without GitHub / private detail. Then wire into README / CONTRIBUTING / SECURITY as appropriate. See **#39**.  
0w. **PJSIP send-registration trunk auth (found 2026-12-09 on sail65)** — `pbx3-1/opt/pbx3/etc/asterisk/templates/pjsip_trunk_sndreg.tmpl` endpoint has `auth=$trunk`: Asterisk challenges the provider's inbound INVITE/OPTIONS (inbound DID calls rejected) and the endpoint has no `outbound_auth` for INVITE challenges. Change to `outbound_auth=$trunk` (registration section already correct; `rcvreg` keeps `auth=`; `egress`/`trusted` have no auth). GenAst renders from stock tmpl + overlay each Commit (legacy `{pkey}_trunk.conf` ignored), so the template fix covers existing SND trunks on next Commit — **no migration**, but check no `trunks.pjsip_overlay` re-adds `auth=`. Feature branch + PR; test separately on px1 solo with a real SND provider (inbound + outbound). sail65 fix landed and **proven** in **6.5.0-28** (2026-12-10, `aelintra/sail65` `19a9f4d`; soaked on Raspi65 + customer BEACON). Template still has `auth=$trunk` here as of 2026-12-10. **Also (same trunk family):** voip-unlimited rejects outbound INVITE with **`403 Spoofed From-URI Detected`** unless the endpoint has `from_user=<account>` + `from_domain=<provider host>` (From was `"Ext401" <sip:401@<lan-ip>>`). Confirm `trunks.pjsip_overlay` can carry `from_user`/`from_domain` for SND trunks, and consider optional trunk fields — not a template default (would override per-extension CLI on providers that present From).  
0x. **PJSIP transport ignores `staticipv4` (found 2026-12-10 on sail65 customer)** — `staticipv4` is a secondary IP beside DHCP and is what phones are pointed at (`NetHelperClass::get_localIPV4()`, `SysCommandController` local IP), but `pbx3-1/opt/pbx3/etc/asterisk/templates/pjsip_transport.tmpl` binds `0.0.0.0` and `GenClass::genPjsipTransport()` only fills `$externip` — so Asterisk sources INVITE/OPTIONS/NOTIFY from the DHCP address. Phones that filter on their registrar (Snom "Filter packets from registrar", Yealink "Accept SIP Trust Server Only" — Yealink default **on**) answer **`403 Use Proxy`** → inbound/ext calls fail. IAX already binds `staticipv4` (`GenClass` ~307). Port sail65 **6.5.0-28** `srkGenClass` approach: bind udp/tcp (+tls if present) to `staticipv4` when it is valid IPv4 **and** present on an interface (else `0.0.0.0`; leave wss — `http.conf`), regex in GenClass so on-box/overlaid templates are covered; when generated `bind=` lines change, Commit does `core restart when convenient` instead of reload (transport binds are not reloadable). Applies to solo/CPE where `staticipv4` is used (likely moot on cloud/fleet homes). Feature branch + PR; test on px1 solo with a Snom/Yealink (filter on): set → calls OK on static IP; clear → back to `0.0.0.0`. sail65 notes: `~/GiT/sail65/sail-6/workingdocs/2026-12-10-beacon-bind-fromuser-handoff.md`.  
0y. **sail65 → pbx3spa panel & variable gap triage** — walk through **`pbx3spa/workingdocs/SAIL65_PANEL_GAP_AUDIT.md`** (captured 2026-12-18) and mark each disconnect **Deliberate**, **Erroneous**, or **Deferred**. **Pass 1 (2026-12-18/19):** all 5 **Erroneous** fixes shipped (~~`globals.edomain` in `NetworkView` + move `sendedomain` from `SysglobalsEditView` → `NetworkView`~~; ~~`ipphone.abstimeout` default `1440` → `NULL` bug + API/SPA allow~~; ~~`ipphone.provisionwith` solo `IP`\|`FQDN`~~; ~~`ipphone.pkey` rename~~; ~~`cluster.int_ring_delay`~~). **Deliberate:** `route.auth`/`alternate`, `globals.operator`/`sysop`, `globals.abstimeout` (unused at runtime; removed from `SysglobalsEditView`, API allowlist kept for TLS test script), `hostname`, `cluster.devicerec` (unused at runtime; `cluster.callrecord_1` owns tenant default), `OTR`/`OTRR` removal, `play_busy`/`play_congested` binary-only (`SIGNAL` not in `pbx3cagi`). **Deferred:** `blind_busy`, `bounce_alert`, `dynamicfeatures`, `padminpass`/`puserpass`, `ldap*` (parked), `MONITORING_FIELDS` (see **0z**). Minor cleanup crumbs: unused `editOperator`/`editSysop` refs in `SysglobalsEditView` + `GenClass` export. **Pass 2 (2026-12-20):** §2–§6 triaged. **Erroneous implemented:** seed `cluster.syspass` from `globals.syspass` at create, then runtime CAGI + `*30*`/`*31*` use `cluster.syspass`; hide `globals.sipflood`; expose/update `cluster.active` and skip generation when Inactive; Extension Save writes/clears AstDB `srktwin`; strip stale `SIGNAL` help; ~~`cluster.countrycode` → `indications.conf`~~ (Commit maps default tenant dial code to Asterisk `country=`). **Deferred Pass 2 keep-list:** `dateseg.datemonth`/`month`, `users.endpoint`, `page`/`sarkmcast`, LDAP, Fail2ban **0aa**, voicemail `vdelete`/`vreset`, phone `notify`/`sync`, `xref`, bulk/adopt/Custom extensions, IAX2 trunks, Network IPv6 display, `sipcapClear`, LE Remove, Agents list extras, Conferences live status, `sarkshell`/`sarkfreset`/`sarkwallboard`, **`sark3pcerts` limited scope**. Logs keeps the SIP text/pcap list for test review.
0z. **Call recording / monitoring rationalisation (`MixMonitor`-only)** — review and streamline how call recording/monitoring is configured now that Asterisk only supports `MixMonitor` (legacy `Monitor` complexity is gone). Covers: `cluster` `MONITORING_FIELDS` (`monitor_out`, `monitor_stage`, `leasedhdtime`) Create-vs-Detail mismatch; `trunks.devicerec` and `inroutes.devicerec` (exposed in SPA but unread by `pbx3cagi`/`GenClass`); and mirror SIPp recording-pathway verification to **`aelintra/sipplabs`** confirming `cluster.callrecord_1` acts as tenant default and per-device `devicerec` (`default`/`None`/`Inbound`/`Outbound`/`Both`) overrides it as expected.  
0aa. **Instance Fail2ban panel in the SPA** — `pbx3spa` has no Fail2ban UI on fleet or singleton (no route, view, or System nav). sail65 `sarkfail2ban` was instance status / unban / whitelist / mail toggle. **Singletons need this:** they take SIP (and other) traffic directly; package `[asterisk]` jail ships `enabled=false` for fleet and the jail file says solo/direct should turn it on. **Fleet members may need it too** if they accept SIP or other traffic from sources other than the SBC; today’s fleet stance is instance `:5060` SBC-only and Asterisk Fail2ban off so bans would only hit SBC IPs. Scope when scheduled: instance API + SPA System panel (status, currently banned, unban, ignoreip/whitelist, jail enable). Do **not** replace SBC admin Fail2ban (edge SIP bans stay on the SBC). `fail2ban.log` already lists under **System → Logs**. Audit: **`pbx3spa/workingdocs/SAIL65_PANEL_GAP_AUDIT.md` §6**. Jail: **`pbx3-1/opt/pbx3/etc/fail2ban/jail.d/pbx3-jails.conf`**.  
0q. ~~**GenAst OCLO / BLF AstDB — tenant-scope keys**~~ — **done (2026-09-28):** OCLO AstDB + `Custom:` and VM BLF `Custom:vm-{shortuid}-{ext}` keyed by shortuid; dial/BLF extension stays Name; throw dual-writes `{shortuid}/STATE` for CoS. Offline: `genclass-oclo-blf-shortuid-test.php`. Lock: **`TIME_BASED_ROUTING_REQUIREMENTS.md` §2.3**. Tip GenClass + `vmnotify.sh`; re-toggle OCLO after Commit.  
0p. ~~**CoS profiles**~~ — **done (2026-09-27):** Slices A–F + Q6 merged to **`main`**; package **pbx3 0.0.6-8** on golden+bzy. Spec: **`COS_PROFILE_REQUIREMENTS.md`**. MkDocs: **`admin/timers-cos`**. SPA Route Profile delete confirm + Dial prefixes removed from instance sidebar (deep-link `/dialaliases` only; HoR Site Groups).  
0. ~~**Recordings panel — unified catalog + play spinner**~~ — **done (2026-08-26):** SPA passes From/To/Tenant/Search to `GET /recordings`; play/download spinner + “Fetching from archive…” for S3; one SQLite catalog (local + `s3_only`). Spec: **`RECORDINGS_STORAGE_DESIGN.md`**. Ops: MkDocs **`fleet/recordings-s3-offload`**.  
0m. **Singleton local install** — local home as **solo** (no fleet/SBC). **px1 solo** floor installed for soak (Rule 6) — host map in ops **`LAB_INVENTORY.md`**. MkDocs: **Sign in** / **Solo trial** / **Cannot log in**. Prior desk harness (Panasonic) was on retired Parallels singleton; re-soak on px1 when scheduled. **Provision security:** solo left as shipped — **no** forced home mTLS; operator sources vendor CAs (**`pbx3-docs` `admin/phone-provisioning-security`**). ~~**Solo S3**~~ — **parked:** local archive preferred; Fleet S7 unchanged. STT (**0l**) still open if Pharma/PV needs it.  
0v. ~~**Restricted fleet member**~~ — **DOA (2026-12-05):** hybrid direct+SBC REGISTER / restricted catalog member does **not** save unprovisioned heritage phones — AoR auth is **shortuid**, not old SARK **pkey**; handsets must change identity. Stub kept for archaeology: **`pbx3-directory/docs/RESTRICTED_FLEET_MEMBER_REQUIREMENTS.md`**. Domainless/`suid`-realm AoR remains **parked** (`SBC_PRODUCT_TRACKS.md` / **0k**).  
0u. **Singleton WebRTC — ICE host-map audio proof** — test **as shipped** on **px1 solo** (not retired Parallels): `icesupport` + `[ice_host_candidates]`, **no** `stunaddr` change. **Decision:** green two-way audio → **keep**; red/flaky → reconsider Asterisk `stunaddr`. Prerequisites: WebRTC ext; solo WSS **`:8089`** bind; Line quality Register→call→audio. Notes: **`WEBRTC_WSS_LAB.md`**. Host prep: **`~/GiT/pbx3-ops/TODO_OPS.md`**.

0n. ~~**ChanSpy / ChanWhisper — multi-tenant review**~~ — **done (2026-09-26):** Drop cross-cluster pkey fallback (**pbx3cagi 1.0.0-22**); golden tip + desk deny Aelintra→Duns `*67*`/`*68*`. Offline `spy-cross-tenant-denied`. Lab: **`CHANSPY_LAB.md`**.  
0k. **Phone provisioning — reinstate** — **A–C10** + rehome + **#23b** + brand mules + **ghost-call knobs** + ~~**#23c snomXml**~~ + ~~**#23e expand preview**~~. **Panasonic** + expand-preview cleartext on **`main`**. **Assist, not core.** ~~Solo/fleet mTLS policy~~ — **locked 2026-11-14:** solo as-is; fleet edge mTLS optional when CAs tipped; operator owns vendor CAs (**§8** + MkDocs security discussion). ~~**Domainless / SBC-realm handset AoR**~~ — **parked 2026-12-01:** keep **SIP domain = tenant FQDN** + outbound proxy = SBC; move/conversion via provisioning, not edge `suid→tenant` redesign (`pbx3-directory/docs/SBC_PRODUCT_TRACKS.md`). Brand tracks: **`FANVIL_…`** · **`GRANDSTREAM_…`** · **`POLY_…`**. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md`**.
0l. **Audio transcription (pluggable)** — provider interface for VM + recordings; choose backend; solo vs fleet S3 plumbing. Potential first-out driver: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`**.  
0f. ~~**S7 — install capability + tenant `rec_s3`**~~ — **locked + implemented (2026-08-26):** Install asks (default **Off**); tenant **`rec_s3`** default **NO**; home `.env` plumbing; upload gate on `rec_s3=YES`. Lock: **`RECORDINGS_STORAGE_DESIGN.md`** · MkDocs **`fleet/recordings-s3-offload`**. Fleet Instances read-only plumbing status still optional later.  
0a. ~~**Home firewall Shorewall → UFW**~~ — **done on `main` (2026-08-25):** Phases 1–4 + ETL + MkDocs + **`pbx3_0.0.6-2`** + offline tests. Phase 5 parked (RTP rate-limit / SBC EIP auto-refresh). Spec: **`UFW_SHOREWALL_MIGRATION.md`**.  
0b. ~~**#5i Instance Decom — block while active tenants**~~ — **done (2026-08-19):** Gatekeeper **422** + `blocking_tenants`; SPA disables **Decom** + lists blockers; PATCH `status=decommissioned` guarded too. MkDocs **`fleet/decommission-instance`** Step 1.
0c. ~~**#5g Fleet service token — mint once**~~ — **done (2026-08-19):** one token from control; **same copy/paste path lab + cloud** (`grep` / `PBX3_FLEET_SERVICE_TOKEN` env); SBC admin no Enter-to-skip (`--skip-fleet-token` for standalone). MkDocs lab install pages + **`install-lab-worksheet.md`**.  
0d. ~~**#5j Fleet Commit reload**~~ — **closed 2026-08-19:** post-Commit reload **OK** (calls + regs on lab **`.31`**); **Egress** REGISTER log = **unknown username / pre–first-Commit** (**#5j-a**), not reload defect. Lock: **`FLEET_COMMIT_RELOAD_REQUIREMENTS.md`** · adopt doc ordering.  
0e. **Customer migrate ETL v2 — more fixture tests** — offline migrate + optional lab load; CDR→sipplabs when ready (private **`aelintra/sark-to-pbx3`**). **MkDocs (2026-11-12):** run sequences + full `bin/` command reference (`--serving-cc`, etc.) on ETL **`main`** (**#3**). **Schema pin + auto-handle (2026-11-12):** `sql/target` verbatim pin + prefer live DDL + CI **`schema-pin`** (ETL **#4** / **#5**). REQUIREMENTS **#11** named-pickup **mapping** still open (schema presence ≠ map). **Also:** **#14** / **#15**. **Built-tenant fleet ingest V1** shipped: lock **`FLEET_BUILT_TENANT_INGEST_REQUIREMENTS.md`** · `tenant:ingest-built` · MkDocs **`fleet/ingest-compatible-db`** (CLI + enroll + DID hop-1; **§0** rename `pkey=default` before ingest). SPA ingest panel = later (I5). Tip/host: **`~/GiT/pbx3-ops/TODO_OPS.md`**.  

0e2. **Migrate → provision continuity lab** — assess Device-drop / empty `provision` / operator touch before expanding ETL (**#23c** dual-family shipped — classic `snom.*` stays for migrate). Spec: **`MIGRATE_PROVISION_CONTINUITY_LAB.md`** (product stub) · private **`sark-to-pbx3/docs/MIGRATE_PROVISION_CONTINUITY_LAB.md`**. **Lock (2026-12-05):** manually provisioned/managed desks **stay on sail65** until shortuid identity can be applied — PBX3 AoR ≠ old pkey; see **`RESTRICTED_FLEET_MEMBER_REQUIREMENTS.md`** (DOA hybrid) · **0v**.
0g. ~~**UA → model / phone images (23a)**~~ — **lab green `.31` (2026-08-27):** harvest + Handset UI. **Images / slice F shelved** — operator joining OEM partner portals first; no third-party supplier scrape into product path. Spec §9.0 kept for when ready.  
0h. **Trunk carrier-face normalization** — describe / transform / normalize inbound+outbound Peer face so homes stay carrier-agnostic (fleet wire `+E.164`). Stub: **`pbx3-directory/docs/TRUNK_CARRIER_FACE_NORMALIZATION_REQUIREMENTS.md`**. **Solo inbound on `main`:** `trunks.inbound_transform` + CAGI `InNormalize` + GenAst `in-<pkey>`. **Lab smoke:** inbound trunk on **px1 solo** (do **not** enable live DELTA/Brindley). Fleet Peer dialect / §5.4 remain.  

0i. ~~**SBC management access (Filament lockdown)**~~ — **done (2026-09-26):** UFW allowlist for **admin HTTPS 443 only**; SSH = ops/SG; SIP out of scope; dedicated panel + lockdown (default off); auth+2FA still apply. Spec: **`pbx3-directory/docs/SBC_MANAGEMENT_ACCESS_REQUIREMENTS.md`**. Tips: **pbx3sbc-admin `c772714`** · **pbx3sbc `8690a16`**.  
0j. **Docs / info tidy (after office build-out)** — parked **2026-08-30**. Operator continues building the office system and files issues as found; then one tidy pass: (1) **`tt_help_core` quality** — each exposed `?` should cover *what it is*, *what it is for*, *format* when non-obvious (start high-friction: Fleet DIDs, Inbound/Class, Trunks/transform, Tenants); SoT stays SPA help, not a hand-maintained field encyclopedia. (2) **MkDocs SPA map** — Tenant / Instance System / Fleet “where do I start / how panels fit” (+ screenshots); thin workflow pages, optional short formats cheat sheet; no duplicate per-field digest. Prior coverage work: **`FIELD_HELP_*_EXPOSED.md`** (wiring done).  
1. ~~**Workingdocs hygiene**~~ — **done** (session handoffs in **`aelintra/pbx3-ops`**; product stubs remain).  
2. ~~**Apache-2.0 `LICENSE` files**~~ — **done** (clean Apache-2.0 on product repos; see open-item note).  
3. ~~**Strip customer-migrate tooling from pbx3**~~ — **done** (private ETL owns migrate; package keeps shortuid normalize only).  
4. ~~**First out triage**~~ — **closed for now (2026-08-19):** **4a–4d** green; **`FIRST_OUT_CHECKLIST.md`** F7–F9 = safety / wipe / ext_len done; F5 anonymize done; F1–F4 = lab rollout + smoke (green with #5). Optional crumbs: F6 device prune, N1–N7 nice. Checklist stays the regression reference.
4a. ~~**Pre-release safety debt (go/no-go)**~~ — **code + tests + golden go-smoke done** (`PRE_RELEASE_SAFETY_DEBT.md` 1–16). ChanSpy desk + sipplab feature pack **U**; golden dial + SPA login + DID `441924910444` green (2026-08-09). Bzy smoke optional.  
4b. ~~**Tenant delete data integrity**~~ — **T1–T5 done** (`TENANT_DELETE_DATA_INTEGRITY.md`). Lab green **`TENANT_WIPE_AND_EXT_LEN_LAB.md`** §1 (2026-08-10). Remaining optional: T6 DID policy, T7 Class B, T8 FK.  
4c. ~~**Enforce tenant `ext_len`**~~ — **done** (`TENANT_SHORT_DIAL_REQUIREMENTS.md` §3.8 / Q15). Tip-deploy + lab green **`TENANT_WIPE_AND_EXT_LEN_LAB.md`** §2 (2026-08-10). **2026-08-28:** OutRoute min match floor **≥ 3** (previous PBX; not tied to `ext_len`); short-dial queue/IVR edge cases **§3.8.1**.  
4d. ~~**Fleet trunk Create vs Edit**~~ — **done** (`FLEET_TRUNK_PEERING_DECISION.md` §4.3.1): hide/403 Create on fleet; **2026-09-03** Egress/EgressFailover narrow edit (transform + dialplan knobs); peer identity / Delete / Active=NO locked.  
5. ~~**Lab / install automation**~~ — **closed for now (2026-08-19):** 5a–5c / 5e–5k done or superseded; **#5d** parked later out. MkDocs happy path locked. ~~Soak / more lab testing residual~~ — **done (2026-08-20)** local harness (desks + WebRTC Line test + Commit-with-call + reg soak + day-parts timer + short-dial hairpin). ~~Stale cloud **`install-pbx3-pbx3api.md`**~~ — **done (2026-08-20).** Follow-on: make **`pbx3-oss/pbx3` public** — **done (2026-09-28, #29)**. Lab WSS: **`pbx3sbc/scripts/enable-lab-wss.sh`**. Harness: **`LAB_INSTALL_AUTOMATION_HARNESS.md`**.  
5a. ~~**Toliman vanity shortuid (`kildare`)**~~ — **superseded** (2026-08-15): instance teardown / greenfield replace instead of in-place vanity. Operator: MkDocs **`fleet/decommission-instance`**.  
5b. ~~**Instance Name → SBC Peer label sync**~~ — **done (2026-08-19):** Fleet Name PATCH pushes sitename to node + **`sync-node-label`** on SBC (Peer + dispatcher description) when `sbc_dispatcher_setid` set.  
5c. ~~**Multi-locale / cross-border desk**~~ — **locked (2026-08-19):** **§3.A** — instance nationally homed; cross-border = phone multi-identity across instances. No further #5c engineering this pass. Lock: **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md`**.  
5d. **Outbound drouting group per home** — **parked past first candidate (2026-08-19):** design accepted; most customers do not need multi-country trunks for v1. Later out: **`ORIGIN_OUTBOUND_ROUTING_DESIGN.md`**. Spec: **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md` §9**. Lab workaround (park Twilio rule) stays lab-only until then.  
5e. ~~**SBC Fail2ban — fleet home auto-whitelist**~~ — **done (2026-08-19):** Provision edge upserts whitelist DB + unban + sync via `FleetNodeProvisioner`; **Decom** retires fleet-home rows via Gatekeeper → SBC `retire-node-whitelist`; stale IP dropped on re-provision. Spec: **`PEERING-PLAN.md`** §0.1 · **`FLEET_OPS_NOTIFICATION_REQUIREMENTS.md`** § Fail2ban.  
5e2. ~~**SBC Fail2ban — Blacklist + auto-promote**~~ — **done (2026-10-14):** Filament **Blacklist** + iptables `PBX3SBC-BLACKLIST` DROP; lifetime ban stats; threshold (default 10); Status Ban permanently + Manual Ban Livewire fix. Lock: **`pbx3sbc-admin/workingdocs/FAIL2BAN_PERMANENT_BLACKLIST_REQUIREMENTS.md`**. Merged admin **#3** · sbc **#13**.  
5f. ~~**Fleet Instances — Remove after Decom (required UX)**~~ — **done (2026-08-19):** Gatekeeper **`POST /api/v1/instances/{id}/remove`** (decommissioned only); Fleet SPA **Remove** on row menu; keeps S3 meta/backups. CLI **`unregister-instance.sh --remove`** unchanged. Docs: MkDocs **`fleet/decommission-instance`**, **`INSTANCE_ONBOARDING.md`**.  
5g. ~~**Fleet service token — mint once, never re-type**~~ — **done (2026-08-19):** Control mints once; lab + cloud use the **same** path — `grep` / export **`PBX3_FLEET_SERVICE_TOKEN`**, reuse on SBC admin + home (or onboard in cloud). Removed LAN-only bootstrap pull. SBC admin: required token, no Enter-to-skip (`--skip-fleet-token` standalone). MkDocs lab install pages.  
5h. ~~**Lab home installer — fleet `.env` + Egress seed harden**~~ — **done (2026-08-19):** `home_set_env_kv` newline-safe append; **`seed-fleet-egress-trunk.sh`** in **`pbx3/scripts/`** + deb **`/opt/pbx3/scripts/`**; **`link-asterisk-configs.sh`** + GenAst stubs; fleet token requires **`PBX3_SBC_EGRESS_HOST`**; post-install verify (Egress + symlinks); **`PBX3_CLEAN_INSTALL=1`**; MkDocs **`install-lab-home.md`**.  
5i. ~~**Fleet Instances — catalog referential integrity (block Decom while active tenants remain)**~~ — **done (2026-08-19):** **`CatalogIntegrityException`** + **`S3Registrar::assertCanDecommissionInstance`** on Decom + PATCH `status=decommissioned`; SPA **Decom** disabled with blocker tooltip; **`blocking_tenants`** on **422**. MkDocs **`fleet/decommission-instance`** Step 1.  
5j. ~~**Fleet home Commit reload / Egress REGISTER log**~~ — **closed (2026-08-19):** **#5j-b** post-Commit reload **OK** on lab (active call + new ext). **#5j-a** `AOR '' not found for endpoint 'Egress'` = unknown shortuid or pre–first-Commit REGISTER (expected). Wrong password → **`Failed to authenticate`** on correct endpoint. Docs: **`FLEET_COMMIT_RELOAD_REQUIREMENTS.md`** · **`install-lab-adopt.md`**. No **`pbx3api`** reload change.  
5k. ~~**SBC orphan domain rows after lab reinstall**~~ — **done (2026-08-19):** **`CatalogReconcile::pruneOrphans`** + **`POST /reconcile/prune-orphans`**; auto on **Provision edge**; Fleet **Catalog reconcile** UI. Decommissioned instance FQDNs now flagged as orphans. MkDocs **`installation/install-lab-adopt.md`**. Rule 13 catalog-driven prune (fleet-owned only).  
5l. ~~**pbx3api installer — Artisan / composer scripts**~~ — **done (2026-10-20):** installer `--no-scripts` + `ensure-console-command-loader.php` (`setLaravel`); discover/migrate as www-data. Merged api **#29**.  
5m. ~~**Fleet Register — probe node for KSUID**~~ — **done (2026-10-20):** Gatekeeper `probe-identity` + home `GET /fleet/identity` + SPA **Probe identity**. Merged api **#29** · pbx3 **#90** · spa **#36**.  
6. **pbx3api `.deb`** — **deferred** (packaging week); clone-at-tag / tip is enough. Cadence lock: **cagi** deb-first; **pbx3** floors + tip between; **`REPOS_AND_RELEASES.md`** § Packaging cadence · try-it packaging posture.  
6a. **Home / package versioning** — **should-do before a painful break** (not first-out). Know which home is on which **pbx3 / cagi / api** floor+tip; survive mixed floors; plan for a future breaking change without tribal memory. Open item below · **`REPOS_AND_RELEASES.md`**.  
6b. ~~**Next `pbx3` floor — bake `upload_progress=Off`**~~ — **done in `0.0.6-11`** (changelog + package `99-pbx3-uploads.ini`). Spec: **`PHP_SESSION_UPLOAD_PROGRESS_STOPGAP.md`**.  

7. ~~**New instance / package install — floor roll**~~ — **done (2026-08-27):** cloud homes **pbx3 `0.0.6-4`** / **pbx3cagi `1.0.0-19`** + api tip (UFW cutover). Tips/hosts: **TODO_OPS**.  
8. **Toll fraud / velocity** — plan **Accepted**; **WP0 + WP3 + WP1** done (2026-08-11). Remainder deferred (V4 / SBC floor / Wangiri). Spec: **`FLEET_TOLL_FRAUD_VELOCITY_IMPLEMENTATION_PLAN.md`**.  
8c. ~~**Inbound DISA vs CALLBACK**~~ — **locked 2026-10-20:** drop **DISA**; hide **CALLBACK** (future feature); remote dial-tone later = CLID/passcode auth, not classic DISA. Spec: **`DISA_CALLBACK_REQUIREMENTS.md`**. SPA/API hide+reject when shipped.  

8b. ~~**CDR dest pie (Home)**~~ — **done** (pulse `dest_where_today`; SPA doughnut; golden tip). Home CC via `PBX3_CDR_HOME_CC`.  
8a. ~~**Paid Twilio inbound/outbound**~~ — **lab green** (Toliman↔Twilio both ways; SBC Route-strip + public From/PAI; Egress CLIP). **Next dialect eng:** ops-authored profiles without tip (**`NUMBER_DIALECT_REQUIREMENTS.md` §5.4**) — close v1 gap (hard-coded preset ids in OpenSIPS / Filament enum).  
9. **Multi-AZ lab** — instances in **different AZs** (WebRTC / RTP proof).  
10. **pbx3cagi Phase 4** — optional domain file splits / named cmd enums (cosmetic structure; no feature change). Phases **0–3.2** done on `main`. Parked; unblocked when wanted. Spec: **`pbx3cagi/workingdocs/REFACTOR_PLAN.md`**.  

11. ~~**Velocity standalone SKU**~~ — **won't-do** (2026-08-11): separate repo/installer not viable enough for the effort; stay in-tree (#8). Lock: **`FLEET_TOLL_FRAUD_VELOCITY_REQUIREMENTS.md`** § Future.  
12. **Instance shadowing** / S10.7 / S8.9 (parked).  
13. **AMI wallboard** (parked).  
14. **Fleet node health ≠ Asterisk** (parked — also **N3** on first-out checklist).  
15. ~~**Control plane duplex / HA**~~ — **won't-do** (2026-08-11): management binary (up/down); Rule 11. Single host + rebuild/restore — not a duplex SKU. Lock: **`CONTROL_HOST.md`**.  
15a. **Gatekeeper auth.sqlite backups** — **should-do** before multi-user / first real MSP ops. Local SQLite (`GATEKEEPER_AUTH_DB`) holds fleet users, tokens, TOTP, notify prefs, health/edge state — **no backup today**. **Regular** copy to org bucket `control/` (not Litestream; matches single-host + rebuild posture). Open item below · **`CONTROL_HOST.md`**.  
16. **Fleet auth cookie/SSO (blocked)**.  
17. ~~**TOTP 2FA — Fleet Gatekeeper G5**~~ — **won't-do for now** (2026-08-12): opt-in is enough for single fleet-admin ops; revisit if multi-user fleet logins need “admins must enroll.” Spec: **`FLEET_GATEKEEPER_TOTP_REQUIREMENTS.md`**.  
18. **S7+** attested PCI — customer ask.  
19. **SBC Track A lab** — third-party PBX (± FreePBX/previous PBX) behind SBC — still open. **`SBC_PRODUCT_TRACKS.md`** Track A.  
19a. ~~**STIR Twilio shape A lab**~~ — **observed green** (2026-08-11): after Twilio ID checks, outbound rated attestation **A** (carrier signs as SP). Own-cert shapes B/C not started. Spec: **`SBC_PRODUCT_TRACKS.md`** Track B.  
19b. **SBC SIP TLS (hardphones)** — **mid-term, not today.** Posture locked **2026-08-25**: TLS :5061 phones ↔ SBC; UDP homes/carriers; reuse `sbc.pbx3.com` LE; mix OK. Spec: **`SBC_PRODUCT_TRACKS.md`** gap **#1** · **`FLEET_TRUNK_PEERING_DECISION.md`** §6.2.  
20. **Grafana / door-knock geo** (parked).  
21. **Pre-first-release — SPA bundle diet** (parked — **N1**).  
22. ~~**Lab / demo DB anonymize**~~ — **done** (2026-08-12): Sirius `ipphone.desc` given-names only; golden **duns** / **ivory** same (**F5**).  
23. **Provisioning — reinstate (instance-local)** — **A–C10** + rehome green (2026-10-02). Assist-not-core. Brand tracks: Fanvil / GS / Poly sub-projects (parked). Spec: **`PROVISIONING_SERVER_REQUIREMENTS.md`**. 
23b. **Fleet tenant moves — docs review + more soaks** — **docs review done (2026-10-02):** MkDocs **`fleet/tenant-move`**. **2026-10-06:** cutover/rollback auto-project DID hop-1 (`TenantMoveRunner` + `DidInventory::projectToSbc` setid override). **More soaks** remain operator. **2026-10-08:** custom MOH files pack with `tenant:export` (branch **`feat/tenant-move-moh-media`**).  
23d. **Tenant move — wipe-time CDR harvest (future)** — in-flight legs finish on source; CDR is canonical and home-local. Intent locked: before wipe, scoped dump + **`rsync`/scp** + `uniqueid` merge into dest `master.db` (fail closed; no whole-`master.db` rsync). **Not** a fleet CDR warehouse. Spec: **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md` §9.1** · MkDocs **`fleet/tenant-move`**.
23c. ~~**Snom dual family — `snomXml.*`**~~ — **closed 2026-10-14:** classic **`snom.*`** migrate; **`snomXml.Extension`** soft-fill (idle text; no bare grain); udp+ipv4 nested; Golden **401/`3cg94b`** GET+REGISTER + Expand preview. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.6**.
23e. ~~**Stream expand preview (SPA)**~~ — **closed 2026-10-14:** `POST …/provision-preview` + SPA **Expand** under stream; dry-run INCLUDE+substitute; secrets obfuscated (XML-aware); Eloquent phone_row fix. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.7.1**.
23a. ~~**UA → model**~~ — **lab green `.31` (2026-08-27)** (harvest + API + SPA Handset). **Slice F images shelved** (partner-portal assets later). Spec: **`EXTENSION_PHONE_IMAGE_FROM_UA_REQUIREMENTS.md`**.  
24. **SPA list action icons component** (parked).  
25. **Number wire Phase 2 / D2–D4** (parked) — companion **0h** trunk carrier-face stub.  
26. ~~**Seed outbound US dialplan / wire (O4)**~~ — **lab green** for Toliman call chain (Egress `011:+ 1:+1` + Twilio). Product US globals auto-seed pack still optional. Spec: **`EGRESS_PLUS_E164_WIRE.md`** · **`SEED_OUTBOUND_ON_TENANT_CREATE.md`**.  
27. **Instance API digest deepen** (optional).  
28. ~~**Device templates**~~ — **won't-do / removed (2026-08-25):** Device **table** purged. **`ipphone.device`** = type enum only (**WebRTC** \| **MAILBOX** \| **General SIP**) — locked with **23a** (2026-08-27); OUI vendor strings normalized away; brand → `devicevendor`. Existing DBs: `sqlite_device_drop.sql` + device-enum normalize on 23a build.  
29. ~~**OSS org + repo transfer**~~ — **done (2026-09-28):** org **`pbx3-oss`**; seven product/SBC repos **public**; day-1 harden + URL retarget. Ops plan: **`~/GiT/pbx3-ops/devdocs/oss-move/`**. Companions stay private on Aelintra. **OSS face:** CLI decks lead; AI optional co-pilot (not panacea) — **`AI_ASSISTED_OPERATOR_REQUIREMENTS.md` §0**.  
30. **Optional SBC media plane / rtpengine** (parked) — selective engage only; load model in **`pbx3-directory/docs/RTPENGINE_SELECTIVE_ENGAGE.md`**. Triggers: LAN-edge / Track A / Peer; see try-it Appendix A.  
31. **Incident notify (parked)** — tenant callout teams → ConfBridge + optional SMS; previous PBX `mcstcaller` heritage. Spec: **`INCIDENT_NOTIFY_REQUIREMENTS.md`**. Est. **~5–7 d** v1 (voice MVP **~4–5 d**). Not first-out.  
32. ~~**Instance SIP logging**~~ — **done** (A–G on **`main`**; **pbx3 `0.0.5-5`** on golden/bzy/Toliman; API tip; S3 **`sip-text`** ship confirmed). Spec: **`HOME_SIP_LOGGING_REQUIREMENTS.md`**.  
33. ~~**Fleet hop-1 DID — block assign + reconcile**~~ — **done** (Allocate `delivery` singleton|block; `GET /dids/reconcile` + Apply via project; SPA DIDs drift check). Lock: **`pbx3-directory/docs/FLEET_DID_HOP1_LOCK.md`**.  
34. ~~**Fleet domain→setid SBC lock**~~ — **done** (`fleet=domain` tag + DomainPolicy + Domain Routes no-offer; reconcile `missing_fleet_tag`). **2026-09-24:** Domain Routes show catalog **label** + instance Name; reconcile `domain_label_mismatch` / `dispatcher_label_mismatch` (projectable). Lock: **`pbx3-directory/docs/FLEET_DOMAIN_SETID_LOCK.md`**.  
35. ~~**SBC site timezone at install**~~ — **done (2026-08-26):** `pbx3sbc-admin/install.sh` prompt / `--site-timezone` / `PBX3_SBC_SITE_TIMEZONE` → `.env` (Home/CDR day buckets). Default = host `/etc/timezone`. Does not change OS clock. Optional later: Filament change-later.  
36. **Legacy PBX admin panels — open backlog** — **`pbx3spa/workingdocs/LEGACY_PBX_PANEL_BACKLOG.md`**. **P1 CoS (Class of Service): done pending lab sign-off (2026-08-23)**. **Reports:** inline Export PDF/CSV on Greetings, Day/Holiday timers, Route profiles, CoS only. **Tenant custom MOH:** lab green (2026-08-25) — upload/play/delete + `moh reload` (no Commit for file swaps); Custom MOH Active still Save. **Recordings:** panel shipped (R1/R1.5/S7); unified list filters + play spinner **done (2026-08-26)**. **Extension named call/pickup groups:** `named_call_group` + `named_pickup_group` — lock **`EXTENSION_NAMED_PICKUP_GROUPS.md`**; **pickup manual L3 OK** lab `.31`; sipplab pack pending. **BLF SUBSCRIBE:** tmpl `allow_subscribe=yes` + `subscribe_context=$clst`; **Snom BLF OK** lab `.31`; **Yealink** — phone config under investigation (Asterisk assumed OK). **Parking:** `parkinghints=yes` + **`parkedcallreparking=both`**; fleet timeout FQDN Dial + COS `901`–`903` + `*5` preferred — golden OK (2026-09-26). ETL: **`~/GiT/private offline migrate tool`**. **PJSIP config wizard:** won't-do. **P2+ parked:** wallboard, shell, LDAP, pcap, factory reset. **Not porting:** **third-party certs panel**.
37. **Audio transcription (pluggable)** — provider interface; choose backend. Potential first-out: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`** · **0l**.  
38. **Instance API security — industry review** — **should-do / not scheduled (2026-10-04):** baseline (Sanctum + abilities + cluster scope + opt-in TOTP + HTTPS + fail2ban badbots) is mid-tier OK; backlog vs best practice: login/2FA rate-limit, token TTL/rotation, MFA-required for admins, optional `:44300` IP allowlist (SPA tradeoff), BFF/cookie later. Spec: **`INSTANCE_API_SECURITY_REVIEW.md`**. Not first-out.
39. **OSS bug reporting — email fallback (#0t)** — operator creates dedicated address; publish as fallback beside GitHub Issues on **`pbx3-oss`**. Not a helpdesk substitute.
40. **Singleton WebRTC — ICE host-map audio proof (#0u)** — lab test **as shipped** on **`.148`**; green → keep; red → reconsider `stunaddr`. **`WEBRTC_WSS_LAB.md`**.

**SIPp lab work** (pack teardown, traffic profiles, soak) lives in **[aelintra/sipplabs](https://github.com/aelintra/sipplabs)** `workingdocs/TODO.md` — not here.

---

## Open items

- [x] **GenAst OCLO / BLF AstDB — tenant-scope keys (#0q — 2026-09-28):** OCLO `{shortuid}/OCSTAT` + `Custom:{shortuid}` + STATE dual-write; VM `Custom:vm-{shortuid}-{ext}` + vmnotify; Name remains dial/BLF target. Offline test + §2.3 lock.

- [x] **GenAst conference rooms — dialplan exten commented (2026-09-26):** Header heredoc ended with `;`+tab glued onto `exten =>`, so rooms never registered (`invalid extension`). Fixed + regenerates clean ConfBridge lines. Tip **`8016808`**.
- [x] **Custom MOH Active — Save then Commit (2026-09-26):** CAGI reads `sqlite.rdonly.db`; SPA hint corrected. Tenant Save refreshes Commit pending.
- [x] **Queues — Caller Max Wait + agent login + Commit dirty (2026-09-25):** `queue.caller_timeout` → GenAst `Queue()` 5th arg; SPA labels Agent Ring Timeout / Caller Max Wait; agent PIN edit; CAGI **1.0.0-21** AddQueueMember by queue shortuid + `Local/Q`; GenAst-affecting API CRUD marks `mycommit` + SPA Commit refresh after save.

- [x] **Recordings — unified list filters + play spinner (2026-08-26):** SQLite catalog (local + S3 metadata); From/To/Tenant/Search → `GET /recordings`; spinner during blob fetch; S3 play via gatekeeper. Spec: **`RECORDINGS_STORAGE_DESIGN.md`**.

- [x] **S7 — install capability + tenant `rec_s3` (2026-08-26):** Install default Off; `cluster.rec_s3` default NO; upload requires capability + `rec_s3=YES`; control/home install prompts. Lock: **`RECORDINGS_STORAGE_DESIGN.md`** · MkDocs **`fleet/recordings-s3-offload`**. Optional later: Fleet Instances plumbing status only.

- [x] **Tenant custom MOH — upload UX + live reload (2026-08-25):** Primary Upload MOH button; segmented Master force radii; PHP/nginx **50M** upload floor; **`moh reload`** after upload/delete (no Commit for file swaps). Custom MOH Active still Save (+ Commit only if class never generated).

- [x] **Device templates — won't-do / purged (2026-08-25):** Device table removed. **`ipphone.device`** type enum locked with **23a** (2026-08-27). Existing DBs: **`sqlite_device_drop.sql`**.
- [x] **Tenant CLID blacklist — Phase 1 (2026-08-25):** `clid_block` table, API `clidblocks`, SPA **Inbound → Blocked caller IDs**, CAGI `Ingress()` reject. Digits-only exact match; no Commit. **Phase 1 sufficient** — SPA admin policy is the product shape.
- [ ] **Tenant CLID blacklist — Phase 2 (parked, optional):** Desk feature code → email block **request** → tenant admin approves in SPA. **Not required** unless customers ask; spec sketch: **`CLID_BLACKLIST_REQUIREMENTS.md`** § Phase 2.

- [x] **Support line test panel — Phase 2 (2026-08-26):** Tools → Line quality test; hidden WebRTC (`system:line-test`); dial any ext; Hold/Resume + MOH sampling; post-call report. Retires per-WebRTC Line test button. Spec: **`pbx3spa/workingdocs/WSS_LINE_TEST_REQUIREMENTS.md`** §10.

- [ ] **SBC SIP TLS — hardphones (mid-term, locked 2026-08-25):** Not building today. Phone ↔ SBC **TLS :5061**; SBC ↔ home/carriers **UDP**; reuse edge LE for **`sbc.pbx3.com`** (outbound proxy); mix TLS desks + UDP Peers OK. Effort ~2–4 d lab / ~1 wk productize. Spec: **`SBC_PRODUCT_TRACKS.md`** gap **#1** · **`FLEET_TRUNK_PEERING_DECISION.md`** §6.2. Out of MVP: SDES SRTP, carrier mTLS, rtpengine.

- [x] **Fleet desk phone NAT / STUN (provisioning — 2026-10-01):** Yealink + Snom streams ship STUN; lab BYE green. Checklist: **`pbx3-directory/docs/FLEET_DESK_PHONE_NAT.md`**. Other vendors still open.

- [x] **B3 M1 coexistence one-pager (2026-10-02):** MkDocs **`admin/phone-provisioning-m1`** — reseller/vendor full config without our HTTP.

- [x] **Phone provisioning — reinstate (#23 / 0k):** B2/C7/C8 + rehome + **C5 mTLS lab green** (2026-10-02 Yealink SUCCESS). Later B3; build B4/C10. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md`**.

- [x] **Provision site fragments (B4 — 2026-10-02):** System vs Customer; tenant `provision_stream`; additive INCLUDE; loop/refcount/order/secret warns. Spec **§4.8** · API `/provision-streams` · SPA **Endpoints → Provision streams** · MkDocs **`admin/phone-provisioning-streams`**.

- [x] **Provision edge IP allowlist (C10 — 2026-10-02):** Filament **Provision access**; UFW allowlist on `:41363` only; default off; complements mTLS. Spec **`pbx3-directory/docs/SBC_PROVISION_ACCESS_REQUIREMENTS.md`**. MkDocs **`admin/phone-provisioning-access`**.

- [x] **Fleet tenant moves — docs review (#23b — 2026-10-02):** MkDocs **`fleet/tenant-move`**. **2026-10-06:** cutover/rollback auto-project DID hop-1. **More soaks** remain operator (optional).

- [x] **Fanvil provision sub-project (D3 — lab green 2026-10-03):** **`FANVIL_PROVISION_SUBPROJECT.md`**. `sysConf` streams; Sirius 412; ghost-call **`SIPPort`/`SignalPort` 5160** + `BanAnonymous`. **2026-10-13:** edge C5 parked (no public Root CA; certs→phone docs); lean **FDMCS** for remote discovery.

- [x] **Grandstream provision sub-project (D3 — lab green 2026-10-03):** **`GRANDSTREAM_PROVISION_SUBPROJECT.md`**. P-value XML; P237 Config + P52 Auto; **`P2347=1`** proxy-only INVITE.

- [x] **Poly provision sub-project (D2/D3 — lab green 2026-10-03):** **`POLY_PROVISION_SUBPROJECT.md`**. Streams + DHCP 66 / manual URL; **`requestValidation` source** INVITE filter; **no Lens** unless asked.

- [ ] **OUI soft-fill `provision` (code on `main` 2026-10-07):** API mapper + `manuf.txt`/`getmaclist` Poly filter merged (pbx3 **#69** · pbx3api **#10**). **Lab E2E open** — tip home, blank-provision MAC Save (Poly/Yealink/Snom), preserve non-empty, unknown no-op. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.4**. Edge RSA dual-cert also on **`main`** (pbx3sbc **#12**).

- [x] **Desk ghost-call / INVITE-source streams (2026-10-03):** YL `sip_trust_ctrl` · Snom `filter_registrar` · GS `P2347` · Poly `requestValidation` · Fanvil `SIPPort` 5160 — LAN reject lab green (Fanvil = port obscurity).

- [ ] **Migrate → provision continuity lab (#0e2 — 2026-10-04):** Offline inventory (+ optional lab load) for stock vs feature-rich SARK desks after v2 Device-drop. Spec **`MIGRATE_PROVISION_CONTINUITY_LAB.md`** · private **`sark-to-pbx3/docs/MIGRATE_PROVISION_CONTINUITY_LAB.md`**. Still useful; **not** a blocker for **#23c** dual-family (classic `snom.*` stays).

- [x] **Snom dual family `snomXml.*` (#23c — 2026-10-14):** **Closed.** Soft-fill → `#INCLUDE snomXml.Extension` (idle text in Extension; no bare `snomXml`); udp+ipv4 nested; Golden **401/`3cg94b`** XML GET + REGISTER. Expand preview vars fixed (Eloquent `getAttributes`). Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.6**. Merged pbx3 **#80–#84** · api **#25/#27**.

- [x] **Stream expand preview (#23e — 2026-10-14):** SPA **Expand** under stream + API `provision-preview`; obfuscated dry-run; modal **75rem**. Spec **`PROVISIONING_SERVER_REQUIREMENTS.md` §4.7.1**. SPA **#27–#33**.

- [x] **Provision edge mTLS / 3pcerts (D1→C5 — 2026-10-02):** Tip Snom+Yealink PEM; `PROVISION_MTLS=optional` live. Yealink **SUCCESS**+200; bare curl NONE/200 vs require **400**. Spec §8 · plan **C5**.

- [ ] **Singleton local install (#0m — 2026-09-08):** Lab solo reachable. MkDocs LAN/snakeoil on **`main`** (docs **#15**). **2026-11-14:** Panasonic desk REGISTER + LCD Name green; ETL schema ALTERs; provision PRs merged. **Provision mTLS:** locked leave-as-is + MkDocs **`phone-provisioning-security`**. **Solo S3 parked 2026-11-14** — local spool/archive + age/mount; home-owned S3 only if/when a customer needs it. Rule 6 · try-it.

- [ ] **Singleton WebRTC — ICE host-map audio proof (#40 / 0u — 2026-11-19):** On **`.148`**, test product `rtp.conf` **as shipped** (`icesupport` + `[ice_host_candidates]`, no STUN/ICE config change). Prep: WebRTC extension + solo WSS `:8089` bind (currently `:8088` only). Line quality test → two-way audio. **Green = keep** (no sail65 STUN reinvent). **Red = then** reconsider Asterisk `stunaddr`. **`WEBRTC_WSS_LAB.md`** · ops **`TODO_OPS.md`**.

- [ ] **WebRTC ICE failure observability (parked 2026-11-20 — not now):** No proactive warn/log when host+srflx ICE fails (Line test `getStats` is on-demand only). Revisit if field no-audio cases need it; no TURN product path yet. Note: **`WEBRTC_WSS_LAB.md`** § Parked — ICE failure observability.

- [x] **ChanSpy / ChanWhisper — multi-tenant deny (#0n — 2026-09-26):** Resolve spy target pkey only in calling tenant (**1.0.0-22**); golden desk Aelintra→Duns `*67*`/`*68*` → `pbx-invalid`. Offline `spy-cross-tenant-denied`. **`CHANSPY_LAB.md`**.

- [ ] **Audio transcription — pluggable STT (#37 / 0l — 2026-09-08):** Simple interface + adapter(s); local spool (± S3). Solo vs fleet S3 plumbing isolated. Potential first-out: **Pharma / PV**. **`AUDIO_TRANSCRIPTION_REQUIREMENTS.md`** · **`VOICEMAIL_ARCHIVE_REQUIREMENTS.md`** · **`RECORDINGS_STORAGE_DESIGN.md`**.

- [ ] **Named pickup — sipplab L1 pack (2026-08-24):** Manual L3 **pickup OK** lab `.31` — see **`EXTENSION_NAMED_PICKUP_GROUPS.md`** § Lab status. Unattended **`./run-pickup-pack.sh`** still pending. **BLF:** Snom OK; Yealink config TBD (not blocking pickup).

- [x] **Parking lot BLF + post-timeout `*5` (2026-08-24):** `parkinghints=yes`; Snom `sip:901@{tenant}.pbx3.com` / dialog sub OK when Watchers≥1. Comeback Dial has no feature args — **`parkedcallreparking=both`** on the lot restores DTMF park (lab OK; transfers/hangup lot opts not used).
- [x] **Fleet park timeout + inband park/retrieve (2026-09-26):** `comebacktoorigin=no` + GenAst `park-timeout-*` FQDN Dial (bare `PJSIP/suid` was CHANUNAVAIL); COS exact `901`–`903`; `parkingtime=60`. Prefer DTMF `*5` (not attended xfer to `*900`). Golden desk green. MkDocs **feature-codes**.
- [x] **Queue/ring-group park after answer (2026-10-06):** GenAst `member=Local/…/n` + cagi queue Dial `,,ktT` — bare Local was optimized out so `*5`/park never armed. Lab **11001/`nhxxk0`** Sirius green. PRs pbx3 **#65** · pbx3cagi **#3**.
- [x] **Queue missed-call hygiene (2026-10-07):** CAGI PrepDial queue Dial `ktT` → `cktT` (HANGUPCAUSE answered-elsewhere). **Also required on fleet:** SBC OpenSIPS CANCEL `t_relay("pass-reason-hdr")` — plain relay rewrote Reason to `ORIGINATOR_CANCEL` (Snom showed that; phones logged missed). Lab green Aelintra **11001** / Magrathea. Merged **`main`:** cagi **#4** · pbx3 **#67** · sbc **#11**.
- [ ] **Queue member Dial options — per queue (locked 2026-10-20):** Curated SPA/API toggles + allowlist (not free text); default `cktT`; operators may drop e.g. **`c`**. CAGI loads per-queue string (ceiling charset). Needs `_PBX3_QUEUE_SUID`. Spec: **`QUEUE_MEMBER_DIAL_OPTIONS_REQUIREMENTS.md`**. Note: **`AST_CONFIG_GENERATOR_SUBPROJECT.md` §5.2.1**.

- [x] **Home Start/Stop PBX exclusive + pulse invalidate (2026-10-14):** SPA shows only Start or Stop from `pbx_runstate` (optimistic after command); api forgets `home_pulse:system` on start/stop so status is not stale for the 45s TTL. Merged spa **#25** · api **#23**.
- [x] **Asterisk security log split (2026-10-14):** `messages` = notice/warning/error/verbose (verbose for console `core set verbose N`); `security => security` → `/var/log/asterisk/security`. `ensure-asterisk-logger-channels.sh` (installer/setip/postinst); Fail2ban `[asterisk]` dual logpath security+messages (jail off on fleet; enable for solo); ops register-loop + Logs panel. Docs: **`FLEET_LOG_RETENTION_REQUIREMENTS.md`**. Merged pbx3 **#78** · api **#24** · spa **#26**.
- [x] **AMI console noise + Home pulse churn (2026-08-24):** `manager.conf` `displayconnects=no` (needs **Asterisk restart**, not only manager reload); Home pulse live TTL **45s**; SPA pauses pulse poll when tab hidden; tenant edit no longer sets topbar tenant chip (heading only).

- [x] **Pre-release safety debt 1–16 (2026-08-09):** Code + tests in product repos. ChanSpy desk + unattended shortcode pack green. Checklist: **`PRE_RELEASE_SAFETY_DEBT.md`**.

- [x] **Pre-release go smoke — golden (2026-08-09):** Dial + SPA login + fleet DID `441924910444` (Peer SIPp → SBC → `dhbm8x`/`1000`). Bzy optional.
- [x] **Tenant delete data integrity T1–T5 (2026-08-10):** Wipe-preflight; mesh prune; park cleanup; `pbx3:tenant-orphan-audit`; `pbx3:tenant-wipe-list-check`. Spec: **`TENANT_DELETE_DATA_INTEGRITY.md`**. Lab: **`TENANT_WIPE_AND_EXT_LEN_LAB.md`** §1. Open later: **T6** DID policy, **T7** Class B, **T8** FK.

- [x] **Enforce tenant `ext_len` (2026-08-10 #4c):** Default **3**, max **5**, allowed **3–5** (amended **2026-09-26**; was 2–5). No mixed-length extension pkeys. GenAst PrefixDial fixed remainder; UK seed `_0XXX. _00XX.`. Spec: **`TENANT_SHORT_DIAL_REQUIREMENTS.md`** §3.8 / Q15 / **§3.8.1**. Lab: **`TENANT_WIPE_AND_EXT_LEN_LAB.md`** §2. **Amended 2026-08-28:** OutRoute min match floor **≥ 3** (previous PBX), not `> ext_len`.

- [x] **Fleet trunk Create vs Edit (2026-08-10; Egress surface 2026-09-03):** No Create on fleet (SPA hide + API 403); Egress/EgressFailover narrow edit (transform + Caller ID / In prefix / Device recording / Call progress / cname / description); peer identity + Privileged/Match hidden; Delete + Active=NO blocked. Solo unchanged. Lock: **`FLEET_TRUNK_PEERING_DECISION.md`** §4.3.1.

- [x] **Workingdocs hygiene — product vs agent session (done 2026-08-09):** Curate in-repo; quarantine session handoffs. Private **`aelintra/pbx3-ops`**. **Light peel same day:** research/audits/tippy lab → **`pbx3-ops/devdocs/`**; active requirements stay in product. Cross-link: **`OPEN_SOURCE_GITHUB_SETUP.md`** · **`workingdocs/README.md`**.

- [x] **Apache-2.0 `LICENSE` on product repos (suggested #2, done 2026-08-09):** Clean Apache License 2.0 root `LICENSE` on **`pbx3`**, **`pbx3api`**, **`pbx3spa`**, **`pbx3cagi`**, **`pbx3sbc`**, **`pbx3sbc-admin`** (removed mistaken httpd subcomponents appendix). Packaging: `debian/copyright` / composer / `package.json` license fields. Copyright owner **Aelintra Telecom Limited**. See **`OPEN_SOURCE_GITHUB_SETUP.md`**.

- [x] **Customer migrate ETL → separate Aelintra repo (2026-08-08/09):** Private offline-migrate repo. **v2 offline** (`bin/migrate-offline.py`) is primary; v1 on-host for parity. Fixtures: `~/GiT/nonGitStuff/` site backups (ops). **Next:** more v2 fixture tests; then product **strip** (#3). Lab/tip detail: **`~/GiT/pbx3-ops/TODO_OPS.md`**.

- [x] **Strip customer-migrate tooling from pbx3 (suggested #3, done 2026-08-09):** Removed stock migrate entrypoints; kept idempotent **`sqlite_normalize_cluster_to_shortuid.sql`**. Private ETL owns migrate SQL/PHP. Heritage strings scrubbed 2026-08-09.

- [x] **Lab / install automation — D1 (2026-08-17):** Control + home wrapper + catalog pick + Sanctum + Fleet **lab green** on reverted snapshots (`install-home-host.sh` proven). Spec: **`FLEET_TRYIT_DEPLOYMENT_REQUIREMENTS.md`** § UX bar. MkDocs: **`installation/install-lab-*.md`**.
- [x] **D1 MkDocs re-walk (2026-08-18):** control re-run + clean home install + Vite catalog + Fleet register + Sanctum + probe **lab green**. **pbx3** still private — rsync fallback in Lab MkDocs. Empty SBC URL skip on control installer.
- [x] **Lab SBC + ARM CAGI (2026-08-18):** amd64 edge reinstall + Provision edge + Egress; ARM home compiles CAGI on-guest (`pbx3cagi.arm64`).
- [x] **Lab SIP / Provision edge (2026-08-17):** amd64 SBC + Gatekeeper provision → setid; home Egress seeded; egress qualify **Avail**; F2B jail + auto-whitelist on provision; **registerDomain** on provision-edge (Domain Routes).
- [x] **#5 umbrella closed for now (2026-08-19):** engineering for 5a–5c / 5e–5k done or superseded; **#5d** later out. Residual = soak / more testing, not more #5 features.
- [x] **#4 umbrella closed for now (2026-08-19):** 4a–4d green; F7–F9 engineering done; F1–F4 lab-smoke satisfied with install path (#5). Residual: optional F6 / N* crumbs; soak testing.

- [x] **Fleet service token — mint once, never re-type (#5g, 2026-08-19):** One token from control; same env/paste path lab + cloud; SBC admin Enter-to-skip removed.

- [x] **Lab home installer — fleet `.env` + Egress seed (#5h, 2026-08-19):** **`install-home-host.sh`**: newline-safe **`home_set_env_kv`**; **`seed-fleet-egress-trunk.sh`** in **`pbx3/scripts/`** + deb; **`link-asterisk-configs.sh`** + GenAst stubs; require **`PBX3_SBC_EGRESS_HOST`** when fleet token set; post-install verify; **`PBX3_CLEAN_INSTALL=1`**. MkDocs **`install-lab-home.md`**. Recovery runbook retained for manual fix on pre-fix VMs.
- [x] **pbx3api installer — Artisan `make()` null / composer scripts (#5l — 2026-10-20):** Clean lab home (Symfony **console 7.4.x**): root `composer install` → lazy `ContainerCommandLoader` never `setLaravel` → `make() on null`. **Fix:** installer `composer install --no-scripts` + `scripts/ensure-console-command-loader.php` (also `post-autoload-dump`); `package:discover`/migrate as **www-data**. Merged api **#29**.
- [x] **Fleet Register — probe node for KSUID (#5m — 2026-10-20):** Paste `api_base_url` → Gatekeeper `POST /api/v1/instances/probe-identity` → home `GET /fleet/identity` (fleet token) → SPA prefills id/fqdn/label. Merged api **#29** · pbx3 **#90** · spa **#36**.
- [x] **Concurrency SPA UI follow-on (2026-10-20):** Hide tenant/instance **VoIP max** / tenant **ChanMax**; tenant **Max in/out**; split `tt_help_core` instance vs `tenant_maxin`/`tenant_maxout`. Merged spa **#37** · pbx3 **#91**. CAGI enforcement **done** (cagi **#7** / **1.0.0-25**).
- [x] **PHP CVE-2026-109618 / 109619 (2026-10-21):** Official critical RCE (FPM in scope). Package roll Ubuntu **`php8.3 …24.04.13`** / ondrej **8.4.27** — tips **TODO_OPS**. **`upload_progress=Off` locked permanent** (unused). Spec: **`PHP_SESSION_UPLOAD_PROGRESS_STOPGAP.md`**.

- [x] **#4b/#4c lab procedures on golden (2026-08-10):** **`TENANT_WIPE_AND_EXT_LEN_LAB.md`** §1–§2 green (same-home prune; ext_len API + GenAst `_81XXX`).

- [ ] **pbx3api `.deb` (deferred 2026-08-11):** Optional long-haul apt polish — **not** scheduled. Clone-at-tag / tip is enough. Packaging cadence lock: **cagi** deb-first; **pbx3** release floors + tip between (no new main deb for every biggish patch); **api** stays tip. Spec: **`REPOS_AND_RELEASES.md`** § Packaging cadence · **`FLEET_TRYIT_DEPLOYMENT_REQUIREMENTS.md`** packaging posture · D6.
- [x] **Next `pbx3` floor — `session.upload_progress=Off` in deb (2026-10-29):** Shipped in **`0.0.6-11`** with SbcDomainRoute fixed-width digit patterns. Checklist: **`PHP_SESSION_UPLOAD_PROGRESS_STOPGAP.md`** § Next floor · **#6b**.

- [x] **Roll API tip — Sanctum TOTP to fleet nodes (2026-08-08):** Done on lab fleet. Tip/host detail: **`~/GiT/pbx3-ops/TODO_OPS.md`**.

- [x] **Tenant FQDN DNS + instance-only LE — SBC fleet (2026-08-06):** No tenant public **A** records; SPA → instance DNS; SIP domain → OpenSIPS setid. **Lock:** **`TLS_AND_CERTIFICATES.md` §0**. Option A multi-SAN remains solo/direct only.

- [ ] **Fleet SPA — edge host health scrape (parked 2026-07-30):** Multi-edge load/mem/disk (and later door-knock country rollups) via Gatekeeper ← edge summary cron → S3 HoR → Fleet overlay. **Not** browser→SBC polling; **not** on-SBC heatmaps. Checklist in **`pbx3sbc-admin/workingdocs/HOME_SYSTEM_AND_FLEET_SCRAPE.md`**.

- [ ] **Door-knock geo heat / map (parked 2026-07-30):** Do **not** geolocate on every Home poll on the SBC. Prefer Fleet scrape path above. Edge keeps single-row geo on Door-knock View only.

- [ ] **Grafana / Homer — fleet view only, unmodified (parked 2026-07-30):** Stance locked. **SBC Home = Filament** (in-box). **Grafana** (and Homer if ever) = optional **fleet / multi-instance** observability later — operator-installed **unmodified** OSS (AGPL); no fork, no bundling into product installer, no on-licensing end users. If a use case needs modifying Grafana/Homer, **don’t do that use case**. Not next.

- [ ] **Pre-first-release — SPA production bundle diet (parked 2026-08-03):** Do **before first product release**, not now. Prefer: (1) **dynamic `import()` of line-test + JsSIP** only when Line test opens; (2) **route-level code-split** for heavy views; (3) optional split of `marked`/`dompurify` off the critical path. Repo: **pbx3spa**.

- [x] **Lab / demo SQLite anonymize (2026-08-12):** Stripped surnames from `ipphone.desc` — **Sirius** (all person-named exts); **golden** tenants **duns** / **ivory** only. Non-person labels left (MeetingRoom, fax, WebRTC, SIPp). Host backups under `db_database_dumps/pre-anonymize-*`. No product runbook yet.

- [x] **Provisioning / 3pcerts — won't-do (2026-08-23; superseded 2026-09-08):** Edge-proxy shape + 3pcerts stayed won't-do. **Instance-local provisioner reopened** — see open **#23 / 0k**. Spec: **`PROVISIONING_SERVER_REQUIREMENTS.md`**.

- [x] **Device table — lean residual (superseded 2026-08-25):** Full purge / won't-do closed the lean keepers track. See **#28** / Device templates purged; **`sqlite_device_drop.sql`**.

- [ ] **Backup ZIP: include `/etc/asterisk` (optional later):** Today backups cover media + DB; full Asterisk tree would help disaster recovery.
- [ ] **Extension phone image SPA (slice F) — shelved 2026-08-27:** Wait on OEM/partner portal assets (Yealink/Grandstream/…); private phoneimages repo §9.0 when ready. Handset **text** is enough until then. Spec: **`EXTENSION_PHONE_IMAGE_FROM_UA_REQUIREMENTS.md`**.

- [ ] **Extension — last register Via (support hint, 2026-08-27):** AstDB `via_addr`/`via_port` (often LAN) — optional Handset read-only later. Fleet public NAT is SBC `location.received` (ops knowledge; **no** dedicated query just for SPA). Spec: **`EXTENSION_PHONE_IMAGE_FROM_UA_REQUIREMENTS.md`** §5.1.

- [ ] **SPA list action icons — shared component (parked 2026-08-03):** Extract small **`ListEditIcon` / `ListDeleteIcon`** (or combined row-actions) in **pbx3spa** and reuse everywhere. Not urgent polish.

- [ ] **Multi-AZ fleet lab (open 2026-08-03):** Need instances in **different AZs** for WebRTC / RTP proof. Notes: **`WEBRTC_WSS_LAB.md`** Next.

- [ ] **`ipphone.desc` vs `description` — clarify / rename (parked 2026-07-29):** Schema has both; SPA/GenAst roles misaligned. Proper fix later — do not drive-by.

- [ ] **SBC Track A lab — third-party PBX (± FreePBX) behind SBC (2026-07-28):** Prove REGISTER / calls via the SBC or scratch pbx3sbc. Capture recipe / gaps — **`SBC_PRODUCT_TRACKS.md`** Track A. Foreign-PBX→pbx3 data migrate is a separate ETL later.

- [ ] **pbx3cagi Phase 4 — domain file splits (parked; optional):** Split handlers by domain (`agi_cf` / `agi_agents` / `agi_ivr` / …), named `switchdig` enums, small config module. **No intended behaviour change** — structure only; gate `make test`. Phases **0–3.2** already on `main`. Spec: **`pbx3cagi/workingdocs/REFACTOR_PLAN.md`**.

- [x] **Control plane duplex / HA — won't-do (2026-08-11):** Management layer is binary (up/down). Gatekeeper stays a **single host**; calls continue per Rule 11 while Fleet mutate waits. Do **not** build duplex/active-active Gatekeeper. Ops: rebuild/restore + DNS/EIP discipline. Edge HA (SBC) remains a separate call-path track. Lock: **`CONTROL_HOST.md`** · **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** §2.5.1 · **`DESIGN_RULES.md`** Rule 11.

- [ ] **Gatekeeper auth.sqlite backups (#15a — 2026-09-25):** Ops continuity only (not call path). Daily or post-change **`sqlite3 .backup` / file copy** of `GATEKEEPER_AUTH_DB` → org S3 `control/{id}/…` + N-day retention + restore note in **`CONTROL_HOST.md`**. **Not Litestream** (parked elsewhere; overkill for low-churn control DB under single-host rebuild doctrine). Optional local rotate on-box. Not first-out.

- [ ] **Instance API security — industry review (#38 — 2026-10-04):** Capture only — not scheduled. Baseline OK for shared SPA→home; candidates **H1–H6** in **`INSTANCE_API_SECURITY_REVIEW.md`** (login throttle, token TTL, MFA policy, optional `:44300` allowlist, BFF, WAF). Lock before implementing anything that breaks **`app.pbx3.com`**.

- [ ] **Fleet instance health includes Asterisk (parked, pre-live 2026-07-27):** Gatekeeper node badge uses HTTP **`/up`** only. Extend probe for call-plane liveness before production. Do not block dial-alias.

- [ ] **AMI wallboard feed (side gig, parked 2026-07-27):** Feed-only live board when demand appears — separate small track.

- [ ] **Line test — Asterisk-leg RTCP twin (parked 2026-08-26):** Browser `getStats` is enough for now. Future: AMI/RTCP (or hangup QoS) section beside the SPA report; multi-channel correlation is the hard part. Spec: **`pbx3spa/workingdocs/WSS_LINE_TEST_REQUIREMENTS.md`** §11.

- [ ] **Drain affordance — tenant-scoped “up calls” + wipe-when-drained (nice-to-have, parked 2026-07-23):** Not built. Best-effort AMI overlay on move jobs.

- [ ] **Tenant move — wipe-time CDR harvest (#23d — locked intent 2026-10-07):** Future slice. Before source wipe: tenant-scoped source `master.db` → dest by **`uniqueid`** diff; fail closed. Canonical accounting — must ship eventually; not a warehouse. Spec: **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md` §9.1**.

- [x] **Tenant move — custom MOH media in export (2026-10-08):** `tenant:export` packs `{moh_root}/moh-{shortuid}/` (not system `moh/`); import restores + `moh reload`. Spec: **`TENANT_MOBILITY_FLEET_CONSOLE_DESIGN.md`** media table · MkDocs **`fleet/tenant-move`**. Branch **`feat/tenant-move-moh-media`** (pbx3api + docs).

- [x] **Toll fraud / velocity — IRSF product close + CDR pack (2026-08-11):** SPA inactive hint + list title when `z_updater=velocity`; reactivate clears stamp; **`VelocityCdrPack`** / `pbx3:cdr-velocity-pack` (6 cases). Spec: **`FLEET_TOLL_FRAUD_VELOCITY_REQUIREMENTS.md`** · **`VELOCITY_CDR_PACK.md`**.

- [x] **Toll fraud / velocity — WP0 ACT prove + WP3 fleet policy (2026-08-11):** Lab ACT green on golden **1199**; S3 `catalog/velocity-policy.json` + Gatekeeper `GET`/`PUT` + node pull/cache + SPA Fleet Velocity. Plan: **`FLEET_TOLL_FRAUD_VELOCITY_IMPLEMENTATION_PLAN.md`**.
- [x] **Toll fraud / velocity — WP1 off-hours (2026-08-11):** `VelocityOrchestrator` + `VelocityOffHoursScanner` / clock; Gatekeeper `velocity_off_hours` mail; enable via fleet `detectors.off_hours` or `PBX3_OPS_VELOCITY_OFF_HOURS`.

- [x] **High-risk dial block posture + CoS seed (2026-08-11):** Prevention = **PBX CoS** (`HR_UK070` / `HR_OFFSHORE`); velocity = detect/act; SBC = optional thin never-route later. Packs: `config/cos/highrisk-*-starter.dialplan`. Artisan **`pbx3:cos-highrisk-seed`**. Lock: **`HIGH_RISK_DIAL_BLOCK_POSTURE.md`**.

- [ ] **Inbound DISA vs CALLBACK (#8c — locked 2026-10-20):** Drop DISA; hide CALLBACK (future); secure dial-tone later ≠ classic DISA. Spec: **`DISA_CALLBACK_REQUIREMENTS.md`**. SPA/API on branches **`feat/hide-disa-callback`** / **`feat/reject-disa-callback`** (hide controls + clear on save; API reject). Related: #8 toll fraud.

- [x] **Toll fraud / velocity — standalone SKU — won't-do (2026-08-11):** Own repo + Go extract / installer cancelled — effort ≫ return. Fraud velocity stays **in-tree** (finish #8 remainder when designed). Spec § Future: **`FLEET_TOLL_FRAUD_VELOCITY_REQUIREMENTS.md`**.

- [x] **Number dialect — paid Twilio inbound/outbound (2026-08-11):** Toliman↔Twilio both ways lab green (SBC Route-strip + public From/PAI host; Egress CLIP update without `default` tenant). Spec: **`NUMBER_DIALECT_REQUIREMENTS.md`** · wire: **`EGRESS_PLUS_E164_WIRE.md`**. CLI stays as-stored (no CLIP mangle). Follow-on: **§5.4** ops-authored profiles (no tip for recombination).

- [x] **Solo inbound trunk transform (#0h slice — merged `main` 2026-11-12):** `trunks.inbound_transform` + overlay; CAGI `InNormalize`; GenAst `in-<pkey>`; API/SPA (solo; locked off fleet Egress). Merged pbx3 **#103** · api **#33** · cagi **#9** · spa **#41**. Lab smoke deferred until **new** lab trunk (not live DELTA/Brindley). Remaining 0h: fleet Peer dialect / §5.4.

- [x] **SBC management access / Filament lockdown (2026-09-26):** UFW **443** allowlist panel shipped (**pbx3sbc-admin `c772714`** · **pbx3sbc `8690a16`**); tip on cloud SBC. Spec: **`pbx3-directory/docs/SBC_MANAGEMENT_ACCESS_REQUIREMENTS.md`**.

- [ ] **Docs / info tidy — help quality + MkDocs SPA map (2026-08-30, #0j):** After office build-out. (1) Pass exposed `tt_help_core` for *what / what for / format*. (2) MkDocs Tenant·Instance·Fleet “where to start / how panels fit” + screenshots; no hand-maintained field encyclopedia. Issues filed during build-out feed this pass.

- [ ] **Outbound drouting group per home (#5d — parked past first out, 2026-08-19):** design accepted (**`ORIGIN_OUTBOUND_ROUTING_DESIGN.md`**). Not first-candidate. Spec: **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md` §9**.

- [ ] **Number wire Phase 2 / D2–D4 (parked 2026-08-06):** Phase 1 = node Mangle (**D1 = C** locked). Do not strip node Mangle until Phase-2 gate. Specs: **`NUMBER_WIRE_POLICY.md`**, **`NUMBER_WIRE_STANDARD_DRAFT.md`**. Companion: trunk carrier-face stub above.

- [x] **Seed outbound US dialplan / wire (O4) — lab (2026-08-11):** Toliman US call chain green (Egress transform `011:+ 1:+1`; Twilio in/out). UK `_0XXX. _00XX.` already shipped (#4c). Product US `globals.default_outbound_dialplan` auto-seed pack still optional. Specs: **`EGRESS_PLUS_E164_WIRE.md`**, **`SEED_OUTBOUND_ON_TENANT_CREATE.md`**.

- [ ] **Incident notify (parked 2026-08-11):** Tenant callout → ConfBridge + optional SMS. Spec: **`INCIDENT_NOTIFY_REQUIREMENTS.md`**. Est. ~5–7 d v1.

- [x] **Instance SIP logging (2026-08-11):** Session-armed SIP text (PJSIP-filtered) + JSONL; SPA arm/disarm; S3 **`sip-text` / `sip-pcap`**. Package **`0.0.5-5`** rolled golden/bzy/Toliman; API tip; S3 sip-text ship green. Spec: **`HOME_SIP_LOGGING_REQUIREMENTS.md`**.

- [x] **Fleet hop-1 DID authorship lock (2026-08-11):** Retarget only via Fleet Allocate/reassign → project. Spec: **`pbx3-directory/docs/FLEET_DID_HOP1_LOCK.md`**. SBC deny + Fleet badge/redirect; SPA catalog-intent + **Repair SBC domain**. **#33 done:** block allocate + DID reconcile drift / Apply.

- [x] **Fleet domain→setid SBC lock (2026-08-11 #34):** `fleet=domain` stamp on register/repoint; DomainPolicy + Domain Routes no-offer; reconcile `missing_fleet_tag`. Spec: **`pbx3-directory/docs/FLEET_DOMAIN_SETID_LOCK.md`**.

- [x] **SBC site timezone at install (2026-08-26):** `pbx3sbc-admin/install.sh` prompt / `--site-timezone` → `PBX3_SBC_SITE_TIMEZONE`. Default host `/etc/timezone`. No OS `timedatectl`. Optional later: Filament change-later.

- [ ] **Fleet auth — cookie sessions / SSO (deferred — settled stance 2026-07-14):** Try-it-out auth is enough. Design: **`FLEET_AUTH_COOKIE_SSO.md`**. **Channel constraints** (SSO must not collapse planes / SPA→SBC): **`pbx3-directory/docs/FLEET_HTTP_COMMS.md`** § Direction — SSO.

- [x] **TOTP 2FA — SBC Filament (2026-08-07):** Lab green SBC; **`main`**. Spec: **`pbx3sbc-admin/workingdocs/TOTP_2FA_SBC.md`**.

- [x] **TOTP 2FA — instance SPA / Sanctum (2026-08-07):** Opt-in MFA on **`main`**. Spec: **`TOTP_2FA_REQUIREMENTS.md`**.

- [x] **TOTP 2FA — Fleet Gatekeeper G1–G4 (2026-08-07):** Lab green. Spec: **`FLEET_GATEKEEPER_TOTP_REQUIREMENTS.md`**. **G5** won't-do for now (2026-08-12) — single fleet-admin ops; tighten later if multi-user.

- [ ] **Phase S10 — remaining:** **S10.7**/S10.2b orchestrated IAM onboard/rebuild — **parked**. Mode 4 + Mac scripts stay. Plan: **`IMPLEMENTATION_PLAN.md`** § Phase S10.

- [ ] **S10.7 — Orchestrated onboard / rebuild (parked 2026-07-15):** Interim: agent-assisted Mode 4. Design: **`SELF_SERVICE_REBUILD_DESIGN.md`**.

- [x] **SBC Fail2ban — fleet home auto-whitelist (#5e — 2026-08-19):** `FleetNodeProvisioner` upserts on Provision edge; retires fleet-home rows on Decom + stale IP on re-provision; Gatekeeper calls SBC `retire-node-whitelist`.

- [x] **SBC Fail2ban — Blacklist + auto-promote (2026-10-14):** Filament **Blacklist** (nav peer to Whitelist) + iptables `PBX3SBC-BLACKLIST` DROP sync; lifetime ban stats; threshold (default 10; 0=off); Status Ban permanently + Manual Ban Livewire fix. Lock: **`pbx3sbc-admin/workingdocs/FAIL2BAN_PERMANENT_BLACKLIST_REQUIREMENTS.md`**. Merged pbx3sbc-admin **#3** · pbx3sbc **#13**.

- [x] **Fleet Instances — Remove after Decom (#5f, 2026-08-19):** Gatekeeper `POST …/remove` + Fleet SPA **Remove** on decommissioned rows; S3 meta/backups kept.

- [x] **Fleet Instances — catalog referential integrity (#5i — 2026-08-19):** Gatekeeper blocks Decom / `status=decommissioned` while active tenants remain (`blocking_tenants` on **422**); SPA mirrors. RESTRICT not cascade; decommissioned tenant meta = audit OK. MkDocs **`fleet/decommission-instance`** Step 1.

- [x] **Fleet home Commit reload / Egress REGISTER (#5j — closed 2026-08-19):** Lab **`.31`**: Commit with active **101↔102** call **OK**; **#5j-b** not repro’d. **#5j-a** Egress log = REGISTER before phone endpoint in Asterisk (pre–first-Commit / bad username). Lock: **`FLEET_COMMIT_RELOAD_REQUIREMENTS.md`**. Adopt doc: Commit before aim phones at SBC.

- [ ] **SBC Fail2ban — carrier inbound Peer auto-whitelist (deferred until next carrier onboard):** Edge-authored (Rule 13). Ban→email already shipped. Spec: **`PEERING-PLAN.md`** §0.1 · **`FLEET_OPS_NOTIFICATION_REQUIREMENTS.md`** § Fail2ban.

- [ ] **Instance shadowing (parked — framing locked 2026-07-21):** Spec: **`pbx3-directory/docs/INSTANCE_SHADOWING_REQUIREMENTS.md`**.

- [ ] **Downstream peer registration edge (future — not next):** Spec: **`pbx3-directory/docs/DOWNSTREAM_PEER_REGISTRATION_REQUIREMENTS.md`**.

- [ ] **Fleet slug / org bucket naming (cosmetic — fix later):** Product should choose a **neutral fleet slug** at provision. Design note: **`OPS_S3_RUNBOOK.md`**.

- [ ] **Phase S8 — Fleet (optional polish):** **S8.1–S8.6 shipped**. Remaining optional: LE Sync post-cutover; **`move-tenant.sh`**. See **`TENANT_MIGRATION_RUNBOOK.md`**.

- [ ] **S7+ — Attested PCI / scale (deferred):** Do not start without customer ask.

- [x] **OSS org + repo registry:** **done (2026-09-28)** — **`pbx3-oss`**; product+SBC public; ops/ETL/sipplabs stay Aelintra. Record: **`~/GiT/pbx3-ops/devdocs/oss-move/OSS_ORG_TRANSFER_PLAN.md`**. Parent: **`OPEN_SOURCE_GITHUB_SETUP.md`** · **`REPOS_AND_RELEASES.md`**.
- [ ] **OSS bug reporting — email fallback (#39 / 0t — 2026-11-14):** Create dedicated bug-report mailbox. Issues on **`pbx3-oss/*`** stay primary; email = no-GitHub / private side door. Then README / CONTRIBUTING / SECURITY pointers.
- [x] **S6.2 SPA Pages:** **done (2026-09-28)** — **`app.pbx3.com`**; shared SPA; catalog CORS + runtime catalog switch; install guides baked.

- [x] **pbx3cagi refactor Phases 0–3.2 (2026-07):** Harness, dead code, call-context structs, command table, SQLite extract, init, session pointer, AGI wrapper — on **`main`**. Remaining optional structure = **#10 Phase 4**. Spec: **`pbx3cagi/workingdocs/REFACTOR_PLAN.md`** · contract **`AST_CONFIG_GENERATOR_SUBPROJECT.md`** §5.

- [ ] **Golden `pkey='default'` layout (investigate, low priority):** Does SPA tenant-create-only provisioning ever skip creating `default`?

- [ ] **pbx3api astamis `PJSIPShowEndpoint/{id}`:** Singular action not whitelisted — fix when implementing live endpoint query.

- [ ] **Fleet endpoint shortuid lookup — backup-derived index (parked 2026-08-20):** Do **not** catalog every extension/IVR suid on create (Rule 1). Optional later: amalgamate thin rows from latest instance `backup.zip` → e.g. `catalog/endpoint-index.json` for ops “where is this suid?”. Note: **`~/GiT/pbx3-ops/devdocs/pbx3/pbx3-directory/docs/BACKUP_DERIVED_ENDPOINT_INDEX_NOTE.md`**.

- [ ] **Home / package versioning (parked 2026-08-21 — should-do):** Not urgent today; **emotional later** if a breaking package/schema change lands and we cannot answer “who is on what?” We already have floors + tips (`TODO_OPS`, catalog `package_version`) but no operator-facing inventory / mixed-floor policy / upgrade path. Scope when scheduled: per-home reported versions (pbx3, cagi, api tip/deb), Fleet or ops visibility, rules for mixed floors, and how a breaking roll is announced/gated. Cadence backdrop: **`REPOS_AND_RELEASES.md`**. Competitive reminder only: **`~/GiT/nonGitStuff/obsidian/Ring2all.md`**.

- [ ] **LDAP — parked (2026-08-26):** SPA tenant LDAP section removed (create/edit). Schema/API/`tenantAdvanced.js` LDAP defs kept. Reinstate notes: **`pbx3spa/workingdocs/LDAP_TENANT_PANEL_PARKED.md`**. Includes known debt: **`LDAPHelperClass`** reads `globals` but LDAP columns are on **`cluster`**.

- [x] **pjsipuser / Device.sipiaxfriend — deprecated (2026-08-23):** Not used by GenAst (tmpl + `pjsip_overlay`). API no longer copies or accepts updates; columns/seed kept until a later schema drop.

- [x] **Extensions edit panel — Behaviour (was Runtime) (2026-08-26):** Closed. CFIM / CFBS / ring delay are editable under **Behaviour**; Save → `PUT …/runtime`. Live IP/RTT stay on Extensions list (not edit). Polish note: **`pbx3spa/workingdocs/PANEL_POLISH_2026-07-18.md`**.

- [x] **Inbound route panels — SWOCLIP create parity (2026-08-26):** Create exposes **SWOCLIP** default **YES** (DB true); edit already had it.

- [x] **pbx3cagi — `maxin` / `maxout` call counters (2026-10-21):** Merged cagi **#7** → **`main`** / package **1.0.0-25**; tipped lab **`.31`**. Soak: tenant `maxout=1` + held `GROUP(pbx3tout)` → second OutRoute **Busy** + `PBX3_CONCUR_LIMIT`. Lock: **`CALL_CONCURRENCY_LIMITS_REQUIREMENTS.md`**. SPA UI/help **done** (spa **#37** · pbx3 **#91**).

- [x] **SPA session timeout (Instance Globals `sessiontimout`) (2026-08-26):** Idle auto-logout honours **`GET sysglobals.sessiontimout`** (seconds; default **600** = 10 min). Build env `VITE_AUTO_LOGOUT_MINUTES` remains fallback before globals load / fleet-only. See **`pbx3spa/workingdocs/AUTH_PATTERNS.md`** §6.

- [x] **tt_help_core cleanup — unreferenced rows (final pass, 2026-08-26):** Pruned **233** legacy PBX rows from `sqlite_message.sql` (**190** SPA-wired remain). Audit script `--prune` + `FormTimezoneSelect` / `helpPkeys.js` coverage. Report: **`pbx3spa/workingdocs/HELP_UNREFERENCED_IN_SPA.md`**.

- [x] **SPA field help — exposed batch (2026-08-26):** Missing-pkey + empty-htext worklists **0 actionable** (`FIELD_HELP_MISSING_PKEYS_EXPOSED.md`, `FIELD_HELP_EMPTY_HTEXT_EXPOSED.md`). Hide-help on self-explanatory fields; help rows + wiring (`formHelpPkey.js`); day/holiday timer create panels match edit. Optional follow-up: **23** dynamic `help-pkey` wiring noise (IVR, tenant advanced, firewall, route profile lines).

- [ ] **SPA — no Keychain on device/SIP secrets (code done 2026-08-28; operator verify):** Safari was offering iCloud Keychain save for SIP/device passwords (extension edit). Fix: never `type=password` for non-login secrets — extension SIP uses text + bullets; other panels use FormField **`obscure`** (text + disc CSS + `autocomplete=off`). Real login/account/user/fleet password fields **unchanged** (Keychain OK there). Tip: **pbx3spa `de04219`**. **Tick as you smoke (Save / leave panel — no “save password?”):**
  - [x] Extensions → Edit — SIP Password (`053c0f9`; operator OK)
  - [ ] Line quality test — SIP password
  - [ ] Trunks → Create — Password
  - [ ] Trunks → Edit — Password
  - [ ] Network → SMTP — Auth password (+ Auth user)
  - [ ] Tenants → Create — Advanced — Spy pass / Sys pass
  - [ ] Tenants → Edit — Advanced — Spy pass / Sys pass

- [ ] **SPA hygiene (deferred — after S8 / R1 / core panels):** Route lazy-loading + shared list/detail patterns later.

- [ ] **Customer migrate routines (revisit, low priority — end of list):** Normalize/repair remains in pbx3; ETL is private under Aelintra. other-PBX migrate separate later.

---

## Closed this reconcile (2026-08-06)

Moved to **`archive/TODO_DONE_LOG.md`** (header block). Highlights:

- Site Groups C0–C6 + short dial A–F + naming lock + Fleet Delete + number wire D1 + day-parts + seed outbound  
- Packages **pbx3 0.0.5-1** / **pbx3cagi 1.0.0-14** artefacts on `main` (fleet install deferred)  
- Instance user privileges **P1–P4** + **B′** login homing  
- Log retention Phases 1–6 + SBC data aging WS0–WS4 (Phase 7 purge-only)  
- WebRTC residual + SPA WSS line test; OpenSIPS `alias_db_lookup` leave-as-is; dispatcher reverse-lookup live  

---

## Closed items

Checked-off ledger lives in **`archive/TODO_DONE_LOG.md`**. Do not re-grow a closed list here — archive on rare rationalization passes only.
