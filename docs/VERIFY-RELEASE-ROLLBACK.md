# Rehearse a production Compose release and rollback

For private staging, use the [paired app and edge rollback](STAGING.md#operations-recovery-and-rollback). The procedure here targets the separate six-service production rehearsal.

Run from the repository root on a machine with a local Docker engine, Docker Compose 2.24.4 or newer, Bash, Python 3, OpenSSL, and curl 7.71 or newer. In WSL, enable Docker Desktop integration for the distribution. The rehearsal uses the production Compose file, a fresh project and volumes, and an HTTPS endpoint bound to loopback. It copies only tracked application files into the build context and uses generated local credentials and a self-signed certificate.

```bash
docker --host unix:///var/run/docker.sock info --format '{{.ServerVersion}}'
docker compose version
bash infrastructure/verification/verify-production-compose.sh --release-rollback
```

Set `OCR_HTTP_PORT` or `OCR_HTTPS_PORT` to override the loopback ports 18080 and 18443. Set `OCR_DOCKER_SOCKET` if the local Unix socket has a different path.

## Commands executed by the rehearsal

The [rehearsal script](../infrastructure/verification/verify-production-compose.sh) defines the `compose` array with the temporary environment file, project name, production Compose file, and loopback override. This is the sequence it runs with those arguments.

```bash
"${compose[@]}" up --build --detach --wait --wait-timeout 180
"${compose[@]}" exec -T app php artisan migrate --force --no-interaction
"${compose[@]}" exec -T -e APP_ENV=testing -e OCR_ALLOW_LOCAL_USERS=1 app php artisan db:seed --force --quiet --no-interaction
```

The [HTTPS check](../infrastructure/verification/check-https.py) signs in as the seeded field officer, generates the Mora alert, opens it twice, and captures its UUID. The script queries PostgreSQL for one matching row with the expected Mora district, score, and children-at-risk estimate. It then builds a rehearsal candidate from the same source with the build label `org.openchildrisk.rehearsal=release-candidate`.

```bash
IMAGE_TAG=$candidate_tag "${compose[@]}" -f "$work/candidate.yml" build app
```

For the release, it sets `IMAGE_TAG` to the candidate tag. For the rollback, it sets `IMAGE_TAG` back to the known-good tag. It runs these commands for each switch. Restarting Nginx makes it resolve the recreated app container's address again.

```bash
export IMAGE_TAG=$tag
"${compose[@]}" up --detach --no-deps --no-build --pull never --force-recreate app
"${compose[@]}" restart nginx
```

At each stage the script checks PostgreSQL and Redis container health, runs `nginx -t`, calls Laravel's `/up` through HTTPS with certificate validation, and checks the Python health and MinIO readiness endpoints from Laravel. The release and rollback checks sign in with fresh sessions and reopen the UUID captured on the known-good image. The script checks that the candidate has the same filesystem layers as the known-good image, verifies the running Laravel image ID after each switch, and confirms that the same PostgreSQL and Python containers remain in service. It then removes the project's containers, networks, and disposable volumes with `docker compose down --volumes --remove-orphans` using the scoped Compose arguments. The local images and temporary artifacts remain available for inspection. The artifacts contain throwaway credentials and a TLS private key.

The revised seeding invocation and Redis checks require another isolated run. For FPM and the five-service topology follow [private staging](STAGING.md).

## Observed results

On 2026-12-08, the rehearsal passed using the tracked application source at `b0256ab`, Docker Engine 29.9.2, and Docker Compose v5.6.1. The two Laravel images had different image IDs and identical filesystem layers. The candidate changed only image metadata. The release and rollback ran no database migrations.

| Stage | Laravel tag | Result |
| --- | --- | --- |
| Known-good | `ocr-rehearsal-0141rvvh` | Health and HTTPS sign-in passed. The field officer generated and reopened the Mora alert. |
| Candidate | `ocr-rehearsal-0141rvvh-candidate` | The running image ID changed. Health and fresh HTTPS sign-in passed, and the same alert opened twice. |
| Rollback | `ocr-rehearsal-0141rvvh` | The original image ID returned. Health and fresh HTTPS sign-in passed, and the same alert opened twice. |

The original Laravel image ID was `sha256:557b39790d55098bd5daad25215273587f64b21802221bbb8fbabb5ea474bd08`. The candidate ID was `sha256:1527b32101dbc628cde4fb2d7ebb18575ef497a59fe773c9e0b004398a27c94f`. PostgreSQL returned one matching row at each stage for alert `01a25603-1949-707d-9ba8-b2ef2d64c775`, with a score of **8.4** and **420** children estimated at risk. The same PostgreSQL container held the volume `ocr-rehearsal-0141rvvh_postgres_data` through both switches.

Compose removed the project and its three volumes after the checks. The cold build also reported six npm audit findings in the existing dependency tree, four high and two critical.

## When database recovery needs a separate plan

An image rollback can reuse the database when the prior app version can read and write the resulting schema and data. Test that compatibility on a restored copy before running a real migration. Check both directions during any overlap between old and new application instances, including queue workers.

Prepare a separate recovery plan before applying a migration that removes or renames fields the prior version still uses, tightens constraints on its writes, or rewrites data into a format it cannot read. The same applies when a down migration would discard data or a backfill could leave partially converted records. By default, `php artisan migrate:rollback` rolls back the last migration batch. A down migration can itself delete data.

Prefer a staged migration that keeps the old app compatible through the rollback window. If the old app cannot use the migrated database, rehearse stopping application writes and workers, restoring a tested pre-release backup or recovering PostgreSQL to a point before the migration, and verifying the restored database with the prior app image. Record how post-release writes will be recovered or reconciled before traffic resumes. A restore to an earlier point can lose writes made after that point. The [PostgreSQL backup rehearsal](VERIFY-DEMO-BACKUP.md) covers the local backup and restore procedure.
