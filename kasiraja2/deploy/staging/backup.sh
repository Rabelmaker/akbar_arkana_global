#!/bin/bash
set -euo pipefail
base=/opt/rejify-staging
install -d -m 700 "$base/backups"
stamp=$(date -u +%Y%m%dT%H%M%SZ)
umask 077
database="$base/backups/rejify-db-$stamp.sql.gz"
files="$base/backups/rejify-files-$stamp.tar.gz"
docker exec rejify-staging-db-1 sh -c 'export MYSQL_PWD="$MYSQL_PASSWORD"; exec mysqldump -u"$MYSQL_USER" --single-transaction --no-tablespaces "$MYSQL_DATABASE"' | gzip > "$database.part"
gzip -t "$database.part"
mv "$database.part" "$database"
docker exec -u www-data rejify-staging-app-1 tar -C /var/www/html/storage -cz app > "$files.part"
tar -tzf "$files.part" >/dev/null
mv "$files.part" "$files"
printf 'Staging backup verified: %s\n' "$stamp"
