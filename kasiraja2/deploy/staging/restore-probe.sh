#!/bin/bash
set -euo pipefail
base=/opt/rejify-staging
backup=$(find "$base/backups" -maxdepth 1 -type f -name 'rejify-db-*.sql.gz' | sort | tail -n 1)
test -n "$backup"
mysql_root() { docker exec -i rejify-staging-db-1 sh -c 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; exec mysql -uroot "$@"' sh "$@"; }
exists=$(mysql_root -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='rejify_restore_probe'")
test "$exists" = 0
mysql_root -e 'CREATE DATABASE rejify_restore_probe'
cleanup() { mysql_root -e 'DROP DATABASE IF EXISTS rejify_restore_probe'; }
trap cleanup EXIT
gzip -dc "$backup" | mysql_root rejify_restore_probe
before=$(mysql_root -N -e 'SELECT COUNT(*) FROM rejify_staging.sales_orders')
after=$(mysql_root -N -e 'SELECT COUNT(*) FROM rejify_restore_probe.sales_orders')
test "$before" = "$after"
printf 'Restore probe passed: %s preserved order rows. Disposable probe database removed on exit.\n' "$after"
