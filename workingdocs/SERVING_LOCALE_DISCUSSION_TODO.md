# Serving-locale numbering plan — discussion ToDo

**Status:** 2026-12-30. Items **1–13** agreed and locked, preserving the deferrals stated in each item. Serving-country code is on **`main`**. Item **14** default outbound identity recipe and configurable per-carrier From / PAID / Diversion are on **`main`**. Fleet GB lab covered inbound caller ID, hairpin, withheld, service codes, and ordinary outbound identity; item **1 Later** (SBC inbound national CLI by receiving tenant country) is on SBC **`main`**; fleet lab re-check pending. A live UK carrier direct call presented the tenant CLID on **From** and **P-Asserted-Identity**. A same-carrier Brindley hairpin on singleton `.53` presented the original caller on **From** and the tenant CLID on **P-Asserted-Identity** and **Diversion**. Remaining real-carrier checks (Gamma or other carriers, cross-carrier hairpin, and withheld presentation) wait until those carriers are sourced. Floor pair: CAGI **1.0.1-1** and pbx3 **0.0.7-1**.  
**Related:** **`SERVING_LOCALE_NUMBERING_PLAN_PROPOSAL.md`** (0ag) · **`COS_E164_CAGI_REQUIREMENTS.md`** (0af) · **`MULTI_LOCALE_INSTANCE_REQUIREMENTS.md`** · **`ORIGIN_OUTBOUND_ROUTING_DESIGN.md`**.

## Context from 2026-12-27

- Keep **+E.164** as the internal format for ordinary PSTN numbers.
- Country presets should be editable starting points; operators can override them.
- Possible direction: the instance country is the default, and each tenant stores its own country. Mixed-country tenants (for example UK/Ireland or UK/Spain) can come later.
- Emergency calls use the country of the originating tenant. Softphones used abroad are an edge case to cover with documentation.
- Asterisk tones are low priority and can remain instance-wide.

## Previously undiscussed points

### 1. Inbound caller ID

- [x] **1.** Decide how inbound caller ID is normalized for display and return calls.
  - **Recommendation:** After the DID identifies the tenant, normalize the caller's number to **+E.164** on a best-effort basis, using the receiving tenant's country. Preserve withheld, anonymous, alphanumeric, and short service numbers as received. Make sure phones can return a call to a **+E.164** number through the tenant's outbound routes.
  - **Later:** Optional display in national format. Replace the SBC's UK-specific fallback caller ID normalization with the country of the receiving tenant.
  - **Decision:** Agreed as recommended (2026-12-27).

### 2. Solo trunks shared by tenants

- [x] **2.** Decide how a shared solo trunk normalizes inbound DIDs for tenants in different countries.
  - **Recommendation:** Keep **`inbound_transform`** on the trunk, because the carrier determines the format it sends. In v1, all tenants on an instance use the instance country. For later mixed-country solo installs, recommend that the carrier send **+E.164**; otherwise use separate trunks per country. Warn the operator if a shared trunk's configuration cannot distinguish the countries.
  - **Decision:** Agreed as recommended (2026-12-27).

### 3. Forwarded and automatically placed calls

- [x] **3.** Decide which country and caller ID apply to external forwards, follow-me, external queue members, and transfers.
  - **Recommendation:** Use the tenant that owns the forwarding extension, queue, IVR, or transferring phone, including when the original caller is external. Accept national input for stored forwarding destinations and save new destinations as **+E.164**; preserve existing values and interpret them using that tenant's country. Apply the same CoS rules as direct calls.
  - **Caller ID:** Prefer the extension or tenant caller ID. Warn when a tenant has none, especially for emergency callbacks. For mixed-country instances, avoid falling back to a shared trunk caller ID belonging to another country.
  - **Decision:** Agreed as recommended (2026-12-27).

### 4. Fraud detection

- [x] **4.** Decide how velocity detection follows the tenant's country.
  - **Recommendation:** Record the normalized destination alongside the dialed digits in CDRs, and match velocity rules against the normalized value. Until then, derive velocity prefixes from each tenant's country. Keep the worldwide high-risk list common, and let each country add its own premium-rate ranges.
  - **Decision:** Agreed as recommended (2026-12-27).
  - **Allowed numbers:** Agreed (2026-12-27). Keep blocked destinations and add one allow list per tenant containing only complete phone numbers, stored as **+E.164**. Instance administrators manage it; fleet administrators can manage it through the fleet service API. Every entry has the same effect for the whole tenant: the exact number is an exception to Class of Service destination blocks and is excluded from both velocity scanners. Apply it to direct calls, forwards, and transfers using the responsible tenant. If the dialed and sent destinations differ, both must be allowed for the exception to apply. Other controls, including call barring, route PINs, and concurrency limits, remain in effect. Do not add ranges, per-extension exceptions, multiple exemption modes, or expiry dates.

### 5. Permission to change a tenant's country

- [x] **5.** Decide who may change a tenant's country.
  - **Recommendation:** Allow the instance administrator on solo and the fleet or instance administrator on fleet. Tenant administrators can view the setting. Before saving a change, show the proposed changes to routes, transforms, CoS, and emergency numbers, preserve operator-edited values unless accepted, and record the change.
  - **Decision:** Agreed as recommended (2026-12-27).

### 6. Local dialing

- [x] **6.** Decide how abbreviated local dialing fits tenant numbering plans.
  - **Recommendation:** Seed country presets with full national numbers. Keep the existing tenant **`localarea`** and **`localdplan`** as optional settings for operators who need local dialing. Verify that locally expanded numbers go through the same tenant conversion and CoS check, and warn about collisions with extensions and emergency numbers.
  - **Observation (2026-12-27):** Abbreviated local dialing is becoming a rare requirement. In the operator's experience, mobile phones have never supported it in the UK (other countries unknown), and people seem to use it much less. Treat it as a low-priority legacy option.
  - **Decision:** Agreed as recommended (2026-12-27); retain existing local dialing as a low-priority optional setting.

### 14. Outbound caller identity and P-Asserted-Identity

- [x] **14.** Send outbound caller identity in **+E.164**.
  - **Observation:** Gamma (UK carrier) required P-Asserted-Identity (PAID) in E.164 for hairpin calls.
  - **Decision:** Agreed (2026-12-27). For tenants with a serving country, convert outbound caller identity to **+E.164** using the owning tenant's country. Add a per-trunk option for solo carriers that require **P-Asserted-Identity**. Emergency destinations remain the original short digits. Preserve withheld caller presentation. Test external forwards, follow-me, transfers, withheld callers, and emergency callbacks with a simulated carrier.
  - **Hairpin decision:** Agreed (2026-12-27). For tenants with a serving country, an external call forwarded or transferred back out preserves the original caller in **+E.164**, and Asterisk **RDNIS** supplies the PBX caller ID as the **Diversion** header. The PBX caller ID priority is **extension → tenant → trunk**, for both direct calls and the diversion identity. Emergency calls retain the PBX callback identity.
  - **Rationale:** The PBX must identify a number it owns when forwarding a call. This matters when the inbound call arrives from a different carrier: the **Diversion** header identifies the PBX-owned number, while the original caller remains the presented caller.
  - **Cross-carrier hairpins:** Keep the current behavior pending real-carrier tests. A caller ID received from a carrier can generally be forwarded back through that carrier; the uncertain case is a call received from carrier A and forwarded through carrier B. Sending a PBX-owned caller ID is the safest fallback in that case. This is an unusual case, but caller identity rules are becoming more important.
  - **Default identity recipe (2026-12-28):** Agreed as the usual published SIP-trunk pattern. Direct outbound: **From** is the presentation/callback identity (extension DID, then tenant CLID); **P-Asserted-Identity** is the tenant CLID when no trunk lead or network number is known; **Diversion** is omitted. Hairpin: **From** is the original caller; **P-Asserted-Identity** is the tenant CLID; **Diversion** is the diverting PBX/tenant CLID. Tenant CLID may be saved as national digits or **+E.164**. Magrathea and Twilio typically issue DIDs rather than a separate lead number, so tenant CLID is the practical PAID value until a trunk lead is known. Following this recipe should cover most published cases. Remaining variants are header mapping, number format, whether PAID is required, withheld presentation, and carrier flags such as Gamma CLI Flexibility / Type 4 or Twilio CallToken. Per-carrier overrides remain the way to handle those cases. Fleet dialect stays Rule **13**: the node sends canonical identity and the SBC Peer renders the carrier face.
  - **Current gap:** Implemented on the serving-country feature branches. Hairpin **From** and **Diversion** match the recipe. When PAID is enabled, PJSIP no longer copies **From**; dialplan sends the recipe PAID (tenant CLID unless a carrier override says otherwise). A live UK carrier direct call used the tenant CLID on **From** and **P-Asserted-Identity**. On 2026-12-29 a same-carrier Brindley hairpin on singleton `.53` completed: inbound DID `01924919766` from `01993850261` rang desk `101`, which diverted unconditionally to `07949943282`; the outbound INVITE on trunk `aelpbx3t` sent **From** `+441993850261`, **P-Asserted-Identity** `+441924919766`, and **Diversion** `+441924919766`. Remaining real-carrier checks wait until Gamma or other carriers are sourced: additional carriers, a call received from one carrier and forwarded out through a different carrier, and withheld presentation.
  - [x] **Configurable identity:** Agreed design (2026-12-27). Solo carriers are configured on the trunk Advanced section; fleet carriers are configured on the SBC Peer **Caller identity** section, including failover. Defaults follow the 2026-12-28 recipe. Allow operators to configure **From** and **P-Asserted-Identity** independently per carrier, separately for direct calls, same-carrier hairpins, and cross-carrier hairpins. Choices include the original caller, the PBX caller ID (extension → tenant → trunk), and the outbound carrier's own caller ID. Default values follow the 2026-12-28 recipe above. Configure solo carriers on the trunk and fleet carriers on the SBC, including failover to another carrier. Operators must be able to correct unexpected carrier behavior through configuration alone, without a code change or new release. Additional agreed overrides: an explicit number for From or P-Asserted-Identity; per-header number format (+E.164, E.164 without the plus, or national); configurable or omitted Diversion; and carrier groups for trunks belonging to the same carrier. Apply changes through the normal configuration commit. Present these overrides in an advanced section.
  - [ ] **Real-carrier verification:** Same-carrier Brindley hairpin verified on `.53` (2026-12-29). Still open until other carriers are sourced: Gamma or additional carriers, a call received from one carrier and forwarded out through a different carrier, and withheld caller presentation. Verify the original caller ID, P-Asserted-Identity, and Diversion on those remaining cases.

## Previously raised, unresolved points

### 7. Emergency calls end to end

- [x] **7.** Define a complete emergency calling path.
  - **Recommendation:** Give each tenant an editable emergency list, seeded from its country, and generate exact outbound routes from that list. Allow exact two-digit emergency numbers such as France's `15`, `17`, and `18`, while keeping the three-character minimum for ordinary outbound routes. Warn about collisions with extensions.
  - **Call handling:** Exempt emergency calls from CoS, call barring, route PINs, and concurrency limits. Send the original short digits. On the fleet, mark emergency calls from trusted home nodes so the SBC routes them before its short-number handling, using locally projected tenant-origin data to select a carrier in the originating country.
  - **Other services:** Keep non-emergency service codes separate; preserve their short digits and apply normal CoS.
  - **Testing and docs:** Test with a simulated carrier. Document that users abroad should use a local phone for emergencies.
  - **Decision:** Agreed as recommended (2026-12-27).

### 8. CoS when a number is not +E.164

- [x] **8.** Decide how CoS handles numbers that are not **+E.164** after transformation (also open in **0af**).
  - **Recommendation:** Keep requiring **+E.164** on fleet Egress, and deny ordinary fleet PSTN calls that do not produce it when CoS is enabled. For solo, let the operator send the format the carrier expects, and have CAGI derive a separate **+E.164** number for the CoS check using the tenant's country. If CAGI cannot derive one and CoS is enabled, deny the call and log the reason; the operator can add an explicit mapping or a non-emergency service code. Preserve emergency, internal, and intersite exceptions.
  - **Tradeoff:** This closes the CoS bypass but can stop solo calls that currently pass through with an empty transform, such as the Harbour lab trunk. Show a warning on Save and Commit before enforcing it.
  - **Decision:** Agreed as recommended (2026-12-27).
  - **Implementation:** Phase 1 implemented and committed on **`feat/cos-non-e164`**. Mappings and non-emergency service codes are stored per trunk in **`trunks.cos_map`**.

### 9. Existing installations and tenant moves

- [x] **9.** Define upgrade, country-change, and tenant-move behavior.
  - **Recommendation:** Preserve all existing routes, transforms, CoS rules, and emergency settings on upgrade. Set each existing tenant's country from its current **`cluster.countrycode`** when that identifies one country; ask the operator to choose when the dial code is shared, such as `+1` or `+7`. Include the tenant country, emergency list, and any tenant-specific transforms in tenant export and moves. During move preflight, check that the destination and its carriers support that country.
  - **Decision:** Agreed as recommended (2026-12-27).

### 10. Unsupported countries

- [x] **10.** Decide how operators install PBX3 in a country without a preset.
  - **Recommendation:** Offer a **Custom** option where the operator enters the country, dial code, national and international prefixes, outbound patterns, and emergency numbers. Use those values to create editable settings. Require an explicit choice for new installations, including automated ones, and avoid silently substituting UK settings.
  - **Decision:** Agreed as recommended (2026-12-27).

## Other open questions in the 0ag proposal

- [x] **11.** First-run and fleet commissioning UX. **Recommendation:** Choose an ISO country from a list showing its dial code, with an equivalent setting for automated installs.
  - **Decision:** Agreed as recommended (2026-12-27).
- [x] **12.** Countries included in v1. **Recommendation:** UK, Ireland, US, Canada, France, Germany, and the Netherlands, plus Custom. Add Spain and Italy after testing their different numbering plans.
  - **Decision:** Agreed as recommended (2026-12-27).
- [x] **13.** CoS seed source. **Recommendation:** Derive high-risk CoS seeds from the tenant's country, keeping **`PBX3_COS_HIGHRISK_SEED`** as the on/off switch. Use the current non-UK offshore list, which includes `+4470`, for every country outside the UK.
  - **Decision:** Agreed as recommended (2026-12-27).

## Implementation and verification

1. Implement items **1–13** as agreed, keeping deferred parts deferred.
2. Build a comprehensive test pack and lab using **sippuac** and **sippuas** to simulate as many corner cases as possible. SIPp lab work belongs in **`aelintra/sipplabs`**. Use a simulated carrier for emergency-call tests.

Work proceeds one phase at a time, stopping after each phase for review:

1. Close the CoS gap (item **8**) — implemented and committed on **`feat/cos-non-e164`**.
2. Country selection and presets (items **10–13**) — implemented on **`feat/country-presets`** (based on **`feat/cos-non-e164`**). User documentation: **`pbx3-docs/docs/installation/serving-country.md`**.
3. Ordinary calls (items **1**, **2**, **3**, **6**) — implemented and committed on **`feat/country-presets`**.
4. Emergency calls (item **7**) — implemented and committed on **`feat/country-presets`**, with SBC changes on **`feat/country-emergency`**. Outbound caller identity and hairpin handling (item **14**) are also committed there.
5. Fraud detection (item **4**) and tenant allowed numbers — implemented and committed on **`feat/country-presets`**.
6. Upgrades, country changes, and tenant moves (items **5**, **9**) — implemented and committed on **`feat/country-presets`**, with SBC admin changes on **`feat/country-emergency`**.
7. Comprehensive lab run, including **P-Asserted-Identity** (item **14**) with a simulated carrier for external forwards, follow-me, transfers, withheld callers, and emergency callbacks, followed by verification of hairpin calls with real carriers. Simulated solo lab run completed and resulting fixes committed on **`feat/country-presets`**; test pack in **`aelintra/sipplabs`** on **`feat/serving-country-pack`**. Awaiting review. Fleet GB lab connected ordinary outbound with tenant **+E.164** identity, inbound caller ID, hairpin forwards, withheld presentation, and service codes after CAGI Egress identity, `_XXXXXX` domain route, and short inbound CLI fixes. Tenant CLID now accepts **+E.164**. A live UK carrier direct call presented the tenant CLID on **From** and **P-Asserted-Identity**. A same-carrier Brindley hairpin on `.53` presented the original caller on **From** and the tenant CLID on **P-Asserted-Identity** and **Diversion**. Item **1 Later** SBC inbound national CLI by receiving tenant country is implemented on **`feat/country-emergency`**; fleet lab re-check pending. Remaining: fleet country change needs a matching SBC carrier; tenant move needs a second home; remaining item **14** real-carrier checks wait until Gamma or other carriers are sourced.

## Separate topic

A broader first-run setup panel for novice Linux users is tracked separately in **`FIRST_RUN_SETUP_PANEL.md`**. Item **11** still covers choosing the serving country at first run and fleet commissioning.
