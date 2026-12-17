# 🌍 OpenChildRisk OS

[![License Apache 2.0](https://img.shields.io/badge/license-Apache_2.0-245792)](LICENSE)
[![Latest project tag 0.2.0-alpha](https://img.shields.io/badge/tag-0.2.0--alpha-475569)](CHANGELOG.md)
[![Active development](https://img.shields.io/badge/status-active_development-087f69)](docs/ROADMAP.md)
[![Synthetic demonstrations only](https://img.shields.io/badge/use-synthetic_demo_only-a24b06)](docs/RISK_ENGINE.md)

> **Open-source child risk intelligence infrastructure for climate-vulnerable communities.**

**OpenChildRisk OS** is an open-source child risk intelligence platform designed to turn climate signals into anticipatory child protection actions — **before shocks become crises.**

By bringing together climate hazards, public health indicators and geographical vulnerability data, OpenChildRisk OS aims to help humanitarian and public health teams identify which children may be at risk, understand why and determine where intervention is most urgently needed.

**Current status:** Functional MVP · Locally verified

**Geographical pilots:** 🇨🇲 Cameroon and 🇳🇬 Northern Nigeria

**Pilot coverage:** 11 districts and 14 local government areas

**Deployment:** Private staging preparation

The MVP uses synthetic scenarios and reference geography. **No output is a validated forecast, emergency notification or basis for allocating aid.**

[Pilots](#geographical-pilots) · [Status](#current-status) · [Screenshots](#dashboard-previews) · [Cameroon](#cameroon) · [Northern Nigeria](#northern-nigeria) · [Architecture](#repository-and-stack) · [Quick start](#quick-start) · [Next steps](#next-steps) · [Contribute](#community-and-license)

---

## 🚨 The Problem

A flood warning tells us where water may rise. But what does it tell us about the children who live there?

For a humanitarian field officer, a public health practitioner or a community health worker, some of the most important questions remain unanswered.

- **Which children** are most at risk?
- **Why** are they particularly vulnerable?
- **Where** should intervention be prioritised?
- **Who** is best positioned to respond?
- **What** can be done before the situation deteriorates?

### From climate warnings to child protection

**A conventional climate alert**

> Flood warning in Cameroon's Far North Region.

**The intelligence OpenChildRisk OS aims to deliver**

*Illustrative future-use scenario. These hypothetical figures do not represent verified field conditions, a live alert or the [current Mora simulation](#cameroon).*

> 🔴 **Mora District — High cholera risk**
>
> An estimated 12,000 children under five and 3,200 children with disabilities may be exposed to flooding. Limited access to safe water and sanitation could compound their vulnerability.
>
> **Suggested response:** Prioritise water quality assessment, community surveillance and coordination with frontline health workers.

### Why this matters

| Global indicator | Estimate | UNICEF source |
| --- | ---: | --- |
| Children living in the 33 countries classified as extremely high risk in the 2021 climate risk index | About 1 billion | [Children’s Climate Risk Index (2021)](https://www.unicef.org/press-releases/one-billion-children-extremely-high-risk-impacts-climate-crisis-unicef) |
| Children aged 0–18 without social protection | About 1.8 billion | [Childhood at a Crossroads (2026)](https://www.unicef.org/innocenti/media/13861/file/UNICEF-Innocenti-Childhood-at-Crossroads-UNICEF-80-brief-2026.pdf#page=25) |
| Share of funding allocated by **four major multilateral climate funds** in 2006–2023 that supported child-responsive projects | 2.4% | [Loss and Damage Case Studies (2025)](https://www.unicef.org/innocenti/media/12126/file/UNICEF-Innocenti-Loss-Damage-Case-Studies-Report-2025.pdf#page=12) |
| Students whose schooling was disrupted by extreme climate events in 2024 across 85 countries and territories | At least 242 million | [Learning Interrupted (2024 snapshot)](https://www.unicef.org/reports/learning-interrupted-global-snapshot-2024) |
| Children living in extreme monetary poverty in 2024 on less than US$3 a day | 412 million | [The State of the World’s Children (2025)](https://www.unicef.org/reports/state-of-worlds-children/2025) |

These publications provide global context. Their inclusion does not imply UNICEF affiliation or endorsement.

**Behind every figure is a child whose vulnerability may go unnoticed until a crisis has already unfolded.**

OpenChildRisk OS was conceived to help close that gap.

## Geographical pilots

| Pilot | Coverage | What reviewers can do today |
| --- | --- | --- |
| 🇨🇲 **Cameroon** | 11 demonstration districts in the Far North and East regions | Run a district-level risk simulation, generate a demonstration alert and reopen it. |
| 🇳🇬 **Northern Nigeria** | 14 local government areas in Borno, Jigawa, Kaduna and Kano | Explore the interactive map and identify locations. Operational assessment awaits appropriate data, calibration and independent validation. |

## Current status

| Area | What reviewers can verify |
| --- | --- |
| Phase 1 · locally verified | Cameroon simulation and organization-scoped demo history. Nigerian pilot districts remain excluded from operational processing even when visible. |
| Dashboard · locally verified | Responsive layouts, linked LGA selection, mobile popups and consistent labels for example alerts and district assessments. |
| Security · implemented | Explicit local fixture opt-in, a separately provisioned staging operator, administrative access checks, authenticated Redis and a non-root Python worker with a read-only filesystem. See the [local image scan and remaining risks](docs/STAGING.md#image-review). |
| Private staging · locally verified | Five services over HTTPS. Laravel calls Python, saves a simulated score and alert in PostgreSQL with PostGIS, and reopens the same alert after encrypted recovery to a separate cluster. All 62 public tables matched. |
| Data integrations · partial | Rainfall and conflict processing code exists. The demo uses no live feeds. Source history and data completeness still need work. |
| Hosting · pending | Private DigitalOcean hosting requires a separate release decision. No public demo is advertised. |
| Science · awaiting validation | Independent local review, calibration and outcome testing are still required. No guaranteed warning period or measured impact. |

[Verification scope and release checks](docs/STAGING.md) · [Scientific limitations](docs/RISK_ENGINE.md) · [Change history](CHANGELOG.md)

## Dashboard previews

Select either screenshot to open the full-size view from the local HTTPS demonstration.

| Cameroon · Sample alerts and district map | Northern Nigeria · Geography only |
| --- | --- |
| [![Cameroon dashboard with 11 districts, a Far North map and illustrative alert severities](docs/screenshots/cameroon-dashboard.png)](docs/screenshots/cameroon-dashboard.png) | [![Northern Nigeria dashboard with blue location markers and 14 LGA buttons grouped by state](docs/screenshots/nigeria-dashboard.png)](docs/screenshots/nigeria-dashboard.png) |

Map tiles © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright). [GRID3 location data and attribution](docs/NORTHERN-NIGERIA-MAP-DEMO.md).

## Cameroon

The dashboard includes **11 demonstration districts** across Far North (7) and East (4). The map opens on the Far North. District population, water and sanitation conditions, facility pins, sample alerts and timelines are illustrative. The map and snapshot use the same assessment data. Unassessed districts show **No data** in the snapshot.

| District score out of 10 | Map classification |
| --- | --- |
| 8 to 10 | Critical · red |
| 6 to below 8 | High · orange |
| 4 to below 6 | Medium · yellow |
| 0 to below 4 | Low · green |

**Try the Mora simulation.** An authorized operator chooses Mora and submits a fixed cholera scenario. Laravel sends it to the internal Python service and saves the result. The example returns **8.4/10** and an illustrative estimate of **420 children under five**. Neither number describes current conditions, cases or observed outcomes.

The simulation has its own severity scale. It leaves district assessments and ordinary alert totals unchanged. Reopening a saved alert reads the existing record. Submitting the generation form again can create another alert.

[Cameroon fixtures](docs/PILOT-CAMEROON.md) · [Operator walkthrough](services/app-laravel/README.md#run-the-dashboard-alert-demo) · [How scoring works](docs/RISK_ENGINE.md)

## Northern Nigeria

With `ALERT_DEMO_ENABLED=true`, switch countries and explore **14 local government areas (LGAs) in four states**. Select a blue point, state-grouped button or dropdown entry to see the same location, GRID3 identifier and coordinates. Clear the selection to see the full pilot again.

| State | LGAs | Count |
| --- | --- | ---: |
| Borno | Jere, Maiduguri, Monguno | 3 |
| Jigawa | Birniwa, Guri, Jahun, Ringim | 4 |
| Kaduna | Chikun, Igabi, Kaduna North, Kaduna South | 4 |
| Kano | Dala, Fagge, Kano Municipal | 3 |

Each marker is a representative point derived from GRID3 boundaries credited to eHealth Africa and Proxy Logics (2020). The interface omits boundary polygons. Blue indicates location and selection only.

These records are excluded from rainfall ingestion, conflict assignment, scoring, exposure estimates and alert generation. Operational use would require appropriate local data, calibration and independent validation. Country reference records in the database do not extend pilot coverage.

[Pilot walkthrough and sources](docs/NORTHERN-NIGERIA-MAP-DEMO.md) · [Location configuration](services/app-laravel/config/map-demo.php)

## Repository and stack

The five-service private staging configuration follows this request path.

```mermaid
flowchart LR
    B[Browser] -->|HTTPS via private tunnel| N[Nginx]
    N -->|FastCGI| A[Laravel on PHP-FPM]
    A -->|Internal HTTP| P[Python and FastAPI]
    A -->|Districts and saved alerts| D[PostgreSQL and PostGIS]
    A -->|Sessions and cache| R[Redis]
```

- [Web application](services/app-laravel) · PHP 8.3 and Laravel 13 handle permissions, data and migrations. React 19, Inertia.js 3, Tailwind CSS 4 and Leaflet provide the interface built with Vite 8.
- [Risk engine](services/risk-engine-python) · Python 3.11, FastAPI and Uvicorn run the experimental cholera calculation.
- [Infrastructure](infrastructure) · Docker Compose connects Nginx, the two application services, PostgreSQL 16 with PostGIS and Redis 7. The six-service development stack also includes MinIO object storage.

See [architecture and API limitations](docs/ARCHITECTURE.md). Use the browser workflow for evaluation. PostgreSQL UUID token issuance through Sanctum remains unresolved and the staging edge excludes API and administration routes.

## Quick start

Use an isolated development machine with Git, Docker Compose v2, OpenSSL and curl. The [development stack](docker-compose.yml) uses fixed names, debug mode and published ports 8080, 5432, 6379, 9000 and 9001. Block inbound access. Development Redis accepts unauthenticated connections.

1. From a clean checkout, copy [.env.example](.env.example) to `.env` only if absent. Set unique database and MinIO credentials. Generate a private Laravel key with `openssl rand -base64 32` and set `APP_KEY` to `base64:` followed by the result. Keep it stable and outside version control.
2. Add `ALERT_DEMO_ENABLED=true` to that root file for both pilots. By default only the Cameroon dashboard is available. Recreate the app after changing the flag.
3. On a **fresh disposable project with empty volumes**, run these commands once from the repository root.

```sh
docker compose up -d --build --wait
docker compose exec -T app php artisan migrate --no-interaction
docker compose exec -T app php artisan db:seed --no-interaction
curl -fsS http://localhost:8080/up
curl -fsS http://localhost:8080/risk-engine/api/v1/health
docker compose exec -T redis redis-cli ping
```

Open [localhost:8080](http://localhost:8080). Default seeding skips predictable accounts. For an isolated local login exercise only, explicitly opt in once after seeding.

```sh
docker compose exec -T -e OCR_ALLOW_LOCAL_USERS=1 app php artisan db:seed --class=UserSeeder --no-interaction
```

Never expose local fixtures. Private staging uses a separate [TLS and operator runbook](docs/STAGING.md), dedicated database roles and protected secret files.

[Native development](services/app-laravel/README.md#native-development) · [Migration checks](docs/VERIFY-LARAVEL-MIGRATIONS.md) · [Local TLS](docs/VERIFY-LOCAL-TLS.md)

## Next steps

The immediate goal is a restricted private demonstration for feedback. Later work includes independent model evaluation, local data partnerships and testing whether a responder can acknowledge an alert and report what happened. Messaging, offline use and automated response workflows remain future work.

[Roadmap](docs/ROADMAP.md) · [Project vision](docs/PROJECT-VISION.md) · [Data sources](docs/DATA-SOURCES.md) · [Framework references](docs/UNICEF-ALIGNMENT.md)

## Community and license

We welcome developers, researchers, health professionals, humanitarian organizations, government teams and funding partners. Useful contributions include reviewing district data, designing validation studies, testing accessibility and supporting locally led evaluation. See [how to contribute](CONTRIBUTING.md).

Created by [Lateh Larry-Collins Aka and contributors](https://github.com/LarryCollinsAka/OpenChildRisk-OS). Distributed under the [Apache License 2.0](LICENSE).

**Built for the children who cannot wait.**
