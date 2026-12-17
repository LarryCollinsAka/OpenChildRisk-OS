# Private DigitalOcean staging

**Local rehearsal only.** The [standalone Compose file](../docker-compose.staging.yml) has been exercised locally over HTTPS. Hosting requires separate approval. Use synthetic scenarios and non-sensitive reference geography only. No live feeds, individual records, provider keys, public API clients, field notifications or operational decisions. See [research limitations](RISK_ENGINE.md).

## Image review

On 17 December 2026, Trivy 0.76.1 matched the following local candidate archives to their image configuration IDs. These counts are scanner findings, not counts of confirmed exploitable paths.

| Candidate | High | Critical |
| --- | ---: | ---: |
| Laravel, Nginx and Redis (each) | 0 | 0 |
| Python risk engine | 49 | 0 |
| PostgreSQL with PostGIS | 125 | 4 |

The scan listed no fixed version for the 174 high and four critical findings. Keep the four PostgreSQL image findings open for review. Check XML input paths for CVE-2026-6653, AV1 encoding for CVE-2023-6879, SQLite use for CVE-2025-7458 and the separately packaged MiniZip library for CVE-2023-45853. Reassess applicability against the final packages and current advisories before hosting.

The staging Python target removes pip, setuptools and ensurepip. Build Laravel and Nginx together from the same source. When extracting a tracked source archive, use a private parent directory and a source-only umask of 022. An earlier extraction with 077 left root-owned artisan and bootstrap files unreadable by www-data. Keep credentials outside the build context with restrictive permissions.

The isolated rehearsal used HTTPS on 127.0.0.1 port 18443 with automatic restart disabled. The five services passed health checks after 58 migrations and synthetic seeding. The operator signed in, ran the Mora simulation (8.4/10 and an illustrative 420 children), signed out and reopened the same alert after signing back in. All 14 Nigerian LGA requests returned HTTP 422 without changing alert or score counts.

Before hosting, record immutable release digests and verify the matched frontend assets, rescan the final images, rehearse application rollback and demonstrate encrypted off-host recovery. The earlier local restore exercise covered a separate cluster on the same host. Hosting requires separate approval.

## Local verification scope

- The five services ran without MinIO. The disabled demo hid the pilot routes. With the demo enabled, an authenticated Mora simulation reached Python and a Nigerian alert request returned 422. The restored database contained one simulated score and one alert, both for Mora. The dashboard excluded that simulation from district assessments.
- Chromium checked the 11 Cameroon rows and all 14 Nigerian selections against the application. At widths of 320, 360, 390 and 414 CSS pixels the Mora and Jere popups cleared the zoom controls. The Mora popup used a browser-only score to exercise the assessed state. The database remained unchanged.
- In the earlier rehearsal, a full backup as `ocr_backup` restored into an empty database on the same isolated PostgreSQL instance. Counts and content digests matched across 62 public tables before rotation of the test operator password. After restarting the five services the operator reopened the original alert from the restored database.
- The refreshed images ran Laravel 13.46, Nginx 1.30, PostgreSQL 16.16 with PostGIS 3.7 and FastAPI 0.168. The staging operator signed in with a lower-cost test hash without changing it. The login exercise covered wrong credentials, secure cookies, logout, signed-out denial and checks for sensitive values in responses and service logs.
- A custom dump protected with AES-GCM passed a tamper rejection check. The restore used a separate volume with a distinct PostgreSQL system identifier. Before credential rotation, all 62 public table counts and content digests matched, including 58 migrations, 25 districts and one linked Mora score and alert. After rotating test credentials on the restored copy, the operator reopened the same alert over HTTPS, verified 8.4 and 420, then signed out. Only one score and alert remained. The comparison used both surviving clusters. Durable off-host retrieval remains untested.
- Before inviting testers, verify release provenance, external access restrictions, certificate renewal, encrypted off-host recovery with independently retained keys and rollback of the matched application images. Scientific validation remains separate.

## Design and capacity

Use a separate Ubuntu 24.04 LTS x86-64 host and staging hostname. Compare London and Frankfurt latency from intended test locations and resolve data residency before selecting a region. Keep any future production environment on separate infrastructure with independent credentials, data, backups and scientific approval.

Only Nginx publishes a port, **127.0.0.1:443**. Use an authenticated SSH tunnel from an authorized workstation or a separately reviewed private gateway. No public HTTP listener or redirect exists here. Nginx serves the built Vite assets and sends only the dashboard, health, map and demo paths to the fixed Laravel front controller over FastCGI. Admin, API and raw scoring paths stay outside this surface. Laravel also blocks all six conflict-provider routes in staging. Elsewhere, only an active platform user with a global web Platform Super Admin role and global assignment can manage these shared providers. Organization roles grant no access. Defer delegated administration until ownership rules are defined.

| Service | Staging configuration | Memory ceiling |
| --- | --- | --- |
| nginx | TLS, FastCGI, static assets, no PHP source in edge image | 96 MiB |
| app | PHP 8.3 FPM, three on-demand children, 192 MiB per request | 768 MiB |
| risk-engine | Internal FastAPI with one Uvicorn worker | 384 MiB |
| postgres | PostgreSQL 16 with PostGIS, named pgdata volume | 1024 MiB |
| redis | Internal authenticated sessions and cache, 96 MiB noeviction, ephemeral | 192 MiB |

These limits sum to 2,464 MiB. An initial local Docker sample across all five services totaled about 211 MiB. After reopening the alert the services used about 182 MiB combined. Individual container memory peaks during that restart and readback summed to 321 MiB. These peaks include cache and can occur at different times. The checks covered a single operator and excluded builds and the initial restore. Measure again under the expected workload. Budget roughly 0.5–1 GiB for the OS and engine plus 1–3 GiB extra for builds. Allow 10–20 GiB free for build layers, previous images, logs and small restore rehearsals, then measure growth. A 2 vCPU, 4 GiB, 80 GiB host is a candidate for low traffic with prebuilt images and sequential tasks. Prefer 4 vCPU, 8 GiB and 160 GiB for builds and integration. Do not run parallel stacks by default. Build limits are separate from container limits.

The dashboard, Leaflet map and database-backed alert flow ran without MinIO. The development and production rehearsal stacks retain MinIO. No worker, scheduler or ingestion service starts. Synchronous queue dispatch still runs inline if called. Array mail is temporary. Keep provider credentials absent and restrict outbound connectivity. External map tiles and Leaflet CSS require browser network access and can reveal request metadata.

## Host and release checklist

- [ ] Approve the specific server, budget, repository transfer, release SHA and access list. Record the current revision, available RAM, disk, swap, sockets, existing Compose projects, volumes and backup state. Use one unique stable project name per staging dataset. Use a different project and host or port for disposable rehearsals.
- [ ] Install OS security updates, configure key-only SSH, verify a second administrative session before tightening access and restrict SSH to trusted addresses. Deny other unsolicited inbound traffic at the cloud firewall. Do not expose the Docker socket. Treat Docker access as administrative.
- [ ] Follow [Docker's Ubuntu guide](https://docs.docker.com/engine/install/ubuntu/). Verify Docker Engine and the Compose plugin with `docker version` and `docker compose version`. Use Compose 2.24.4+ with BuildKit, Bash, Git, OpenSSL, curl and Python 3. Confirm port 443 is unused. Verify firewall behavior independently of host packet-filter defaults.
- [ ] Use a clean tracked checkout of the verified release. Check `git status --short` and `git rev-parse HEAD`. Reject untracked build inputs. Record image IDs, base digests and the configuration revision. No automatic GitHub deployment is configured.
- [ ] Obtain a trusted certificate for the bare staging hostname, preferably with automated [DNS-01](https://letsencrypt.org/docs/challenge-types/) and separately protected DNS credentials. Mount a directory containing readable `fullchain.pem` and `privkey.pem` with no dangling symlinks. Never copy these files into the repository. Monitor expiry, rotate atomically inside the mounted directory, test Nginx and reload it after renewal.

## Configuration and secrets

Copy the [blank template](../.env.staging.example) to a private file outside Git. Restrict it and its parent directory. Keep the configuration, secrets, TLS files and bind-mounted release files on durable storage. If any disappear, stop and verify the original volume and restore the files before recreating affected services. Never initialize a replacement database as a shortcut. Use a clean shell without inherited overrides. Compose shell variables take precedence over the file. No service reads the root development dotenv file.

| Input | Consumer and meaning |
| --- | --- |
| IMAGE_TAG | Compose tags app, edge, PostgreSQL, Redis and Python images with the same approved full commit SHA. |
| TLS_HOST | Nginx template and Laravel APP_URL. Use a validated DNS name only, with no port, path or scheme. |
| TLS_CERT_DIR | Absolute host directory for Nginx's read-only TLS mount. |
| SECRET_DIR | Absolute protected directory for local Compose file secrets. Keep migration, backup and operator material separate from ordinary runtime access. |
| ALERT_DEMO_ENABLED | Laravel only. Use literal false by default, true only for an approved private walkthrough. Recreate app and restart Nginx after changing it. |

The [application entrypoint](../services/app-laravel/staging/entrypoint.sh) reads mounted files and exports APP_KEY, DB_PASSWORD and REDIS_PASSWORD for FPM or the requested CLI process. Use this entrypoint for Artisan, since bare `docker compose exec app php artisan` does not inherit those exports. Runtime environment is sensitive to privileged inspection. Never log environment dumps, session contents or SQL bindings.

- App receives APP_NAME, APP_ENV=staging, APP_DEBUG=false, APP_URL, DB_CONNECTION/HOST/PORT/DATABASE/USERNAME, REDIS_HOST/PORT, CACHE_STORE, SESSION_DRIVER, SESSION_SECURE_COOKIE, SESSION_HTTP_ONLY, SESSION_SAME_SITE, SESSION_ENCRYPT, SESSION_LIFETIME, LOG_CHANNEL, LOG_LEVEL, MAIL_MAILER, QUEUE_CONNECTION, ALERT_DEMO_ENABLED and RISK_ENGINE_URL. Use loopback TLS through Nginx. Do not trust arbitrary forwarded headers. Nginx passes HTTPS and a fixed host.
- Nginx substitutes only TLS_HOST via NGINX_ENVSUBST_FILTER. PostgreSQL receives POSTGRES_USER, POSTGRES_DB and POSTGRES_PASSWORD_FILE. Redis reads its own password file and uses REDISCLI_AUTH only for the probe. Python needs no secret or external provider configuration.
- Do not bake Laravel configuration caches into images. Recreate services when configuration changes. If caching is later introduced, generate it after secrets are available, protect the cache as secret material and retest CLI, FPM and rotation. Only storage and bootstrap/cache need application write access. Local files there are disposable. No persistent upload feature is assumed.

Generate independent values with a password manager or approved cryptographic generator. In a fresh private directory with umask 077, store `app_key` as the literal prefix `base64:` followed by 32 random bytes encoded in base64. Store unique 32-byte random values as 64 lowercase hexadecimal characters in `admin_password`, `db_password`, `migration_password`, `redis_password`, and separately in a backup credential vault. Keep the operator secret separate. Never reuse sample values, shell arguments or terminal transcripts. Retain the app key in encrypted recovery storage.

Compose file secrets are host bindings. Check ownership and actual readability by each intended process without printing contents. Directory mode 0700 and files 0600 are starting points for a root-managed deployment. Verify the PostgreSQL image's initialization user can read its secret. Never grant general read access to fix permission errors. Changing the file alone does not rotate existing PostgreSQL roles.

## Offline preflight and build

From the release root, substitute the approved private configuration paths. Use a dedicated shell with tracing disabled. The example project name must be unused at first installation and stable on later updates.

```bash
set -euo pipefail
umask 077
cfg=/etc/ocr-staging/staging.env
keys=/etc/ocr-staging/secrets
dc=(docker compose -p ocr-private-stage --env-file "$cfg" -f docker-compose.staging.yml)
"${dc[@]}" config --quiet
"${dc[@]}" config --format json | python3 infrastructure/staging/check.py false
```

Use `true` for the checker only when explicitly enabled. The checker validates the model, not image contents or connectivity. Confirm the resolved paths, project, networks, loopback binding and image tags privately. A standalone Compose CLI can render with dummy paths and tags without a daemon.

Use existing verified images if available. Otherwise authorize builds on an isolated remote builder. Build the PHP application and edge consecutively from the exact same source, then Python. With a clean checkout and an authorized build budget:

```bash
"${dc[@]}" build app
"${dc[@]}" build nginx
"${dc[@]}" build risk-engine
"${dc[@]}" build postgres
"${dc[@]}" build redis
```

The [staging PostgreSQL image](../infrastructure/staging/Dockerfile.postgres) installs PostGIS from the package repository. Record the resolved package version for recovery. Build the staging Redis image from its digest-pinned base and record the resulting image digest. PostgreSQL uses gosu 1.19 rebuilt from pinned source with Go 1.27.5. Verify startup and privilege drop with a disposable cluster. Record all digests and verify the Vite manifest and edge assets match. No Node toolchain is copied into the final application image. Verify that the framework package discovery, PHP extensions, Alpine packages and production-only Composer autoload work. Validate `php-fpm -t` inside the candidate image. Verify the Python engine can start as the unprivileged UID.

## First initialization on a new, empty database only

**Stop if any existing dataset, conflicting container or unexpected project volume is present.** No legacy SQL initialization scripts. Confirm the target before writes. Keep ingress off throughout setup.

```bash
"${dc[@]}" up -d --no-build --pull never --wait postgres redis risk-engine
"${dc[@]}" exec postgres psql -X -U ocr_admin -d ocr_staging -f /bootstrap.sql
```

The [bootstrap](../infrastructure/staging/bootstrap.sql) expects a TTY. It creates extensions and restricted login roles. Supply the migration, runtime and backup secrets respectively at the hidden password prompts. Verify each login from the Compose network using `psql -h postgres` with the intended database and role. Check rejection of an incorrect password. A socket or loopback connection inside the database container can use trust authentication. If interrupted after the transaction commits, inspect the role state and complete missing password prompts with psql's interactive password command. Never rerun initial provisioning blindly.

Use a short-lived migration container only after verifying the host credential file exists. Keep the normal FPM service on ocr_runtime.

```bash
test -s "$keys/migration_password"
migration=("${dc[@]}" run --rm --no-deps --pull never -T -e DB_USERNAME=ocr_migrator
  -v "$keys/migration_password:/run/secrets/migration_password:ro" app php artisan)
"${migration[@]}" migrate --force --no-interaction
"${migration[@]}" migrate:status
"${migration[@]}" db:seed --force --no-interaction --quiet
"${dc[@]}" exec -T postgres psql -X -U ocr_admin -d ocr_staging -f /runtime.sql
```

Verify 58 migrations for this baseline, 11 Cameroon and 14 inactive Nigerian pilot districts, and zero users. General fixture imports are single-use. Never replay them as an update. [Runtime grants](../infrastructure/staging/runtime.sql) allow selected reads and writes to scores and alerts only. Test the data source count with column-scoped privileges. Confirm runtime cannot change schema, grant privileges, read provider credentials or provision users. The backup role reads the current schema and future migrator tables and sequences. The backup role also reads the optional Tiger geocoder and topology configuration tables and topology sequence required by pg_dump. For an existing cluster missing these permissions, review and apply only the extension grant block in the bootstrap as administrator. Test a full dump and restore before relying on it. Keep administrator and migration credentials out of long-running app containers.

### Optional operator

Only after separate approval to provision an account, generate a unique random 64-character lowercase hex secret in a protected file with no extra text. Feed it once through redirected stdin, without shell tracing or recording:

```bash
"${migration[@]}" staging:provision-operator --authorize < /etc/ocr-staging/operator.secret
```

The command refuses an existing user population. The only account is `operator@example.invalid` with the Cameroon fixture organization's direct web `create_alerts` permission, no administrative role and notifications off. Retain its credential only in an approved vault. Do not mount the operator secret into services. Verify no secrets appear in logs. The demo access flag is separate. Enabling it never authorizes account creation. Disable access and invalidate sessions before account replacement or revocation. Match the release’s Laravel hashing settings when rotating a password or restoring an account. [Staging hashing configuration](../services/app-laravel/config/hashing.php) disables automatic rehashing on login. A denied SQL update can include the new password hash in error logs. Keep runtime access to users read-only and upgrade hashes through an approved maintenance process before reopening access.

## Start and verify

```bash
"${dc[@]}" up -d --no-build --pull never --wait
"${dc[@]}" ps
"${dc[@]}" exec -T nginx nginx -t
"${dc[@]}" stats --no-stream
```

From the server, set `host` to the approved DNS name and check `curl --resolve "$host:443:127.0.0.1" --fail "https://$host/up"` without skipping TLS verification. The internal edge probe skips chain validation for the loopback address. It cannot replace this external certificate check. For remote browsing, use an approved local port forward to the server's 127.0.0.1:443 with the same TLS hostname and standard HTTPS port mapped locally. Avoid public DNS exposure of the app. Confirm denied access from an unapproved network.

After renewal run `"${dc[@]}" exec -T nginx nginx -t`, then `"${dc[@]}" exec -T nginx nginx -s reload`. Check the served expiry. FPM and Nginx use SIGQUIT for graceful stops. Allow in-flight requests to finish before replacement.

## Operations, recovery and rollback

### Recover an encrypted database

1. Stop writes and record release digests, configuration, PostgreSQL and extension versions, database counts and a saved synthetic alert ID. Back up the deployment secrets in a separate protected vault. Keep the recovery key away from the archive. Verify independent retrieval of both before retiring the original database. Temporary directories are unsuitable for either copy.
2. Use the backup role and a custom-format dump. Stream the dump into authenticated encryption with a fresh nonce and a unique key. Use pipeline failure handling, verify the protected checksum and keep an encrypted copy off the host. Test rejection of modified ciphertext.
3. Restore into an empty, isolated cluster on a different volume with a compatible PostgreSQL major version and extension packages. Confirm its identity. Recreate the roles and required extensions with the bootstrap. Keep application ingress closed. Do not migrate, seed or create a new operator on the restore target.
4. Authenticate the archive before releasing plaintext. Stream it into `pg_restore --exit-on-error --single-transaction` as the recovery administrator, targeting the empty database. Preserve role ownership and grants. Compare table counts and content digests, extensions, permissions and migration history before switching the app.
5. Start with a fresh session store. Verify operator login, reopen the recorded alert without generating another, compare its ID, score and count, and sign out. Keep the original database intact until recovery is accepted.

### Roll back the application

Record the previous configuration and matching app, edge and engine image digests before updates. If a candidate fails, close ingress, pause writes and verify schema compatibility. Restore the previous configuration and select the previous **application** image set. Keep the database image and volume unchanged for an application rollback. Start the engine and app with `--no-build --pull never`, then recreate the matching edge to refresh service discovery. Verify HTTPS, login, a saved alert and logout before admitting users. If the schema is incompatible, recover on a separate volume first and reconcile intervening writes.

### Ongoing checks

- Monitor host memory, swap, OOM kills, CPU, disk, Docker disk usage, connection failures, service health, restarts and certificate expiry. Use `df -h`, `free -h`, `docker system df` and project stats. Stop new builds when headroom falls. Container logs rotate at 10 MiB with three files. Laravel logs warnings to stderr. Inspect only redacted excerpts. Configure independent uptime and backup alerts before sharing access.
- Back up nightly and before updates. With a protected backup destination and pipeline failure handling, stream `"${dc[@]}" exec -T postgres pg_dump -U ocr_backup -d ocr_staging -Fc` into approved encryption and off-host storage. Protect hashes and metadata. Retain checksums, release ID, extension versions and separately encrypted credentials. Test retention and restoration. Host snapshots alone are insufficient.
- Rehearse before updates. The [development backup example](VERIFY-DEMO-BACKUP.md) and [six-service rollback exercise](VERIFY-RELEASE-ROLLBACK.md) use different configurations. Neither replaces a recovery test on the intended host.
- Never attach a pre-existing cluster to a changed PostGIS package set without checking extension compatibility. Prefer a tested logical restore into a new cluster.

## Acceptance checklist for a separately authorized isolated run

- [ ] Inventory resources. Check unique project and free loopback port, no existing data, synthetic inputs, no real secrets or external deliveries. Test build context exclusions with harmless marker files. Scan actual image layers and dependencies. Compare app and edge asset hashes.
- [ ] Run the new staging account tests in a PHP development environment. Verify local/test opt-in, production denial, staging-only provisioning, duplicate refusal, no credential output, permissions and negative authorization cases.
- [ ] Test extensions, 58 migrations, rerun migration status, seed counts and stable pilot IDs. Exercise all four PostgreSQL role boundaries. Verify Redis rejects unauthenticated access, accepts the correct password and fails health with incorrect credentials. Also exercise production rehearsal Redis with and without a password.
- [ ] Exercise real FPM requests, sessions, CSRF, Vite asset loading, Inertia navigation, sign-out and secure cookies. Verify the staging warning on desktop and mobile. Require 404 for admin, API, arbitrary PHP and Python paths through the edge.
- [ ] Test unset and false flags, then true. Follow the [pilot checks](NORTHERN-NIGERIA-MAP-DEMO.md) against the staged hostname. Verify all 14 LGAs, historical exclusions, denied Nigeria ingestion, assignment, scoring and alerts, authorized Mora simulation and organization isolation. Use isolated CLI fixtures for internal negative tests.
- [ ] Rehearse a failed release, graceful stop, recovery, password rotation and certificate reload. Record peak usage and retained resources. Reconcile only run-owned disposable data. No operational release follows from passing these checks.

## Troubleshooting

| Symptom | Check first |
| --- | --- |
| FPM unhealthy or HTTP 502 | File ownership, secret format, FPM configuration, FastCGI probe, app DNS and edge restart |
| Blank page or 419 | Asset release mismatch, canonical host, HTTPS, encrypted session key, Redis, CSRF headers and stale cookies |
| Dashboard SQL failure | Migration status and narrowly scoped runtime grants. Never substitute the administrator account. |
| Map unavailable | Flag, seeded pilot rows, tile access and browser console. A disabled route correctly returns 404. |
| Missing queued activity | No worker or scheduler is provisioned. Review scope before enabling automation. |
| Restore or migration failure | Stop writes and inspect extension versions, ownership, privileges and compatibility on the recovery copy. |

## Frontend dependency review

The updated lockfile resolves the six development findings in concurrently, shell-quote, nanoid, postcss, source-map-js and Vite. Node 24 passed a clean script-disabled install and production build. Both full and production-only npm audits returned zero findings at verification time. Repeat from `services/app-laravel` in an isolated build directory before release.

```sh
npm audit --package-lock-only
npm audit --package-lock-only --omit=dev
npm ci --ignore-scripts --no-audit --no-fund
npm run build
```

Use only trusted inputs and a secret-free build context. Build dependencies execute before assets ship. The production-only audit does not clear the builder, compiled assets, Composer packages, Python stack or OS images. Check CSS and Inertia navigation over staging HTTPS. Defer development server hot reload checks and bundle size tuning until needed.

The earlier Composer and npm review found no reported advisories after dependency updates. The [image review](#image-review) covers the subsequent staging builds.

The staging Dockerfile specifies PHP 8.3, Composer 2.9, Node 24, PECL Redis 6.2.0 and Nginx 1.30. Base tags and Alpine packages can move. Review support and security status, including OS packages and Python pins, before exposure. Pin approved per-architecture digests for all build stages, Python, PostGIS and Redis. Record dependency lock hashes and image provenance. A Git tag alone cannot reproduce an image.
