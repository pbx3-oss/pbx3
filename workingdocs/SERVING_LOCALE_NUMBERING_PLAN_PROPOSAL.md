# Serving-locale numbering plan — proposal

**Status:** Proposal **2026-12-26**. Not locked. Review next session before any build.  
**Related:** **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md`** §3.A · **`SEED_OUTBOUND_ON_TENANT_CREATE.md`** O2 / O4 · **`EGRESS_PLUS_E164_WIRE.md`** · **`NUMBER_WIRE_POLICY.md`** · **`COS_E164_CAGI_REQUIREMENTS.md`** · **`HIGH_RISK_DIAL_BLOCK_POSTURE.md`** · **`IndicationsCountry.php`**

## Why

A new box still boots UK: tenant `countrycode` **44**, emergency `999 112 911`, language `en-gb`, outbound seize `_0XXX. _00XX.`, fleet Egress `00:+ 0:+44`, CoS locale `uk|us` default `uk`, CDR home CC `PBX3_CDR_HOME_CC=44`. First-run asks for identity and TLS, not country.

Commit already maps the default tenant dial code to Asterisk tones (`33` → `fr`). CoS token **`INTL`** already means “mangled `+E.164` is not this tenant’s country code.” Habit, seize, transform, emergency, and high-risk seeds do not follow that code.

France (or any non-UK/US home) currently needs a human to rewrite those UK defaults by hand. Handsets still dial local habit; they never need to dial `+`.

## Proposed shape

Ask once for **serving locale** at solo first-run or fleet commission. Store it as the instance home. A **numbering-plan table** fills the locale seeds. Operator edits remain allowed after.

`cluster.countrycode` stays the ITU dial code for tones and CoS `INTL`. Habit, transform, seize, and emergency follow the numbering plan, which usually tracks the dial code and sometimes does not.

| Plan | Typical outbound transform | Typical seize |
|------|----------------------------|---------------|
| UK / FR / DE / NL (trunk `0`, IDD `00`) | `00:+ 0:+CC` | `_0XXX. _00XX.` |
| NANP `1` | `011:+ 1:+1` | US / NANP pack |
| Spain, Denmark, Norway | `00:+` plus NSN rules; no trunk `0` | national shape differs |
| Italy | keep leading `0` on landline `+E.164` | do not strip `0` |

Shared dial codes (`1`, `7`) need an ISO country at the ask. CoS `INTL` can stay on the dial code.

Instance stays nationally homed (**MULTI_LOCALE** §3.A). One Egress mangle. Cross-border desk stays two identities, not two nationals on one transform.

## Fill from the table

1. Default tenant `countrycode` and Commit tones.
2. `globals.default_outbound_dialplan` so new tenants seize local habit.
3. Default outbound transform on fleet Egress, and as the suggested fill when a solo operator creates a PSTN trunk.
4. CoS high-risk pack: worldwide `HR_OFFSHORE` everywhere; `HR_UK070` only when serving UK.
5. Emergency skip list for CoS (`112` plus the country’s police / fire / ambulance digits). Seed; operator may edit.
6. CDR dest-pie home CC from the default tenant, instead of env default `44`.
7. SPA placeholders and help for transform / inbound transform, using that locale’s recipe.

France then: pick France, accept the seeds, create the ITSP trunk, confirm inbound face, Commit. Mangle writes `+33…`. `INTL` means not `+33`.

## Keep human

- Solo inbound transform depends on what the ITSP sends (`0…`, `CC…`, or already `+CC…`). Suggest the common national recipe; leave Save with the operator.
- CLIP values, DID values, Peer dialect, timezone, and language.
- Rewriting a transform the operator already edited. A country change proposes the new recipe and waits for accept.
- Carrier face and SBC routing.

## Open for next session

**2026-12-27:** Numbered recommendations for discussion are in **`SERVING_LOCALE_DISCUSSION_TODO.md`**.

- Lock or amend this proposal.
- First-run / commission UX for serving locale (ISO country vs dial code).
- Which plans ship in v1 (UK + US only, plus a generic `00`/`0` European row, or a wider table).
- Whether empty PSTN transform is refused, and whether CAGI fails closed when the post-Mangle number is not `+…`.
- Whether CoS locale seed should follow serving locale instead of `PBX3_COS_HIGHRISK_LOCALE`.

## Out of scope until locked

No code, seeds, first-run change, or package floor bump from this proposal.
