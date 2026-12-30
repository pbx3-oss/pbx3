# Home CDR direction — requirements

**Status:** Locked **2026-12-25**.  
**Repos:** **pbx3api** (pulse / CDR aggregates) · **pbx3spa** (Instance **Home**).  
**Related:** `HOME_CDR_LOAD_REQUIREMENTS.md` · `CDR_TIMEZONE_POLICY.md` · SPA `HomeCdrCharts` / `GET /home/pulse`.

---

## 1. Purpose

Customers read Home as **billable or not**, and queue operators need **inbound load**. Inbound and internal calls are not billable. Outbound calls are billable.

The dest pie alone cannot answer that. Destination shape mixes inbound DIDs, local targets, and outbound numbers.

---

## 2. Locks

| # | Lock |
|---|------|
| D1 | **Direction first.** Classify each Home CDR origin row as **inbound**, **internal**, or **outbound**. |
| D2 | **Billable = outbound.** Inbound and internal are not billable. |
| D3 | **Inbound load is first-class.** Home shows inbound volume and inbound outcomes so queue abandon / answer is visible. |
| D4 | **Dest class is outbound only.** Domestic / International / High-cost apply to outbound rows. |
| D5 | **Trunk legs decide direction.** Originating channel peer in the instance trunks table (or fleet `SbcSiteOut*`) → inbound. Destination channel peer off-node → outbound. Otherwise internal. |
| D6 | **Skip Local fan-out.** Home aggregates ignore `Local/` originating rows (queue / follow-me legs). CDR Call detail stays the full row browser. |
| D6b | **Collapse linked origin rows.** Same `linkedid` and same direction count as one logical call. **ANSWERED** wins over a prior queue **NO ANSWER**. Inbound and outbound legs that share a `linkedid` stay two calls. |
| D7 | Keep the three Home CDR surfaces, and add a direction doughnut: inbound volume (24h), inbound outcomes (today), calls today by direction, where outbound went (today). |
| D8 | Tenant Home uses the same cluster-scoped CDR clamp as today. |
| D9 | Day buckets and “today” stay site TZ (`CDR_TIMEZONE_POLICY.md`). |

---

## 3. Pulse sketch

`GET /home/pulse` CDR block keeps existing keys and adds:

- `volume_24h.inbound_answered[]` / `inbound_other[]`
- `outcome_today.inbound` disposition counts
- `direction_today`: `{ inbound, internal, outbound, total }`
- `dest_where_today` counted from **outbound** origin rows only

---

## 4. Out of scope (this slice)

- Carrier invoice amounts or rate tables
- Broader occupancy / max-concurrent collapse (**0ab** / H4)
- Changing the CDR list panel
