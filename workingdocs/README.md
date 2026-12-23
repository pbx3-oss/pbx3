# workingdocs

**AI:** Session state is private — start at **`~/GiT/pbx3-ops/AGENT_HANDOFF.md`** (current notes) → this folder’s **`TODO.md`** (open only) → **`~/GiT/pbx3-ops/TODO_OPS.md`** → **`~/GiT/pbx3-ops/SESSION_HANDOFF.md`** (top Session end only). Do not read archives for onboarding.

Product stub: **`AGENT_HANDOFF.md`** (behavior + read-order + permanent reference). Do not put tip/host gossip in public **`TODO.md`**.

**Stance (2026-08-09):** Keep **active requirements / locks / install** in product (agent locality). Move **research, audits, tippy lab, stale plans** to **`~/GiT/pbx3-ops/devdocs/`** (public-clone cleanliness). Thin stubs remain where links were heavy.

**User guides (operators):** MkDocs / **`pbx3-docs`** — map: **USER_GUIDES_MKDOCS_CONTENT_MAP.md**. This folder is **developer + AI** only.

## Map (keep this short)

| Kind | Where | Examples |
|------|--------|----------|
| **Live session (private)** | **`~/GiT/pbx3-ops/`** | `AGENT_HANDOFF.md`, `SESSION_HANDOFF.md`, `TODO_OPS.md` |
| **Research / audits (private)** | **`~/GiT/pbx3-ops/devdocs/`** | `*_RESEARCH.md`, audit prototypes, lab rollback |
| **Session archaeology (private)** | **`~/GiT/pbx3-ops/archive/`** | handoff histories |
| **Product roadmap** | `TODO.md` | Suggested order + open product items |
| **Pre-release go/no-go** | `PRE_RELEASE_SAFETY_DEBT.md` | Fix-now safety cluster before release |
| **#4b / #4c lab** | `TENANT_WIPE_AND_EXT_LEN_LAB.md` | Tip-deploy wipe integrity + ext_len procedures |
| **Lab install harness** | `LAB_INSTALL_AUTOMATION_HARNESS.md` | Local VM snapshots — install/onboard only (no calls); parent try-it T4 |
| **Closed ledger** | **`archive/TODO_DONE_LOG.md`** | Checked-off items |
| **Session end habit** | **`~/GiT/pbx3-ops/SESSION_END_CHECKLIST.md`** | Stub: `SESSION_END_CHECKLIST.md` |
| **Locked product / fleet** | Prefer **`pbx3-directory/docs/`** when fleet-wide | DESIGN_RULES, runbooks, dialect reqs |
| **Feature plans (instance)** | This folder | TLS, short dial, time-based routing, test packs |
| **Home firewall UFW** | `UFW_SHOREWALL_MIGRATION.md` | Shorewall EOL → UFW; fleet SIP from SBC only |
| **Solo SIP hostname inspect** | `SOLO_SIP_HOSTNAME_INSPECT_REQUIREMENTS.md` | Singleton UDP 5060 silent drop unless packet names our FQDN |
| **Tenant CLID blacklist** | `CLID_BLACKLIST_REQUIREMENTS.md` | Greenfield; auth to mutate; not previous PBX ETL |
| **Repos / releases** | **REPOS_AND_RELEASES.md** | Multi-repo policy |
| **AI-assisted operator (OSS)** | **AI_ASSISTED_OPERATOR_REQUIREMENTS.md** | Agent kickoffs + human gates; MkDocs face |
| **Instance API security review** | **INSTANCE_API_SECURITY_REVIEW.md** | Sanctum/home `:44300` vs industry; hardening backlog #38 |
| **PHP CVE-2026-109618 / 109619** | **PHP_SESSION_UPLOAD_PROGRESS_STOPGAP.md** | Critical RCE advisory; Off stopgap + package roll plan |
| **Migrate → provision lab** | **MIGRATE_PROVISION_CONTINUITY_LAB.md** | Stub → private sark-to-pbx3 lab; gate for #23c |

**Do not** re-grow closed TODO checkmarks in **TODO.md** — closed ledger → **archive/TODO_DONE_LOG.md**.

**Repos / releases:** **REPOS_AND_RELEASES.md**. **OSS move exercise (private):** **`~/GiT/pbx3-ops/devdocs/oss-move/`**.  
**Tests:** **TEST_CADENCE.md** · **CRITICAL_PATH_TEST_PACK.md**.  
**TLS index:** **TLS_AND_CERTIFICATES.md**.  
**Fleet auth stance:** **FLEET_AUTH_COOKIE_SSO.md**.
