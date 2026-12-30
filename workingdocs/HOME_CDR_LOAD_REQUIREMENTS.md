# Home CDR load metrics — requirements

**Status:** Locked intent **2026-12-21**. **Not scheduled.**  
**Repos:** **pbx3api** (pulse / CDR aggregates) · **pbx3spa** (Instance **Home**).  
**Related:** `CDR_TIMEZONE_POLICY.md` · SPA `HomeCdrCharts` / `GET /home/pulse` · sipplabs parked note `docs/CDR_LOAD_AND_SIM.md` (shared metric definitions; mule analog sim stays lab-only).

---

## 1. Purpose

Show **day-shape load** on Instance **Home**: daily load graph, max concurrent, arrival and departure rates. Operators already use Home as the landing pulse (host, live calls, inbound volume, inbound outcomes, direction, outbound dest). These metrics extend that page. Direction split: **`HOME_CDR_DIRECTION_REQUIREMENTS.md`**.

sail65 customers like **Dashboard** (`sarksplash`). pbx3 does **not** get a second Dashboard panel. sail65 `sarksplash` maps to pbx3 **Home**.

---

## 2. Locks

| # | Lock |
|---|------|
| H1 | **Surface = Home** (`/` , nav **Home**). No new Dashboard route, no revived reception panel. |
| H2 | **Do not duplicate** existing Home CDR widgets: keep 24h inbound volume, inbound outcomes today, direction, outbound dest pie. New series may **feed** the existing hourly volume chart rather than adding a second hour graph. Direction lock: **`HOME_CDR_DIRECTION_REQUIREMENTS.md`**. |
| H3 | CDR **Call detail** list stays the row browser. Load graphs do not move there as the customer landing page. |
| H4 | **Logical call ≠ CDR row.** Collapse ring/queue fan-out with `uniqueid` / `linkedid` on `master.db`. |
| H5 | Day buckets and “today” use **site TZ** (`CDR_TIMEZONE_POLICY.md`). Storage clock stays as shipped (UTC HoR). |
| H6 | Tenant users see **cluster-scoped** CDR only (`accountcode` ∈ `allowed_clusters`), same clamp as Home pulse / CDR list. |
| H7 | Metric **definitions** match sipplabs `docs/CDR_LOAD_AND_SIM.md` §4.1 so sail65 Dashboard and lab sizing do not fork “max concurrent.” |
| H8 | v1 is **CDR-derived**. Live AMI `current_calls` stays the “now” tile; it is not max concurrent for the day. |

---

## 3. Metrics (v1, when scheduled)

| Metric | Meaning |
|--------|---------|
| Daily / hourly **arrival** | Logical calls started per hour (site TZ) |
| Daily / hourly **departure** | Logical calls ended per hour |
| **Max concurrent** | Peak overlapping in-progress (or answered) logical calls for the selected day |
| **Load graph** | Concurrent vs time for that day |
| BHCA (optional on Home) | Busy-hour attempts — useful; may stay API-only in v1 |

Busy / no-answer legs still occupy a channel until they end; occupancy uses start + duration (or answer + billsec — pick one and document it in the API). Prefer **in-progress occupancy** (start → start+duration) for sizing kinship.

---

## 4. API / SPA sketch

- Extend `GET /home/pulse` CDR block (or a sibling cached endpoint) with `load_today`: `{ max_concurrent, arrivals[], departures[], occupancy[] , timezone }`.
- Home renders max concurrent + load graph; arrival/departure can share the existing 24h bar card or sit beside it.
- Cache TTL in the same class as today’s CDR pulse. Do not scan unbounded `master.db` on every poll without a day window.

---

## 5. Out of scope (v1)

- Porting sail65 `sarksplash` as a separate SPA panel
- Reception / phone
- Live AMI wallboard (later **Home** slice if needed; no separate wallboard panel — **`TODO.md`** §13)
- Fleet-wide CDR warehouse
- Mule + SIPp analog replay (sipplabs / migrate gate)
- Grafana

---

## 6. Dashboard disposition (locked 2026-12-21)

| sail65 | pbx3 |
|--------|------|
| `sarksplash` Dashboard (login landing) | **Home** — already shipped |
| Separate pbx3 “Dashboard” panel | **Won’t-do** — never port; leftover “Dashboard” labels mean Home |

Internal Vue route name `dashboard` / `DashboardView` may remain; customer-facing copy is **Home**.
