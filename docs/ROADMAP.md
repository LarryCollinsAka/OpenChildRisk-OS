# Roadmap

The first users are reviewers of a private synthetic demonstration. Each step below depends on evidence from the preceding work. No release date or field rollout is promised.

## Completed locally

- **Phase 1.** Preserved organization-scoped Cameroon simulations, restored demo access controls and excluded Northern Nigerian pilot records from operational processing. [Pilot access and regression checks](NORTHERN-NIGERIA-MAP-DEMO.md).
- **Dashboard.** Linked 14 LGA selections across map, list and dropdown. Aligned the Cameroon snapshot and map, labelled example panels and checked mobile popup clearance.
- **Security.** Updated dependencies, limited global provider administration, disabled it in staging and separated local fixtures from a scoped staging operator. Restricted the staging edge and database roles. Removed Python packaging tools from the staging runtime and tested the five scanned images together over HTTPS.
- **Integration.** Tested the [five-service HTTPS stack](STAGING.md), including PostGIS, Redis authentication, Python scoring, persistence, restart and encrypted recovery to a separate cluster. All 62 public tables matched before credential rotation. The operator reopened the original alert after rotation.

## Next milestone · private demonstration

1. Review [remaining image findings](STAGING.md#image-review), pin and rescan the release images, and record their immutable digests. Rehearse rollback of the matched application images. Confirm the hosting budget, approved viewers and recovery owner.
2. Set up private access, trusted TLS, independently stored keys and encrypted backups on a separately approved DigitalOcean host. Verify network denial, recovery and rollback before inviting reviewers.
3. Collect feedback on navigation, geography, terminology and interpretation. Keep the demo synthetic. Resolve PostgreSQL Sanctum token provisioning separately before offering API access.

## Scientific work before operational use

Phase 2 remains pending. Address [all five findings](RISK_ENGINE.md#outstanding-phase-2-findings) covering missing observations, rainfall quality, temporal rules, exposure calibration and evidence lineage. Define outcomes with local specialists and validate independently. Evaluate Nigerian risk assessment only after appropriate local data, safeguards, calibration and review. Keep the geography-only restrictions until then.

## Longer-term possibilities

- Evaluate licensed surveillance and climate integrations with reproducible provenance. Consider metadata tools such as OpenMetadata and compare any proposed machine-learning model with transparent baselines.
- Test [field delivery](FIELD_OPERATIONS.md), including SMS, WhatsApp, offline workflows, acknowledgements, interventions and outcomes, with consent and accountable response owners.
- Review organization isolation, auditability and local governance before wider access. Any future anticipatory cash programme would need separate eligibility rules, human authorization and safeguards. The MVP cannot trigger payments.
