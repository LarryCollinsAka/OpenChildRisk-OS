# Architecture

| Compose service | Role |
| --- | --- |
| `nginx` | Routes browser and API traffic to Laravel. The development configuration also exposes the Python health endpoint at `/risk-engine/api/v1/health`. |
| `app` | Runs the Laravel API and React/Inertia dashboard. Calls the Python scoring API and saves alerts and risk scores together in PostgreSQL. |
| `risk-engine` | Runs the FastAPI scoring service. Laravel reaches it at `http://risk-engine:8001` inside Compose. |
| `postgres` | Stores application data in PostgreSQL 16 with PostGIS. Development uses the 3.4 image. Staging installs the extension on its own PostgreSQL base. Development uses `postgres_data`. Private staging uses `pgdata`. Both persist across app replacement. |
| `redis` | Provides sessions and cache. Development configures a Redis queue. Staging uses synchronous dispatch. Redis clients use port 6379. |
| `minio` | Provides S3-compatible object storage in development and the production rehearsal only. |

## Local and production networking

The development Compose file attaches all six services to one project network. Docker resolves service names such as `postgres` and `redis` within that network. The default browser entry point is Nginx at port 8080 on the host. If you use local port overrides, check the published ports with `docker compose ps`. [Development Compose file](../docker-compose.yml).

The production Compose file places Nginx and Laravel on the edge network. Laravel also joins the internal application network with PostgreSQL, Redis, MinIO, and the risk engine. Nginx publishes HTTP and HTTPS. The scoring API stays on the application network. [Production Compose file](../docker-compose.prod.yml).

The production verification scripts create temporary project networks and volumes for each run. The release rehearsal replaces the Laravel container and restarts Nginx so it resolves Laravel's new address. PostgreSQL keeps the same volume through both switches. [Release and rollback rehearsal](VERIFY-RELEASE-ROLLBACK.md).

The [private staging stack](STAGING.md) uses five services, one loopback TLS listener and a dedicated PHP-FPM runtime. MinIO, API ingress, provider administration, ingestion jobs and delivery workers are outside that walkthrough. Production rehearsal Compose still uses Artisan HTTP. Its Redis probe now checks for an authenticated PONG when configured. Production Compose does not pass the demo flag without an override.

## Troubleshoot the local stack

If Laravel shows `could not translate host name "postgres" to address`, check the Compose service status and resolve `postgres` from inside Laravel. Run these commands from the repository root.

```bash
docker compose ps
docker compose exec -T app php -r 'echo gethostbyname("postgres"), PHP_EOL;'
```

A working lookup prints an IP address. If it prints `postgres`, inspect the network attachments of both containers.

```bash
docker inspect --format '{{json .NetworkSettings.Networks}}' ocr-app ocr-postgres
```

Both containers should list the same project network. The PostgreSQL entry should include the `postgres` alias. If Docker Desktop shows the PostgreSQL container as healthy with an empty network list, its health check is passing inside the container while Laravel remains unable to reach it.

If PostgreSQL is running and its network list is empty, reconnect it to the network name shown for `ocr-app`. The command below uses the default project network name. Refresh the dashboard after the lookup returns an IP address.

```bash
docker network connect --alias postgres --alias ocr-postgres openchildrisk-os_ocr-network ocr-postgres
docker compose exec -T app php -r 'echo gethostbyname("postgres"), PHP_EOL;'
```

## Interfaces and boundaries

| Interface | Contract |
| --- | --- |
| GET `/`, GET `/up` | Dashboard and Laravel liveness. Liveness alone does not test storage or scoring. |
| GET `/map-demo`, GET `/alert-demo/{alertId?}` | Flag-gated pilot map and Cameroon simulation. [Access matrix](NORTHERN-NIGERIA-MAP-DEMO.md). |
| POST `/alert-demo/login`, `/alert-demo/logout`, `/alert-demo/generate` | Web sessions, CSRF protection and throttled login. Generation requires organization permission. |
| GET `/api/user`, POST `/api/alerts/generate` | [Sanctum routes](../services/app-laravel/routes/api.php). Generation checks `create_alerts` and district eligibility. See [validation and response](../services/app-laravel/app/Http/Controllers/AlertController.php). Verify organization ownership independently for generic API writes. |
| Internal GET `/api/v1/health`, POST `/api/v1/risk/evaluate` | [Python schemas](../services/risk-engine-python/main.py). Keep scoring private behind Laravel. |

Phase 1 HTTPS checks covered anonymous rejection (401), three invalid or prohibited inputs (422) and authorized Mora creation (201). The test supplied a disposable UUID token record. The stock Sanctum model does not generate the required UUID primary key. Normal issuance and composite bearer-token handling remain unresolved.

## Data and automation

[Laravel migrations](../services/app-laravel/database/migrations) define the schema, including PostGIS, uuid-ossp and pg_trgm. Do not layer legacy infrastructure SQL over them. Countries and states link to districts, organization permissions scope demo operators, and scores and alerts preserve simulation history. See [source constraints](DATA-SOURCES.md).

Redis queue configuration does not start a worker. Neither scheduled ingestion nor external notification delivery is part of the verified demonstration. Laravel denies provider administration in staging. Elsewhere these routes require an active platform account with a global web Platform Super Admin role and global assignment.
