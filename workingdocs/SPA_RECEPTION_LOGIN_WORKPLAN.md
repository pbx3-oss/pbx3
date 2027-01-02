# SPA reception login — workplan

**Status:** **Locked 2027-01-01.** Not started.  
**Law:** **`SPA_RECEPTION_LOGIN_REQUIREMENTS.md`** (2026-12-30). This file is the build order. Do not re-litigate the lock here.  
**Prerequisite:** Slice **0** lands before the reception rewrite.  
**Estimate:** about **8–12** working days for one implementer who knows this login path (code, tests, PRs, Gatekeeper tip, SPA Pages, docs, lab soak). Operator wait for a tenant-move window is extra.

**Repos:** **`pbx3spa`** · **`pbx3`** (Gatekeeper in `pbx3-directory/`, S3 runbook) · **`pbx3-docs`**. **`pbx3api`** unchanged (node Sanctum stays). SPA **`main`** deploys **`https://app.pbx3.com`**.

**Out of this plan:** cookie / SSO (TODO **#16**); bookmark `?fleet=&target=`; last-home browser cache; new tenant DNS names; Phase D per-user instance ACL.

---

## Order

Slice **0** → **1** → **2** → **3** → **4** → **5**.

Golden / lab may keep public `catalog/*` through Slice **4**. Production buckets go private in Slice **5**. Hiding the SPA list while S3 JSON stays public is not done.

Each step is done only when its **Test** is green.

---

## Slice 0 — SPA hygiene (`pbx3spa`)

**0.1** Help and schema module caches clear on logout.  
**Test:** log in, open a panel that loads help and schema, log out, log in as another user. No leftover help or schema from the first session.

**0.2** Schema fetch fails closed.  
**Test:** block `GET /schemas`. Panels refuse to edit. They do not show a stale or empty schema as if it loaded.

**0.3** CI runs lint, format check, and `vitest` (Pages workflow today builds only).  
**Test:** a PR that fails any of those three does not go green.

---

## Slice 1 — Gatekeeper point lookup (`pbx3`)

Ship Slice **1** before the SPA stops reading the public catalog.

**1.1** Unauthenticated lookup: one tenant shortuid or FQDN in; **only** that tenant’s `instance_id` + `api_base_url` out.  
**Test:** known tenant → one home. Unknown tenant → uniform miss. Body has no other tenants, no other instances, no full `tenant-home.json`.

**1.2** Rate-limit that lookup.  
**Test:** a burst from one client is throttled.

**1.3** `GET /api/v1/catalog` stays fleet-auth only.  
**Test:** unauthenticated catalog GET is **401**. A fleet session still lists instances after login.

**1.4** Gatekeeper reads a private bucket with its existing IAM.  
**Test:** with anonymous `catalog/*` denied, Gatekeeper still rebuilds tenant-home and serves the point lookup.

Lab Golden may keep public JSON during Slice **1**. Current chooser may stay until Slice **2**.

---

## Slice 2 — Reception screen (`pbx3spa`)

Depends on Slice **0** and **1.1**. Vite is fine while building. Merging SPA `main` is a Pages release.

**2.1** Blank login: **Target**, **Email**, **Password**, **Sign in**. No chooser. No instance list. No tenant list. Load does **not** `GET` `instance-index.json` or `tenant-home.json`.  
**Test:** open `/login`; those two objects are not requested.

**2.2** Classify Target from shape. Show **Fleet** only for a tenant URL or bare tenant shortuid.  
**Test (unit):** tenant FQDN → Fleet visible. `https://{instance}:44300/api` → Fleet hidden. Fleet / control URL → Fleet hidden (Target is the fleet).

**2.3** Tenant Sign in: Fleet → that Gatekeeper → point lookup → `POST {api_base_url}/auth/login` → whoami includes that tenant → lock session to that tenant. Do not show the resolved instance before credentials.  
**Test:** Golden tenant + Fleet control URL + tenant admin lands in that tenant only. Wrong password and unknown tenant look the same.

**2.4** Instance / solo: `:44300` or `/api` posts Sanctum to that node. No directory.  
**Test:** solo instance URL + admin signs in. Fleet field stays hidden. No Gatekeeper call.

**2.5** Fleet Target posts Gatekeeper login. Inventory only after fleet identity. Rule **10**.  
**Test:** control URL + fleet user opens Fleet console. Instance Sanctum token is not used.

**2.6** Failures.  
**Test:** Gatekeeper down → tenant login fails and the screen offers instance URL break-glass. Same outage: instance `:44300` login still works. Wrong Fleet → uniform miss.

**2.7** After fleet login, Fleet console uses authenticated Gatekeeper catalog, not public S3.  
**Test:** Fleet → Instances loads with a fleet session. The browser does not fetch public `catalog/*`.

---

## Slice 3 — Docs (`pbx3-docs`)

**3.1** Rewrite **Sign in**, **Solo trial**, and **Cannot log in** for the one screen.  
**Test:** a reader can sign in as tenant, instance, fleet, and solo from those pages alone.

---

## Slice 4 — Lab soak

No code unless a step fails. Golden public catalog may still be world-readable.

**4.1** Tenant move: same Fleet + tenant URL still logs in. Home may change.  
**4.2** Gatekeeper stopped: tenant login fails; instance URL still works; a live call still completes.  
**4.3** Instance and solo login still work with Fleet field hidden.

---

## Slice 5 — Private production catalog (`pbx3` + ops)

**5.1** On **production / customer** buckets: remove anonymous `s3:GetObject` on `catalog/*`; turn Block Public Access back on. Gatekeeper IAM stays reader/writer. Node backup IAM and the recordings bucket stay as they are. Update **`pbx3-directory/docs/OPS_S3_RUNBOOK.md`**.  
**Test:** anonymous `curl` of `catalog/instance-index.json` and `catalog/tenant-home.json` is denied. Reception tenant login still works. Fleet console still works after fleet login.

**5.2** Golden / lab public prefix comes off only after Slice **4** is green and the operator chooses to.

---

## Done

Reception lock is implemented when Slices **0–5.1** are green: one screen, Gatekeeper point lookup, no pre-login roster, production `catalog/*` private, docs match the screen.
