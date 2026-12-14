# Rehearse production Compose locally

Run only when authorized to create a disposable local stack and test accounts. The script explicitly opts the seed process into local testing fixtures. It must never target a persistent deployment. The updated Redis and seed behavior needs another rehearsal. See [private staging](STAGING.md) for the separate FPM path.

This rehearsal builds and starts `docker-compose.prod.yml` with fresh PostgreSQL/PostGIS, Redis, MinIO, Nginx, Laravel, and Python containers. It verifies the HTTPS alert workflow against the actual production service configuration. [Production TLS setup](VERIFY-LOCAL-TLS.md).

Use a local Linux Docker daemon, Docker Compose 2.24.4 or newer, Bash, Python 3, OpenSSL, and curl 7.71 or newer. On Windows, run the commands from a WSL distribution with Docker Desktop integration enabled. Check that the Docker server is reachable in the same terminal.

```bash
docker info --format '{{.ServerVersion}}'
docker compose version
bash infrastructure/verification/verify-production-compose.sh
```

Each run uses a uniquely named Compose project and a temporary build context containing only Git-tracked application files. The temporary override enables the seeded alert demo and publishes Nginx on `127.0.0.1:18080` and `127.0.0.1:18443`. Set `OCR_HTTP_PORT` or `OCR_HTTPS_PORT` if those ports are already in use. For a local daemon with a different Unix socket, set `OCR_DOCKER_SOCKET` to its path.

The script tests the canonical redirect and the HTTPS dashboard, checks the secure session and XSRF cookies, and confirms that unauthenticated alert generation returns `401` and the Python API stays private. It signs in as the seeded field officer using Laravel's Redis-backed session, generates the Mora alert through the containerized engine, and opens the alert twice over HTTPS. A PostgreSQL query confirms that the same alert UUID is stored with score **8.4** and **420** as a simulated, uncalibrated exposure output.

Success prints `PostgreSQL persisted the reopened alert` followed by `Production Compose rehearsal passed.` Initial builds and the geography seed may take several minutes. On failure, the script saves Compose logs under the printed temporary directory. The script stops its project and removes the disposable volumes on exit. Keep the temporary artifacts local because they contain the throwaway TLS key and rendered credentials.

To validate the container names, volumes, ports, networks, and application environment without starting containers, run this command.

```bash
bash infrastructure/verification/verify-production-compose.sh --config-only
```

To verify that a saved alert survives a Laravel image update and rollback, run the [release and rollback rehearsal](VERIFY-RELEASE-ROLLBACK.md).
