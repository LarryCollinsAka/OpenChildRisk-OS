# 🌍 OpenChildRisk OS

> **Open-source child risk intelligence infrastructure for climate-vulnerable countries.**

OpenChildRisk OS explores how climate, conflict, vulnerability and service access could inform child protection. The project began with Cameroon's Far North, where multiple hazards can affect the same communities. The current software demonstrates a Cameroon dashboard, a simulated cholera alert in Mora and geographic review in Northern Nigeria.

**Development and research only.** No validated prediction horizon, affected-child count or public-health recommendation is available. Never use demo outputs to allocate aid or direct interventions. See [scientific limitations](docs/RISK_ENGINE.md), [project vision](docs/PROJECT-VISION.md) and [roadmap](docs/ROADMAP.md).

## What works

- The Cameroon dashboard opens at `/`. Eligible active Cameroon districts can participate in assessment. The snapshot and map use the same district assessments. A simulated alert does not change district risk. Sample alerts, facility pins, activity and timestamps are illustrative.
- With `ALERT_DEMO_ENABLED` unset or false, the Nigeria dashboard, `/map-demo` and `/alert-demo` return 404. With true, the [Cameroon walkthrough](services/app-laravel/README.md) supports authorized, organization-scoped simulation and retrieval.
- [Northern Nigeria](docs/NORTHERN-NIGERIA-MAP-DEMO.md) shows 14 GRID3 locations across Borno, Jigawa, Kaduna and Kano when enabled. Those records remain excluded from scoring, rainfall ingestion, conflict assignment and alert generation even then. Historical demo records stay stored and outside ordinary views.
- Laravel protects `GET /api/user` and `POST /api/alerts/generate` with Sanctum. Normal PostgreSQL UUID token issuance is defective. Use the browser demo for controlled evaluation. [Architecture and API boundaries](docs/ARCHITECTURE.md).

## Dashboard previews

These screenshots show a local HTTPS rehearsal with a restored synthetic database. Cameroon sample alert severity is separate from district risk. Blue points in Northern Nigeria show representative locations and selection only. Map tiles © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright).

| Cameroon · District risk and sample alerts | Northern Nigeria · Geography only |
| --- | --- |
| [![Cameroon dashboard with a risk legend and sample alerts](docs/screenshots/cameroon-dashboard.png)](docs/screenshots/cameroon-dashboard.png) | [![Nigeria dashboard with four state summaries and 14 selectable LGAs](docs/screenshots/nigeria-dashboard.png)](docs/screenshots/nigeria-dashboard.png) |

Map data © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright). See [pilot geography and credits](docs/NORTHERN-NIGERIA-MAP-DEMO.md).

## Repository and stack

| Path | Role |
| --- | --- |
| [services/app-laravel](services/app-laravel) | PHP 8.3, Laravel 13, React 19, Inertia 3, Leaflet, Vite 8 and canonical database migrations |
| [services/risk-engine-python](services/risk-engine-python) | Python 3.11, FastAPI and Uvicorn for internal scoring |
| [infrastructure](infrastructure) | Nginx, verification tools and legacy SQL |
| [docs](docs) | [Data provenance](docs/DATA-SOURCES.md), design and rehearsal guides |

Compose supplies PostgreSQL 16 with PostGIS 3.4 and Redis 7. Development and production rehearsal configurations include MinIO. Laravel calls Python and persists results.

## Quick start

Use Git, Docker Engine with Compose v2 and OpenSSL on an isolated development host. [Development Compose](docker-compose.yml) uses fixed container names and publishes ports 8080, 5432, 6379, 9000 and 9001. Check for conflicts and block inbound network access. Never use this debug configuration on a public server.

From a fresh checkout, copy `.env.example` to `.env` only if absent. Set unique local database and MinIO credentials and a stable Laravel `APP_KEY` (a base64-encoded random 32-byte value prefixed with `base64:`). Keep secrets out of Git. The root file supplies Compose interpolation. Only explicitly forwarded variables reach containers.

On a **new disposable database only**, with a fresh project name and no existing volumes:

```sh
docker compose up -d --build --wait
docker compose exec -T app php artisan migrate --no-interaction
docker compose exec -T app php artisan db:seed --no-interaction
curl -fsS http://localhost:8080/risk-engine/api/v1/health
docker compose exec -T redis redis-cli ping
```

The default seed skips predictable users. If you explicitly authorize disposable local login fixtures, run `docker compose exec -T -e OCR_ALLOW_LOCAL_USERS=1 app php artisan db:seed --class=UserSeeder --no-interaction` once after the default seed. Never expose those accounts. Native local development can use the same process flag before `php artisan db:seed --class=UserSeeder`. Only local and testing environments allow those fixtures.

Visit http://localhost:8080. Set the demo flag in the root environment before starting if required. Recreate the app after changing it. See [fixtures and migrations](docs/VERIFY-LARAVEL-MIGRATIONS.md).

### Native development

Use PHP 8.3 with Composer 2, PDO SQLite for tests and PDO PostgreSQL for application data, Node 22.12+ or 24 with npm, and a Python 3.11 virtual environment. Run commands below in separate service directories on a clean development machine. Reuse matching dependencies where available.

- In `services/risk-engine-python`, activate the virtual environment, install with `python -m pip install -r requirements.txt` and run `python -m uvicorn main:app --host 127.0.0.1 --port 8001`.
- In `services/app-laravel`, run `composer install`, then `npm ci` and `npm run build`. Configure a fresh service-local `.env` from its example, with a unique key, local environment, a disposable PostgreSQL/PostGIS database, file sessions and cache, synchronous queue and `RISK_ENGINE_URL=http://127.0.0.1:8001`. Run `php artisan migrate` and seed only approved synthetic fixtures. Use `php artisan serve --host=127.0.0.1` locally.
- Run `php artisan test` with [isolated test settings](services/app-laravel/phpunit.xml), no inherited database overrides and the Python service available for integration tests.

## Verification and deployment

The Phase 1 baseline passed 14 PHPUnit tests with 304 assertions, live Python integration, Vite build, HTTPS and browser checks, 58 migrations, idempotent pilot reseeding and four PostgreSQL conflict assignment checks. Five HTTPS API cases used a disposable token fixture. These results establish software behavior for the tested revision only.

[Private staging preparation](docs/STAGING.md) uses a separate loopback-only Nginx and PHP-FPM stack. Local checks covered the five services, an authenticated Cameroon simulation, geography-only Nigerian navigation, restart and database recovery. Hosting and release approval remain pending. This configuration is independent of the six-service local rehearsal.

Start with [local TLS](docs/VERIFY-LOCAL-TLS.md), [isolated Compose verification](docs/VERIFY-PRODUCTION-COMPOSE.md), [backup and restore](docs/VERIFY-DEMO-BACKUP.md) and [rollback](docs/VERIFY-RELEASE-ROLLBACK.md). These rehearsals do not establish a live deployment.

## Community and license

Developers, researchers, public health experts, governments, NGOs and humanitarian teams are welcome. Use a topic branch, verify changes and submit a reviewed pull request. See [contribution guidance](CONTRIBUTING.md) and [change history](CHANGELOG.md).

Thanks to the [original project and contributors](https://github.com/LarryCollinsAka/OpenChildRisk-OS), GRID3 data providers and OpenStreetMap contributors. [UNICEF frameworks](docs/UNICEF-ALIGNMENT.md) inform the project's aims.

Licensed under the [Apache License 2.0](LICENSE).

**Built for the children who cannot wait.**
