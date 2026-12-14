# Verify the Laravel schema on PostgreSQL 16 and PostGIS 3.4

This check builds the application database from the migrations in `services/app-laravel/database/migrations`. The development and production Compose files pin `postgis/postgis:16-3.4` and mount the PostgreSQL data volume. The check runs independently of Compose. It starts a temporary cluster with TCP disabled and uses a private Unix socket. The legacy scripts in `infrastructure/postgres/init` are outside the application copy.

## Prerequisites

- A Linux or WSL terminal with Bash, Git, GNU tar, diff and coreutils. Run as an ordinary user who can create directories under `/tmp`.
- PostgreSQL 16 server and client tools (`initdb`, `pg_ctl`, `createdb`, `psql`) on `PATH`. On Ubuntu with the versioned packages, run `export PATH="/usr/lib/postgresql/16/bin:$PATH"`.
- PostGIS 3.4 server libraries and extension scripts for that PostgreSQL installation, plus the supplied `pg_trgm` and `uuid-ossp` extensions. The temporary cluster owner has the privileges to install them.
- PHP CLI compatible with the Composer lockfile (verified with PHP 8.3.6), the PDO PostgreSQL driver (`pdo_pgsql`), and Composer 2 with access to the locked packages through its cache or the network. Composer checks the PHP platform requirements during installation.

## Run from the checkout

Paste the whole block into a terminal inside the repository. Leave `VERIFY_SEED=0` for the schema check alone. Set it to `1` on the first line to authorize disposable local test users, run `DatabaseSeeder` and verify the demo data before cleanup. The clean shell keeps the invoking terminal's home directory and executable search path. The temporary app copy contains tracked working files, so local environment files, cached Laravel configuration and installed dependencies from this checkout are excluded. Each invocation creates a fresh database from `template0` and removes its temporary cluster and app on exit.

```bash
env -i VERIFY_SEED=0 HOME="$HOME" PATH="$PATH" bash <<'VERIFY'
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

if [[ "$VERIFY_SEED" == 1 ]]; then
    echo 'Running the default Laravel seeders in the disposable database.'
    OCR_ALLOW_LOCAL_USERS=1 php artisan db:seed --quiet --no-interaction

    check_count() {
        local label=$1 expected=$2 query=$3 actual
        actual=$(sql "$query")
        printf '%s: %s (expected %s)\n' "$label" "$actual" "$expected"
        [[ "$actual" == "$expected" ]]
    }

    while read -r table expected; do
        check_count "$table" "$expected" "SELECT count(*) FROM $table"
    done <<'COUNTS'
countries 250
states 5308
cities 154223
country_translations 4724
country_timezones 432
languages 11
hazard_categories 5
hazard_types 18
worker_types 8
population_groups 12
indicators 36
data_sources 8
roles 4
permissions 27
users 3
districts 25
district_translations 33
COUNTS

    check_count 'UNICEF Cameroon' 1 "SELECT count(*) FROM organizations o
        JOIN countries c ON c.id = o.country_id WHERE o.code = 'UNICEF-CM' AND c.iso3 = 'CMR'"
    for region in 'CM-EN 7' 'CM-ES 4'; do
        read -r code expected <<< "$region"
        check_count "$code districts" "$expected" "SELECT count(*) FROM districts d
            JOIN states s ON s.id = d.state_id AND s.country_id = d.country_id
            JOIN countries c ON c.id = s.country_id WHERE c.iso3 = 'CMR' AND s.iso3166_2 = '$code'"
    done
    check_count 'Districts translated into English, French and Arabic' 11 "SELECT count(*) FROM (
        SELECT t.district_id FROM district_translations t JOIN languages l ON l.id = t.language_id
        WHERE l.code IN ('en','fr','ar') AND btrim(t.name) <> ''
        GROUP BY t.district_id HAVING count(DISTINCT l.code) = 3
    ) AS translated"
    echo 'Laravel demo seed verification passed.'
fi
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

## Demo seed results

With `VERIFY_SEED=1`, the original 13 seeders called by Laravel’s default `DatabaseSeeder` completed on the freshly migrated database. The current check expects another 14 Nigeria pilot districts, yielding 25 districts. The private staging rehearsal confirmed 25 districts, including 14 inactive Nigerian pilot records. The geography import produced 250 countries, 5,308 states and 154,223 cities. The Cameroon pilot produced seven Far North districts and four East districts, each with English, French and Arabic translations.

The check prints actual and expected counts and exits on the first mismatch. A successful run ends with `Laravel demo seed verification passed.` and the server stopping. Each run seeds once on a new database.
