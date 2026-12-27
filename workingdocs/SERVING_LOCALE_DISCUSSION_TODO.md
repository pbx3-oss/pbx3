# Serving-locale numbering plan — discussion ToDo

**Status:** 2026-12-27. Items **1–13** agreed and locked, preserving the deferrals stated in each item.  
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

### 5. Permission to change a tenant's country

- [x] **5.** Decide who may change a tenant's country.
  - **Recommendation:** Allow the instance administrator on solo and the fleet or instance administrator on fleet. Tenant administrators can view the setting. Before saving a change, show the proposed changes to routes, transforms, CoS, and emergency numbers, preserve operator-edited values unless accepted, and record the change.
  - **Decision:** Agreed as recommended (2026-12-27).

### 6. Local dialing

- [x] **6.** Decide how abbreviated local dialing fits tenant numbering plans.
  - **Recommendation:** Seed country presets with full national numbers. Keep the existing tenant **`localarea`** and **`localdplan`** as optional settings for operators who need local dialing. Verify that locally expanded numbers go through the same tenant conversion and CoS check, and warn about collisions with extensions and emergency numbers.
  - **Observation (2026-12-27):** Abbreviated local dialing is becoming a rare requirement. In the operator's experience, mobile phones have never supported it in the UK (other countries unknown), and people seem to use it much less. Treat it as a low-priority legacy option.
  - **Decision:** Agreed as recommended (2026-12-27); retain existing local dialing as a low-priority optional setting.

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
  - **Implementation:** Phase 1 implemented on **`feat/cos-non-e164`**; awaiting review. Mappings and non-emergency service codes are stored per trunk in **`trunks.cos_map`**.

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

1. Close the CoS gap (item **8**) — implemented on **`feat/cos-non-e164`**, awaiting review.
2. Country selection and presets (items **10–13**).
3. Ordinary calls (items **1**, **2**, **3**, **6**).
4. Emergency calls (item **7**).
5. Fraud detection (item **4**).
6. Upgrades, country changes, and tenant moves (items **5**, **9**).
7. Comprehensive lab run.

## Separate topic

A broader first-run setup panel for novice Linux users is tracked separately in **`FIRST_RUN_SETUP_PANEL.md`**. Item **11** still covers choosing the serving country at first run and fleet commissioning.
