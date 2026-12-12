# Architecture

| Compose service | Role |
| --- | --- |
| `nginx` | Routes browser and API traffic to Laravel. The development configuration also exposes the Python health endpoint at `/risk-engine/api/v1/health`. |
| `app` | Runs the Laravel API and React/Inertia dashboard. Calls the Python scoring API and saves alerts and risk scores together in PostgreSQL. |
| `risk-engine` | Runs the FastAPI scoring service. Laravel reaches it at `http://risk-engine:8001` inside Compose. |
| `postgres` | Stores application data in PostgreSQL 16 with PostGIS 3.4. The `postgres_data` volume persists across app container replacement. |
| `redis` | Provides Laravel's session and cache stores and the configured queue backend. Redis clients use port 6379. |
| `minio` | Provides S3-compatible object storage. |

## Local and production networking

The development Compose file attaches all six services to one project network. Docker resolves service names such as `postgres` and `redis` within that network. The default browser entry point is Nginx at port 8080 on the host. If you use local port overrides, check the published ports with `docker compose ps`. [Development Compose file](../docker-compose.yml).

The production Compose file places Nginx and Laravel on the edge network. Laravel also joins the internal application network with PostgreSQL, Redis, MinIO, and the risk engine. Nginx publishes HTTP and HTTPS. The scoring API stays on the application network. [Production Compose file](../docker-compose.prod.yml).

The production verification scripts create temporary project networks and volumes for each run. The release rehearsal replaces the Laravel container and restarts Nginx so it resolves Laravel's new address. PostgreSQL keeps the same volume through both switches. [Release and rollback rehearsal](VERIFY-RELEASE-ROLLBACK.md).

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
