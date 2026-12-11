# OpenChildRisk OS: Project Vision and Delivery Path

**Status:** Working project vision, based on the `master` branch as inspected in December 2026. This document describes intended capabilities separately from capabilities visible in the repository. It is not a claim of field validation, UNICEF endorsement, or current production availability.

## 1. Purpose

OpenChildRisk OS aims to help humanitarian and public health teams identify **where children face rising risk, why that risk is rising, and what a responder can do next**. It brings climate and other hazard signals together with local child vulnerability, population, and service information. The intended result is a district-level assessment that a person can inspect, act on, and later evaluate.

The initial use case is Cameroon's Far North region, where flooding, poor water and sanitation conditions, disease, displacement, and conflict can overlap. The product is designed to support decisions before and during a crisis: which district needs attention, which children may be most exposed, which organization should respond, and whether the response reached them.

The system should complement existing surveillance, health, geographic, and humanitarian coordination systems. Its value lies in connecting their signals to child-focused operational decisions and preserving the reasoning behind each decision.

## 2. The problem it addresses

An alert that says “heavy rainfall in a region” does not tell a field coordinator whether a particular district has a large under-five population, low sanitation coverage, limited clinic access, or a concurrent conflict event. These facts may sit in different datasets, arrive at different times, and use different geographic boundaries. Teams then spend time reconciling data before they can decide what to do.

OpenChildRisk OS proposes a repeatable decision loop:

1. Detect and collect relevant signals.
2. Match them to a known district and population profile.
3. Calculate an explainable risk assessment with its sources and uncertainty.
4. Recommend an action and route it to an accountable team.
5. Record what happened and use that evidence to improve future decisions.

The output is a **decision aid**, not a diagnosis or a substitute for local clinical, public health, or protection judgment. A risk score or estimated number of children at risk must be understood in the context of the data and model that produced it.

## 3. Target audience and decisions

| Audience | Decision the product should support | Useful output |
| --- | --- | --- |
| Community health workers and local responders | What should I check or do in my assigned area? | Short alert, location, reason, recommended action, acknowledgement path |
| District health and child protection coordinators | Which district needs attention first, and who owns the response? | Ranked assessments, affected groups, confidence, assignment and follow-up |
| Government ministries and emergency operations teams | Where should supplies, staff, or public warnings go? | Geographic overview, trends, service capacity, auditable decisions |
| UNICEF, other UN agencies, NGOs, and partners | How can separate programs coordinate without duplicating work? | Shared district picture, organization-specific workflows, intervention history |
| Analysts and data stewards | Can the score be trusted and reproduced? | Source provenance, freshness, missing data, calculation version, quality checks |
| Program managers and evaluators | Did the intervention reach the intended group and help? | Acknowledgements, actions, outcomes, and measurable indicators |

The first pilot should prioritize a small number of real operational roles and districts. Broader multi-country and multi-agency use should follow evidence that the pilot workflow is useful and safe.

## 4. How the system is intended to work

### 4.1 Collect and prepare data

The data layer holds geography, districts, population groups, indicators, hazard events, facilities, organizations, programs, and field workers. Climate rainfall ingestion through CHIRPS and conflict ingestion services exist in the Laravel code. Future integrations may include public health surveillance, WASH, nutrition, displacement, and facility availability data, subject to source access and permission.

An ingestion workflow should record the source, observation time, geographic match, license or usage constraint, quality result, and any transformation. Duplicate events should be reconciled without discarding the original source record. Missing or stale data should be visible to users instead of silently treated as current.

### 4.2 Assess risk and explain it

The current Python service accepts district ID, recent rainfall, temperature, sanitation coverage, and under-five population. Its cholera model combines weighted signals into a score from 0 to 10, a level, an explanation, an estimated number of children at risk, and a recommended action. The estimate is a model output, not a counted population or a validated outbreak forecast.

Laravel also contains a broader district assessment service combining climate, conflict, vulnerability, and access factors. These are two related assessment paths in the code today. A future product should define when each path is used, how their scores compare, and which version generated an alert. Every operational score should retain its inputs, source dates, model version, assumptions, and a clear indication of uncertainty.

### 4.3 Turn assessments into action

The existing Laravel alert endpoint calls the Python risk engine and writes a risk score and pending alert. A dashboard reads district risk data and alert counts. The intended next step is to assign alerts to the right organization or responder, deliver them through an appropriate channel, record acknowledgement, and escalate when no one responds.

Recommendations should be specific enough to help a responder, but must be reviewed with local health and protection specialists before automated dispatch. A field responder should be able to correct bad location or context data and report that an alert was irrelevant.

### 4.4 Close the loop

The database model includes interventions and intervention outcomes. A complete workflow would connect an alert to an actual action, responsible person or team, time, supplies or services delivered, and a measured outcome. Coordinators could then see whether the alert led to a response and whether the response was timely. This feedback should inform data quality reviews and risk model calibration.

## 5. Current repository state

The repository contains a Laravel application with a React/Inertia dashboard, a Python/FastAPI risk service, PostgreSQL/PostGIS schemas and seeders, Redis, MinIO, Nginx, and Docker Compose definitions. It contains a Cameroon pilot dataset and code for climate and conflict ingestion, district risk assessment, and alert creation. These are implementation assets; their end-to-end operation in a new deployment still needs verification.

The following distinction matters when presenting the project:

| Capability | Current evidence in `master` | What remains to establish |
| --- | --- | --- |
| Cholera risk scoring | FastAPI endpoint and scorer implementation | Model review, validation against relevant field evidence, automated tests |
| Risk-to-alert creation | Laravel API route and controller create database records | Authentication, rate limits, idempotency, end-to-end test |
| District dashboard | Inertia route and React components | Role-aware access, usability checks, current-data indicators |
| Climate and conflict inputs | Ingestion commands and provider services | Reliable schedules, source checks, monitoring, provenance and freshness display |
| Field notifications | Message text and field-operation documentation | Delivery integration, consent/contact management, acknowledgements and escalation |
| Intervention tracking | Tables and models | Responder workflow, outcome capture, review and evaluation |
| Production deployment | Production Compose file | TLS, worker/scheduler, backup and restore, monitoring, documented migrations and rollback |

Repository documentation currently contains some conflicting phase and deployment statements. This document uses code-visible evidence as the baseline and treats broader README claims as goals until they are demonstrated.

## 6. Expansion opportunities and how to reach them

### A. Complete the Cameroon operational pilot

Start with a small set of Far North districts and a defined cholera or flood response protocol. Confirm district boundaries and population denominators with local data stewards. Add a reviewed alert template, named response owner, delivery and acknowledgement, and a way to record the action taken. Run supervised exercises using known historical events and record false alarms, missed events, and response times. Advance only when the full loop can be demonstrated without manual database edits.

### B. Broaden the hazards and vulnerability picture

Potential hazards include flood, drought, heat, malnutrition, disease, and conflict-related service disruption. Each new model needs a specific decision it supports, agreed inputs, a documented calculation, data-quality rules, and evaluation against relevant cases. The product should show separate hazard scores where that helps interpretation and combine them only when the combined result has a clear operational meaning. Child groups such as under-five children, children with disabilities, displaced children, and adolescents should be represented only where reliable, ethically usable data exist.

### C. Add practical data connections

Connectors for health surveillance systems such as DHIS2, weather or rainfall services, population estimates, facility registries, and partner CSV imports could reduce manual entry. Build one connector at a time with a source agreement, schema mapping, scheduled import, validation report, retries, duplicate handling, and a way to roll back a bad import. Give operators a visible “last updated” timestamp and a reason when data are unavailable.

### D. Reach responders in low-connectivity settings

SMS, WhatsApp, and a lightweight mobile interface are possible delivery channels. Begin with one channel supported by the pilot organization. Add language choice, message length and clarity checks, delivery status, acknowledgement, and a fallback path. A later offline interface could cache assigned tasks and sync outcome reports when connectivity returns. Test the workflow with actual devices and network conditions before describing it as offline capable.

### E. Support multi-organization and multi-country operations

The current schema anticipates organizations, roles, translations, and multiple countries. Expansion requires clear ownership of records, permissions by organization and geography, audit logs, localization review, country-specific indicators and protocols, and deployment playbooks. A successful Cameroon pilot should become a reusable configuration and migration template, rather than a set of hard-coded assumptions copied to each new country.

### F. Measure impact and improve decisions

Track alert precision and timeliness, acknowledgement, interventions started, completion, and relevant health or protection outcomes where measurement is possible. Compare results with a baseline and collect field feedback. Revise thresholds with domain experts when evidence shows they are too sensitive or miss events. Retain model versions so earlier decisions remain explainable after changes.

## 7. Trust, safety, and data governance

The platform may handle sensitive information about children, communities, workers, and conflict. The default should be district-level aggregation and the minimum personal data needed for an authorized response. Define who can see or export each dataset; protect contact details and records in transit and at rest; record access; set retention periods; and provide a process for correcting inaccurate data. Public views should avoid exposing precise locations or identities when that could increase harm.

Human review is especially important for high-consequence alerts and recommendations. Users should see source dates, missing inputs, and uncertainty. The project should document data rights and licensing, and distinguish alignment with published UNICEF frameworks from any formal UNICEF partnership or endorsement.

## 8. Delivery sequence

1. **Recover a trustworthy baseline.** Fix public-route security and deployment configuration; document migrations and seed data; create and test a restorable PostgreSQL backup; confirm whether old EC2 data can be recovered.
2. **Prove one complete workflow.** Add meaningful automated and manual smoke tests for input, score, alert, dashboard display, and a recorded response in a pilot district.
3. **Run a supervised pilot.** Connect a selected data source and one delivery channel; agree response rules with field partners; measure data quality, delivery, acknowledgement, and false alerts.
4. **Expand with evidence.** Add hazards, integrations, organizations, and countries only after the preceding workflow and safeguards have been validated.

For the next engineering session, the immediate work is step 1: resolve the identified application issues and establish a backup that has been restored successfully into a separate environment. A backup is considered usable only when the restored application can read its expected data and the recovery procedure is documented.

## 9. Key repository references

- [Project overview](../README.md)
- [Production Compose stack](../docker-compose.prod.yml)
- [Risk engine API](../services/risk-engine-python/main.py) and [cholera scorer](../services/risk-engine-python/engines/cholera.py)
- [Alert creation controller](../services/app-laravel/app/Http/Controllers/AlertController.php)
- [District assessment service](../services/app-laravel/app/Services/RiskScoringService.php)
- [Conflict ontology](CONFLICT_ONTOLOGY.md), [vulnerability model](VULNERABILITY_MODEL.md), and [field operations guide](FIELD_OPERATIONS.md)
