# OpenChildRisk OS web application

Laravel serves the Inertia dashboard, enforces access rules and stores simulated alerts. [Architecture](../../docs/ARCHITECTURE.md) · [Private staging](../../docs/STAGING.md)

## Run the dashboard alert demo

[Local setup](../../README.md#quick-start) now requires explicit per-process opt-in to seed known local accounts. They are excluded in staging and production. Use [private staging provisioning](../../docs/STAGING.md) only on a fresh staging database. The demo flag controls access independently.

Use a disposable demo database with the Laravel migrations applied and the Cameroon district and cholera hazard fixtures loaded. Sign in with an active operator account that has `create_alerts` in its stored organization. [Database setup and seed verification](../../docs/VERIFY-LARAVEL-MIGRATIONS.md).

For Compose, follow the root quick start and begin at step 4. For native development, prepare the services below first.

1. Start the Python risk engine and set `RISK_ENGINE_URL` in the Laravel environment to its base URL, for example `http://127.0.0.1:8001`.
2. Set `ALERT_DEMO_ENABLED=true` in the Laravel environment. If configuration is cached, run `php artisan config:clear`.
3. Restart the local application after changing its environment.
4. Open the dashboard and open `/alert-demo`. Sign in, select Mora, and choose **Generate demo alert**.
5. The fixed scenario should show **8.4 / 10** and **420** as an unvalidated illustration. Refresh the alert page or reopen the alert from **Saved demo alerts** to confirm it was saved.

Reopen a saved entry to review it. Repeated submissions can create additional alerts. Demo alerts belong to the operator's organization and are excluded from the dashboard's operational map scores and pending-alert count.

## Explore the Northern Nigeria geographical pilot

Choose **Nigeria** from the dashboard country selector or open the pilot map. The pilot provides a state-grouped LGA selector, GRID3 identifiers and map points. Risk assessment and alerts are pending local validation. Set `ALERT_DEMO_ENABLED=true` to open the pilot map, Nigeria dashboard and Cameroon alert walkthrough. With the flag unset or false, the Cameroon dashboard remains available. [Pilot map and regression checks](../../docs/NORTHERN-NIGERIA-MAP-DEMO.md).

A fresh `db:seed` loads all 14 pilot LGAs. To add only these locations to a local database with the seeded geography, run this from the repository root.

```bash
docker compose exec -T app php artisan db:seed --class=NigeriaPilotDistrictsSeeder --no-interaction
```

## Native development

Use PHP 8.3, Composer 2, the required extensions including mbstring, PDO PostgreSQL and PDO SQLite for tests, and Node 24 with npm. Use a clean checkout and reuse compatible dependencies where possible.

- In `services/risk-engine-python`, activate an isolated Python 3.11 environment, run `python -m pip install -r requirements.txt`, then `python -m uvicorn main:app --host 127.0.0.1 --port 8001`.
- In `services/app-laravel`, run `composer install`, `npm ci` and `npm run build`. Copy the service's `.env.example` only if `.env` is absent. Use `php artisan key:generate` only for a new installation. Set `APP_ENV=local`, `DB_CONNECTION=pgsql`, unique disposable PostgreSQL/PostGIS connection settings, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` and `RISK_ENGINE_URL=http://127.0.0.1:8001`.
- On a new empty database run `php artisan migrate` and `php artisan db:seed` once. If explicitly authorized for an isolated local demo, run `OCR_ALLOW_LOCAL_USERS=1 php artisan db:seed --class=UserSeeder` once. Start `php artisan serve --host=127.0.0.1`.
- Run `php artisan test` with [isolated settings](phpunit.xml), no inherited database overrides and the Python service available for integration tests.
