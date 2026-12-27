# CoS after +E.164 — CAGI deny (lock 2026-12-26)

**Status:** Locked for implementation. No live customers — no dual-path / habit-compat window.  
**Amends:** **`COS_PROFILE_REQUIREMENTS.md`** Q10 / §11 (CAGI was out of scope; AGI CheckCos was rejected). Profiles, Standard / After-hours, Tenant-wide, Default profile, and `cosstart` stay.  
**Related:** **`HIGH_RISK_DIAL_BLOCK_POSTURE.md`** · **`NUMBER_WIRE_POLICY.md`** · **`EGRESS_PLUS_E164_WIRE.md`**.

## Why

CoS lived in Asterisk `COS_*` contexts because dialplan pattern matching was cheaper than a CAGI matcher. That gate ran on **dialled habit** (`001264`, `00…`) **before** OutRoute / `Mangle`. The number that left the home was already `+E.164`, so every serving country needed its own habit pack for the same destinations.

## Decision

| Item | Lock |
|------|------|
| **When** | After trunk `Mangle` to `+E.164`, before `Dial`, in CAGI **`OutVoip`** (covers OutRoute, OutTrunk, and other PSTN Dial through that choke point). |
| **Match** | Space-separated **`+E.164` prefixes** (e.g. `+1264 +252 +4470`). Prefix match, not regex. |
| **INTL** | Reserved token **`INTL`**: deny when the `+E.164` country code is not the tenant `cluster.countrycode`. |
| **Who** | Calling extension’s **CoS profile**; missing profile → tenant Default. Unresolved local phone → Default profile (queue / follow-me / twin PSTN legs still hit Tenant-wide `HR_*`). |
| **Clock** | AstDB `{shortuid}/STATE` = `CLOSED` → After-hours lists; else Standard. |
| **Tenant-wide** | `orideopen` / `orideclosed` still force the rule onto every profile for that side. |
| **Bypass** | Feature codes, park, and emergency never reach `OutVoip`. CAGI also skips deny when the **dialled** digits match `globals.emergency`. Internal extension Dials do not use `OutVoip`. |
| **`cosstart=OFF`** | Skip the CAGI check. |
| **Deny** | Congestion + Hangup (same as today’s CoS atom). |
| **PJSIP** | Phones always use the **tenant** context. GenAst emits **no** `COS_*` contexts. |
| **Column** | Keep `cos.dialplan` as the stored pack string; contents are `+E.164` prefixes / `INTL`, not Asterisk `_X.` patterns. |
| **Seed** | `HR_OFFSHORE` is one worldwide `+` list. `HR_UK070` is `+4470 +4476` (UK serving only). Locale `uk\|us` only chooses whether to seed `HR_UK070`; US `HR_OFFSHORE` still includes `+4470`. |
| **Lab convert** | Rewrite legacy Asterisk tokens (`_001264.`, `_+1264.`, `_00.`, `_070.`, …) to `+` / `INTL` on upgrade. |

## Call path

```text
phone → tenant context
  → OutRoute / OutTrunk
  → CAGI Mangle (habit → +E.164)
  → CAGI CoS prefix deny
  → Dial
```

OutRoutes stay habit seize (`_0XXX.` `_00XX.`). Handsets keep national / IDD dialling.

## Out of scope

- Velocity prefix seeds (CDR `dst` may still be habit until a later CDR normalise).
- SBC never-route.
- Changing profile assignment UX.
