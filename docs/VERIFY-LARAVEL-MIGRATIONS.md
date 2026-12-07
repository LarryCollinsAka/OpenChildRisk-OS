# Verify the Laravel schema on PostgreSQL 16 and PostGIS 3.4

This check builds the application database from the migrations in `services/app-laravel/database/migrations`. The development and production Compose files pin `postgis/postgis:16-3.4` and mount the PostgreSQL data volume. The check runs independently of Compose. It starts a temporary cluster with TCP disabled and uses a private Unix socket. The legacy scripts in `infrastructure/postgres/init` are outside the application copy.

## Prerequisites

- A Linux or WSL terminal with Bash, Git, GNU tar, diff and coreutils. Run as an ordinary user who can create directories under `/tmp`.
- PostgreSQL 16 server and client tools (`initdb`, `pg_ctl`, `createdb`, `psql`) on `PATH`. On Ubuntu with the versioned packages, run `export PATH="/usr/lib/postgresql/16/bin:$PATH"`.
- PostGIS 3.4 server libraries and extension scripts for that PostgreSQL installation, plus the supplied `pg_trgm` and `uuid-ossp` extensions. The temporary cluster owner has the privileges to install them.
- PHP CLI compatible with the Composer lockfile (verified with PHP 8.3.6), the PDO PostgreSQL driver (`pdo_pgsql`), and Composer 2 with access to the locked packages through its cache or the network. Composer checks the PHP platform requirements during installation.

## Run from the checkout

Paste the whole block into a terminal inside the repository. The clean shell keeps the invoking terminal's home directory and executable search path. The temporary app copy contains tracked working files, so local environment files, cached Laravel configuration and installed dependencies from this checkout are excluded. Each invocation creates a fresh database from `template0` and removes its temporary cluster and app on exit.

```bash
env -i HOME="$HOME" PATH="$PATH" bash <<'VERIFY'
set -euo pipefail
umask 077
app="$(git rev-parse --show-toplevel)/services/app-laravel"
work=$(mktemp -d /tmp/ocr-schema.XXXXXXXX)
cleanup() {
    if [[ -f "$work/data/postmaster.pid" ]]; then
        pg_ctl -D "$work/data" -m fast -w stop || return 1
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT
mkdir "$work/app" "$work/socket"

# Copy the tracked working files, including the lockfile, into a clean app.
(cd "$app" && git ls-files -z | tar -cf - --null -T -) | tar -xf - -C "$work/app"
cd "$work/app"
export APP_ENV=testing CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
export PGHOST="$work/socket" PGPORT=55432 PGUSER=verifier PGDATABASE=ocr_verify
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT"
export DB_DATABASE="$PGDATABASE" DB_USERNAME="$PGUSER"
composer install --no-dev --prefer-dist --no-interaction --no-progress

initdb -D "$work/data" -U "$PGUSER" -A trust --encoding=UTF8 --no-locale >/dev/null
pg_ctl -D "$work/data" -l "$work/postgres.log" \
    -o "-k $PGHOST -p $PGPORT -c listen_addresses=''" -w start
createdb --maintenance-db=postgres --template=template0 "$PGDATABASE"
sql() { psql -X -w -v ON_ERROR_STOP=1 -Atc "$1"; }

[[ "$(sql 'SHOW data_directory')" == "$work/data" ]]
[[ "$(sql 'SHOW server_version_num')" == 16???? ]]
sql 'SHOW server_version'
relations=$(sql "SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname !~ '^pg_' AND n.nspname <> 'information_schema'")
required="('postgis', 'pg_trgm', 'uuid-ossp')"
installed=$(sql "SELECT count(*) FROM pg_extension WHERE extname IN $required")
echo "Before migration: $relations user relations, $installed required extensions installed"
[[ "$relations" == 0 && "$installed" == 0 ]]
[[ "$(sql "SELECT count(*) FROM pg_available_extensions WHERE name IN $required")" == 3 ]]
[[ "$(sql "SELECT default_version FROM pg_available_extensions WHERE name = 'postgis'")" == 3.4.* ]]

php artisan migrate --no-interaction --no-ansi
second=$(php artisan migrate --no-interaction --no-ansi)
echo "$second"
[[ "$second" == *"Nothing to migrate."* ]]
php artisan migrate:status --no-ansi

# Compare every applied name with its migration filename, then check the batch.
for migration in database/migrations/*.php; do
    basename "$migration" .php
done | LC_ALL=C sort > "$work/expected"
sql 'SELECT migration FROM migrations' | LC_ALL=C sort > "$work/applied"
diff -u "$work/expected" "$work/applied"
sql 'SELECT count(*) AS applied, min(batch), max(batch) FROM migrations'
[[ "$(sql 'SELECT bool_and(batch = 1) FROM migrations')" == t ]]
sql "SELECT extname, extversion FROM pg_extension WHERE extname IN $required ORDER BY extname"
[[ "$(sql "SELECT count(*) FROM pg_extension WHERE extname IN $required")" == 3 ]]
[[ "$(sql "SELECT extversion FROM pg_extension WHERE extname = 'postgis'")" == 3.4.* ]]
echo 'Laravel migration verification passed.'
VERIFY
```

## Expected results

| Check | Verified result |
| --- | --- |
| Server and empty database | PostgreSQL 16.15. Zero user relations and zero required extensions installed before the first migration. |
| First migration run | Laravel creates its migration table and applies all 58 migrations. |
| Second migration run | `Nothing to migrate.` |
| Status and ledger | All 58 entries show `[1] Ran`. The filename comparison has no differences. The count, minimum batch and maximum batch are `58\|1\|1`. |
| Installed extensions | `pg_trgm` 1.6, `postgis` 3.4.2 and `uuid-ossp` 1.1. |
| Completion | `Laravel migration verification passed.` followed by the temporary server stopping. |

PostgreSQL 16 and PostGIS 3.4 patch versions can vary. If a migration changes, rerun the entire block to test the edited files against another empty database.
