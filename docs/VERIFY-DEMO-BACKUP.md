# Verify a PostgreSQL backup of the alert demo

This rehearsal backs up a seeded OpenChildRisk demo database after an operator generates an alert. It restores the archive into a fresh database, compares the saved alert on both sides, and opens the restored alert in the dashboard.

This six-service development example produces a sensitive plaintext archive. Keep it in protected disposable storage. For the five-service private stack use the [staging recovery procedure](STAGING.md#operations-recovery-and-rollback), including encryption and a separate key.

## Prepare the source and target

Use PostgreSQL 16 client tools with PostgreSQL 16 servers and matching PostGIS 3.4 extension files. The source and restore commands below connect to private Unix sockets. Use a target database owner with privileges to install `postgis`, `pg_trgm`, and `uuid-ossp`. [Migration and seed verification](VERIFY-LARAVEL-MIGRATIONS.md).

1. Migrate and seed an isolated source database with the explicit [local fixture opt-in](../README.md#quick-start) for the operator. Point a local Laravel instance at it and enable the alert demo. [Dashboard demo setup](../services/app-laravel/README.md#run-the-dashboard-alert-demo).
2. Sign in as an authorized operator, choose **Mora**, and generate the alert. Copy the UUID from the resulting `/alert-demo/<uuid>` URL.
3. Prepare a separate disposable PostgreSQL instance with the same extensions available. For a private local target, run the following in the shell you will use for the restore. The socket directory is private and the server listens only on that socket.

   ```bash
   umask 077
   restore_root=$(mktemp -d /tmp/ocr-restore-cluster.XXXXXXXX)
   mkdir "$restore_root/socket"
   initdb -D "$restore_root/data" -U ocr_verifier -A trust --encoding=UTF8 --no-locale
   pg_ctl -D "$restore_root/data" -l "$restore_root/postgres.log" \
       -o "-k $restore_root/socket -p 55444 -c listen_addresses='' -c unix_socket_permissions=0700" -w start
   ```

   The restore block creates a database from `template0` and loads its schema and data from the archive.

## Dump, restore, and compare

Set the source connection values and alert UUID on the first lines. Run the block in Bash. If you already have a separate restore instance, set its connection values instead. Keep the source stable while taking the backup and comparing its records.

```bash
(
set -euo pipefail
umask 077

source_host=/path/to/source/socket
source_port=55443
source_user=ocr_verifier
source_db=ocr_demo_source
restore_host="$restore_root/socket"
restore_port=55444
restore_user=ocr_verifier
restore_db=ocr_demo_restored
alert_id=replace-with-saved-alert-uuid

[[ "$source_host:$source_port" != "$restore_host:$restore_port" ]]
[[ -S "$source_host/.s.PGSQL.$source_port" && -S "$restore_host/.s.PGSQL.$restore_port" ]]
[[ "$alert_id" =~ ^[[:xdigit:]]{8}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{12}$ ]]

backup_dir=$(mktemp -d "${TMPDIR:-/tmp}/ocr-demo-backup.XXXXXXXX")
printf 'Backup and verification files: %s\n' "$backup_dir"
cd "$backup_dir"

source_conn=(--host="$source_host" --port="$source_port" --username="$source_user" --no-password)
restore_conn=(--host="$restore_host" --port="$restore_port" --username="$restore_user" --no-password)
source_sql=(psql -X "${source_conn[@]}" --dbname="$source_db" -v ON_ERROR_STOP=1 -At)
restore_sql=(psql -X "${restore_conn[@]}" --dbname="$restore_db" -v ON_ERROR_STOP=1 -At)

cat > alert-snapshot.sql <<'SQL'
SELECT jsonb_build_object(
    'alert_id', a.id,
    'district_id', d.id,
    'district', d.name,
    'risk_score_id', r.id,
    'score', r.score,
    'risk_level', r.risk_level,
    'status', a.status,
    'organization_id', a.organization_id,
    'children_at_risk', r.children_at_risk,
    'reason', r.reason,
    'recommended_action', a.recommended_action
)
FROM alerts a
JOIN districts d ON d.id = a.district_id
JOIN risk_scores r ON r.id = a.risk_score_id AND r.district_id = a.district_id
WHERE a.id = :'alert_id'::uuid AND r.calculation_source = 'demo';
SQL

"${source_sql[@]}" -v alert_id="$alert_id" -f alert-snapshot.sql > source-alert.json
test -s source-alert.json
pg_dump "${source_conn[@]}" --format=custom --file=demo.dump "$source_db"
sha256sum demo.dump > demo.dump.sha256
sha256sum --check demo.dump.sha256
pg_restore --list demo.dump > archive-contents.txt

createdb "${restore_conn[@]}" --maintenance-db=postgres --template=template0 "$restore_db"
empty_relations="SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname !~ '^pg_' AND n.nspname <> 'information_schema'"
[[ "$("${restore_sql[@]}" -c "$empty_relations")" == 0 ]]
pg_restore "${restore_conn[@]}" --dbname="$restore_db" --single-transaction \
    --exit-on-error --no-owner --no-privileges demo.dump

"${restore_sql[@]}" -v alert_id="$alert_id" -f alert-snapshot.sql > restored-alert.json
test -s restored-alert.json
diff -u source-alert.json restored-alert.json
for table in migrations districts cities alerts risk_scores; do
    before=$("${source_sql[@]}" -c "SELECT count(*) FROM $table")
    after=$("${restore_sql[@]}" -c "SELECT count(*) FROM $table")
    [[ "$before" == "$after" ]]
    printf '%s: %s rows\n' "$table" "$after"
done

extensions="SELECT extname, extversion FROM pg_extension
            WHERE extname IN ('pg_trgm', 'postgis', 'uuid-ossp') ORDER BY extname"
"${source_sql[@]}" -c "$extensions" > source-extensions.txt
"${restore_sql[@]}" -c "$extensions" > restored-extensions.txt
diff -u source-extensions.txt restored-extensions.txt
"${restore_sql[@]}" -c 'SELECT postgis_lib_version()'
cat restored-alert.json
)
```

`createdb` stops the rehearsal if the target database name already exists. The restore runs in one transaction and gives the target connection role ownership of the restored objects. Keep the archive and checksum private. A full database dump includes user records and password hashes. Recheck the checksum before restoring a copied archive.

## Restore an existing archive

With a fresh target cluster running, set the archive directory and target connection in this block. Use the same two archive files created above.

```bash
(
set -euo pipefail
cd /path/to/backup-directory
restore_db=ocr_demo_restored
restore_conn=(--host="$restore_root/socket" --port=55444 --username=ocr_verifier --no-password)
sha256sum --check demo.dump.sha256
createdb "${restore_conn[@]}" --maintenance-db=postgres --template=template0 "$restore_db"
pg_restore "${restore_conn[@]}" --dbname="$restore_db" --single-transaction \
    --exit-on-error --no-owner --no-privileges demo.dump
)
```

## Open the restored alert

Start a second local Laravel instance configured for the restore socket, port, database, and role. For the example values above, run this from `services/app-laravel` in the isolated application checkout with a valid `APP_KEY` and built frontend assets.

```bash
DB_URL= DB_CONNECTION=pgsql DB_HOST="$restore_root/socket" DB_PORT=55444 \
DB_DATABASE=ocr_demo_restored DB_USERNAME=ocr_verifier DB_PASSWORD= \
ALERT_DEMO_ENABLED=true SESSION_DRIVER=file \
php artisan serve --host=127.0.0.1 --port=18752
```

Apply any config cache changes in the isolated checkout before starting the server. Open a fresh browser session, sign in with the restored operator account, and open the saved alert at `http://127.0.0.1:18752/alert-demo/<uuid>`. Confirm the UUID, district, score, explanation, recommended action, and alert status agree with the source. Refresh the page and confirm the saved alert is still there.

When the rehearsal is complete, stop the temporary target cluster with `pg_ctl -D "$restore_root/data" -m fast -w stop`. Keep `demo.dump` and `demo.dump.sha256` together.

## Verified result

These historical counts predate the 14 pilot LGAs. For a new run compare the restored counts with that run’s source.

The rehearsal used two separate PostgreSQL 16.15 clusters with PostGIS 3.4.2. The restored database contained all 58 migrations, 11 districts, 154,223 cities, and the single demo alert with its linked risk score. The alert details matched the source and stayed visible after a browser refresh.

| Restored field | Value |
| --- | --- |
| District | Mora |
| Risk score and level | 8.40 / 10, HIGH |
| Unvalidated simulation output for children under five | 420 |
| Alert status | Pending |
| Recommended action | Pre-position ORS at all health posts. Alert CHWs immediately. Activate water chlorination. Notify district health officer. |
