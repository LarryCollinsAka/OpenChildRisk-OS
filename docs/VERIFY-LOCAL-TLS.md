# Production HTTPS and local verification

This guide covers the production rehearsal, including its redirect. [Private staging](STAGING.md) uses HTTPS only. Set these variables in the root Compose environment for the production rehearsal.

| Variable | Value |
| --- | --- |
| `TLS_HOST` | Public DNS hostname covered by the certificate, such as `demo.example.com`. Omit the scheme and path. Compose derives Laravel's `APP_URL` from this value. |
| `TLS_CERT_DIR` | Absolute path to a host directory containing `fullchain.pem` and `privkey.pem`. Compose mounts it read-only at `/etc/nginx/tls`. |

`fullchain.pem` contains the server certificate followed by its intermediate certificates. `privkey.pem` contains the matching PEM private key. Keep both files outside the repository and ensure Nginx can read them. If the source files are symlinks, their targets must also be visible inside the mount. Reload Nginx after renewing the files.

Nginx publishes ports 80 and 443 and sends an HTTP 308 to the configured HTTPS hostname, preserving the path and query string. Laravel and Nginx share a proxy network. Laravel also reaches the Python risk engine over the backend network. Laravel sets secure session cookies and accepts Nginx's forwarded scheme and client address. Keep the Laravel port private. `TRUSTED_PROXIES` defaults to `*` in this topology and accepts an IP address, a CIDR range, or a comma-separated list when the proxy addresses are known.

## Rehearse on loopback

Use a disposable Laravel copy with built assets, an application key, demo data, and an authorized operator. The dashboard setup guide covers the demo flag and account permissions. [Dashboard alert demo](../services/app-laravel/README.md#run-the-dashboard-alert-demo).

Start the engine from `services/risk-engine-python` in a Python environment with `requirements.txt` installed. Leave it running for the browser check and Laravel suite.

```bash
python -m uvicorn main:app --host 127.0.0.1 --port 18749
```

From the Laravel copy, start the application with its disposable database settings already configured. The file session driver keeps the rehearsal independent of Redis.

```bash
export APP_URL=https://localhost:18443 SESSION_DRIVER=file SESSION_SECURE_COOKIE=true
export TRUSTED_PROXIES=127.0.0.1 RISK_ENGINE_URL=http://127.0.0.1:18749 ALERT_DEMO_ENABLED=true
php artisan config:clear
cd public
php -S 127.0.0.1:18753 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

From the repository root in a separate shell, create a localhost certificate, render Compose, and adapt the production Nginx template for the loopback ports.

```bash
tls_dir=$(mktemp -d)
mkdir -m 700 "$tls_dir/certs"
openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 2 -subj '/CN=localhost' \
  -addext 'subjectAltName=DNS:localhost' \
  -keyout "$tls_dir/certs/privkey.pem" -out "$tls_dir/certs/fullchain.pem"

TLS_HOST=localhost:18443 TLS_CERT_DIR="$tls_dir/certs" \
  docker compose --env-file .env.example -f docker-compose.prod.yml config --quiet

TLS_HOST=localhost:18443 envsubst '${TLS_HOST}' < infrastructure/nginx/production.conf.template |
  sed -e 's|listen 80 |listen 127.0.0.1:18080 |' \
      -e 's|listen 443 |listen 127.0.0.1:18443 |' \
      -e 's|server app:8000;|server 127.0.0.1:18753;|' \
      -e "s|/etc/nginx/tls/|$tls_dir/certs/|g" > "$tls_dir/production-local.conf"

cat > "$tls_dir/nginx.conf" <<'NGINX'
pid nginx.pid;
error_log error.log;
events {}
http {
    access_log access.log;
    client_body_temp_path client_body;
    proxy_temp_path proxy;
    fastcgi_temp_path fastcgi;
    uwsgi_temp_path uwsgi;
    scgi_temp_path scgi;
    include production-local.conf;
}
NGINX
nginx -p "$tls_dir/" -c nginx.conf -t
nginx -p "$tls_dir/" -c nginx.conf
```

In the same shell, check the canonical redirect with an unrelated incoming `Host`, the HTTPS dashboard, unauthenticated alert generation, and both Python paths through Nginx.

```bash
curl --noproxy '*' -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' \
  -H 'Host: unrelated.example' 'http://127.0.0.1:18080/alert-demo?check=1'
# 308 https://localhost:18443/alert-demo?check=1

tls_curl=(curl --noproxy '*' --cacert "$tls_dir/certs/fullchain.pem" \
  --resolve localhost:18443:127.0.0.1 -sS -o /dev/null -w '%{http_code}\n')
"${tls_curl[@]}" https://localhost:18443/  # 200
"${tls_curl[@]}" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{}' https://localhost:18443/api/alerts/generate  # 401
"${tls_curl[@]}" https://localhost:18443/risk-engine/docs  # 404
"${tls_curl[@]}" https://localhost:18443/risk-engine/api/v1/health  # 404
```

Trust the generated certificate in a disposable browser profile and open `https://localhost:18443`. In browser storage, check that `XSRF-TOKEN` and the cookie ending in `-session` have the Secure flag and that the session cookie has HttpOnly. Sign in from **Open alert demo**, select **Mora**, and generate an alert. The result should show **8.4 / 10** and stay on `https://localhost:18443`.

Run the full suite from the Laravel copy with the engine still listening. `ALERT_WORKFLOW_ENGINE_URL` enables the live-engine test.

```bash
ALERT_WORKFLOW_ENGINE_URL=http://127.0.0.1:18749 php vendor/bin/phpunit --do-not-cache-result
```

Stop the rehearsal Nginx with `nginx -p "$tls_dir/" -c nginx.conf -s quit` and stop the Laravel and Python listeners after verification.

The production Compose rehearsal uses the container images, PostgreSQL, and Redis. [Rehearse production Compose locally](VERIFY-PRODUCTION-COMPOSE.md).
