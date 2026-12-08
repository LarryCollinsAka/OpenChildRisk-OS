#!/usr/bin/env bash
set -euo pipefail
umask 077

root=$(git rev-parse --show-toplevel)
checks=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
work=$(mktemp -d /tmp/ocr-production-compose.XXXXXXXX)
project="ocr-rehearsal-${work##*.}"
project=${project,,}
http_port=${OCR_HTTP_PORT:-18080}
https_port=${OCR_HTTPS_PORT:-18443}

if [[ -n ${OCR_COMPOSE_BIN:-} ]]; then
    compose_cli=("$OCR_COMPOSE_BIN")
else
    compose_cli=(docker compose)
fi

export TLS_HOST="localhost:$https_port" TLS_CERT_DIR="$work/certs" IMAGE_TAG="$project"
export DB_DATABASE=ocr_rehearsal DB_USERNAME=ocr_rehearsal
export DB_PASSWORD="$(openssl rand -hex 24)"
export APP_KEY="base64:$(openssl rand -base64 32)"
export REDIS_PASSWORD=''
export MINIO_USER=ocr_rehearsal MINIO_PASSWORD="$(openssl rand -hex 24)"

mkdir "$work/certs" "$work/source"
openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 2 -subj '/CN=localhost' \
    -addext 'subjectAltName=DNS:localhost' \
    -keyout "$TLS_CERT_DIR/privkey.pem" -out "$TLS_CERT_DIR/fullchain.pem" 2>"$work/cert.log"

# Include tracked application files only, so local .env files, dependencies,
# generated assets and test certificates cannot enter an image build context.
(
    cd "$root"
    git ls-files -z -- docker-compose.prod.yml infrastructure/nginx/production.conf.template \
        services/app-laravel services/risk-engine-python |
        tar -cf - --null -T -
) | tar -xf - -C "$work/source"

cat > "$work/rehearsal.yml" <<YAML
services:
  nginx:
    container_name: !reset null
    ports: !override
      - "127.0.0.1:$http_port:80"
      - "127.0.0.1:$https_port:443"
  app:
    container_name: !reset null
    environment:
      ALERT_DEMO_ENABLED: "true"
  risk-engine:
    container_name: !reset null
  postgres:
    container_name: !reset null
  redis:
    container_name: !reset null
  minio:
    container_name: !reset null
YAML
: > "$work/empty.env"
compose=("${compose_cli[@]}" --env-file "$work/empty.env" --project-name "$project"
    -f "$work/source/docker-compose.prod.yml" -f "$work/rehearsal.yml")
"${compose[@]}" config --format json > "$work/rendered.json"
python3 - "$work/rendered.json" "$project" "$http_port" "$https_port" <<'PY'
import json
import sys

path, project, http_port, https_port = sys.argv[1:]
with open(path) as source:
    config = json.load(source)
services = config["services"]
assert config["name"] == project
assert all("container_name" not in service for service in services.values())
assert all(not service.get("ports") for name, service in services.items() if name != "nginx")
ports = {(p["host_ip"], p["published"], p["target"]) for p in services["nginx"]["ports"]}
assert ports == {("127.0.0.1", http_port, 80), ("127.0.0.1", https_port, 443)}
assert all(volume["name"].startswith(f"{project}_") for volume in config["volumes"].values())
assert services["nginx"]["networks"].keys() == {"ocr-edge"}
assert services["app"]["networks"].keys() == {"ocr-edge", "ocr-network"}
assert services["risk-engine"]["networks"].keys() == {"ocr-network"}
env = services["app"]["environment"]
assert env["DB_CONNECTION"] == "pgsql"
assert env["SESSION_DRIVER"] == "redis"
assert env["SESSION_SECURE_COOKIE"] == "true"
assert env["APP_URL"] == f"https://localhost:{https_port}"
print("Compose isolation and production service wiring verified.")
PY

if [[ ${1:-} == --config-only ]]; then
    printf 'Rendered config and rehearsal files are under %s\n' "$work"
    exit
fi

# Use a local Unix socket even if a remote Docker context is set.
unset DOCKER_CONTEXT DOCKER_TLS_VERIFY DOCKER_CERT_PATH
export DOCKER_HOST="unix://${OCR_DOCKER_SOCKET:-/var/run/docker.sock}"
"${compose[@]}" ps --quiet >/dev/null
cleanup() {
    local result=$?
    if ((result != 0)); then
        "${compose[@]}" logs --no-color > "$work/compose.log" 2>&1 || true
        printf 'Rehearsal failed. Logs are under %s\n' "$work" >&2
    fi
    "${compose[@]}" down --volumes --remove-orphans
}
trap cleanup EXIT

"${compose[@]}" up --build --detach --wait --wait-timeout 180
"${compose[@]}" exec -T nginx nginx -t
app=("${compose[@]}" exec -T app php artisan)
"${app[@]}" migrate --force --no-interaction
printf 'Seeding demo data, including the geography catalog.\n'
"${app[@]}" db:seed --force --quiet --no-interaction
"${compose[@]}" exec -T app curl --fail --silent --show-error \
    http://risk-engine:8001/api/v1/health > "$work/risk-health.json"

printf 'Checking TLS, operator sign-in, and alert generation.\n'
python3 "$checks/check-https.py" "$TLS_CERT_DIR/fullchain.pem" "$http_port" "$https_port" > "$work/alert-id"
alert_id=$(cat "$work/alert-id")
read -r matches < <("${compose[@]}" exec -T postgres psql -X -A -t -v ON_ERROR_STOP=1 \
    -U "$DB_USERNAME" -d "$DB_DATABASE" -c "
    SELECT count(*) FROM alerts AS a
    JOIN risk_scores AS rs ON a.risk_score_id = rs.id
    JOIN districts AS d ON d.id = a.district_id
    WHERE a.id = '$alert_id' AND d.name = 'Mora'
      AND rs.score = 8.4 AND rs.children_at_risk = 420;")
[[ $matches == 1 ]]
printf 'PostgreSQL persisted the reopened alert %s.\n' "$alert_id"
printf 'Production Compose rehearsal passed. Artifacts are under %s\n' "$work"
