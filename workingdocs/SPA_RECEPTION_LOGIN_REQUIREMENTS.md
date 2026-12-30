# SPA reception login — requirements

**Status:** **Locked 2026-12-30.** Not scheduled.  
**Supersedes:** public catalog picker before login; three-door chooser as the fleet front door; **`pbx3spa/workingdocs/INSTANCE_USER_PRIVILEGES_REQUIREMENTS.md`** § *Settled direction (2026-07-23)* (“customer login must not depend on Gatekeeper”).  
**Does not change:** Rule **1** / **11** (calls without directory); Rule **3** break-glass node URL; Rule **4** Sanctum on the node; Rule **6** solo; Rule **10** fleet ≠ instance tokens; SPA on **`https://app.pbx3.com`**.

**Related:** **`DESIGN_RULES.md`** § SIP FQDN obscurity vs public catalog · **`INSTANCE_USER_PRIVILEGES_REQUIREMENTS.md`** (B′ tenant homing) · **`FLEET_AUTH_COOKIE_SSO.md`** (chooser shipped 2026-07-15) · **`FLEET_NAMING_LOCK.md`**.

---

## 1. Why

A universal SPA may stay public. A fleet **inventory** may not.

Anonymous `catalog/instance-index.json` and `catalog/tenant-home.json` publish instance names, API URLs, health, and the tenant→home map. DNS already exposing some FQDNs is not a reason to put that roster on the login page.

v0 Manage instance showed the catalog **before** any credentials. That is lab-only.

---

## 2. Decision

| Topic | Lock |
|-------|------|
| **Front door** | **One** reception screen. No chooser. No pre-login instance list. No pre-login tenant list. |
| **Catalog** | Production fleets: **private**. No anonymous `GET` of `catalog/*`. |
| **Tenant → home** | **Point lookup** on **that fleet’s Gatekeeper** (design **D**). Returns one home, not the rollup file. |
| **Fleet field** | Tenant admin **types the fleet** (control URL or agreed fleet handle). She does **not** type the instance. |
| **Gatekeeper outage** | Tenant login may fail. Instance admin with the node `:44300` URL can still sign in. Calls continue. Accepted 2026-12-30. |
| **Solo** | Unchanged Rule **6**: instance URL + email + password. No fleet, no Gatekeeper, no catalog. |

Design **C** (separate directory read plane so customer login stays off Gatekeeper) is **not** the product path unless a later SLA requires tenant login to survive a control-host outage.

---

## 3. One reception screen

Always:

- **Target**
- **Email**
- **Password**
- **Sign in**

Show **Fleet** only when Target is a **tenant** URL (or bare tenant shortuid).

The SPA classifies Target from its shape. The user does not pick “I am a tenant / instance / fleet admin.”

| Who | Target | Fleet | Auth plane | After login |
|-----|--------|-------|------------|-------------|
| Tenant admin | Tenant URL `https://{tenant-shortuid}.{apex}` | Required | Node Sanctum, scoped to that tenant | That tenant only |
| Instance admin | Instance API URL, typically `https://{instance-shortuid}.{apex}:44300/api` | Hidden | Node Sanctum | That node |
| Fleet admin | Fleet / control URL | Hidden (Target **is** the fleet) | Gatekeeper | Fleet inventory |
| Singleton admin | Instance `:44300` URL | Hidden | Node Sanctum | That node |

TOTP remains a second step only when that account requires it.

Bare tenant shortuid may be accepted as the same tenant Target (`FQDN` = `{shortuid}.{apex}`).

Optional later: bookmark `https://app.pbx3.com/?fleet=…&target=…` to pre-fill. Not required for first ship.

---

## 4. Tenant login (fleet)

Tenant FQDN is a valid URL. On an SBC fleet it is **not** the admin API (often no public A record; SIP goes to the SBC).

On Sign in:

1. Resolve **Fleet** → that fleet’s Gatekeeper origin.  
2. **Point lookup**: this tenant only → current `instance_id` + `api_base_url`.  
3. `POST {api_base_url}/auth/login`.  
4. whoami must include that tenant in `allowed_clusters`; lock session to that tenant.

Two **operations** (resolve, then Sanctum). One **screen**. Do not show the resolved instance before credentials unless a later UX asks for it.

Lookup **must not** return other tenants, other instances, or `tenant-home.json` in full.

Miss and bad password should not enumerate the fleet. Rate-limit the point lookup.

After a tenant move, the same fleet + tenant URL still work. Catalog/`meta.json` `instance_id` changes; the tenant FQDN does not have to.

---

## 5. Instance and singleton login

Instance Target with `:44300` (or `/api`) posts Sanctum to that node. No directory.

Singleton: same. Rule **6**. The operator is given the instance URL at install.

Instance admin sees tenants **on that node** after login. That is node scope, not a fleet roster.

---

## 6. Fleet login

Fleet Target + Gatekeeper email/password. Inventory (instances, tenants, DIDs, moves) appears **after** fleet identity. Rule **10**.

Fleet login and instance login stay different passwords / planes.

---

## 7. What the blank SPA must not do

- Fetch or display a public instance index on load.  
- Fetch or display `tenant-home.json` in full.  
- Infer a fleet tenant’s home from tenant DNS.  
- Require a singleton to name a fleet.

Without a catalog, a **fleet** tenant URL cannot be resolved. Until private lookup ships, fleet tenant login is not available except by instance URL break-glass.

---

## 8. Failure

| Failure | Tenant admin | Instance / singleton admin | Fleet admin |
|---------|--------------|----------------------------|-------------|
| Gatekeeper / lookup down | Cannot resolve home. Offer instance URL break-glass. Optional: last successful home cached in this browser. | Unaffected if she has the node URL | Fleet panels unavailable |
| Node down | Lookup may succeed; Sanctum fails | Sanctum fails | Unchanged |
| Wrong fleet | Uniform miss | N/A | Sign-in fails |

Rule **3**: knowing the node API URL remains sufficient.

---

## 9. Multi-fleet

One SPA origin. Attach a fleet by its **Gatekeeper / control** handle, not by a public S3 JSON URL.

Tenant lookup, and Fleet console, use **that** fleet’s Gatekeeper. CORS: each Gatekeeper allows `https://app.pbx3.com`.

Do not merge fleets into one world index.

---

## 10. Lab vs production

- **Golden / lab** may keep a public catalog until this login path is proven.  
- **Production / customer fleets** use private `catalog/*` and this reception screen.  
- Hiding the list in the SPA while leaving S3 JSON public is **not** sufficient.

---

## 11. Out of scope for this lock

- Per-user ACL filtering of the instance list (later Phase D identity).  
- Cookie / SSO (TODO **#16**).  
- SPA-only catalogue hiding.  
- New tenant admin DNS names (naming lock: FQDN stays `{shortuid}.{apex}`).  
- Changing node Sanctum or portable tenant users.

---

## 12. Implement later (when scheduled)

1. Gatekeeper: unauthenticated **point** tenant-home; authenticated instance list for fleet sessions; private bucket read.  
2. SPA: one reception screen; classify Target; Fleet field for tenant; stop loading public catalog on chooser.  
3. Turn off anonymous `catalog/*` on production buckets.  
4. MkDocs sign-in / solo / cannot-log-in.  
5. Lab soak: tenant move still logs in with same fleet + tenant URL; Gatekeeper down → instance URL still works.
