#!/usr/bin/env bash
# Respaldo de abogadox: BD (mysqldump) + archivos subidos (storage/app).
#   ./backup.sh
#   BACKUP_DIR=/ruta RETENTION_DAYS=30 ./backup.sh
#
# Cron sugerido (diario 03:30):
#   30 3 * * * cd ~/apps/abogadox && ./backup.sh >> ~/backups/abogadox/backup.log 2>&1
set -euo pipefail

cd "$(dirname "$0")"

COMPOSE="docker compose -f docker-compose.prod.yml"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/abogadox}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
STAMP="$(date +%F_%H%M%S)"

mkdir -p "$BACKUP_DIR"

DB_FILE="$BACKUP_DIR/abogadox-db-$STAMP.sql.gz"
STORAGE_FILE="$BACKUP_DIR/abogadox-storage-$STAMP.tar.gz"

echo "[$(date '+%F %T')] ▶ Respaldando BD → $DB_FILE"
$COMPOSE exec -T db sh -c '
  MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot \
    --single-transaction --quick --routines --triggers --events \
    --no-tablespaces --set-gtid-purged=OFF \
    --databases "$MYSQL_DATABASE"
' | gzip > "$DB_FILE.part"
gzip -t "$DB_FILE.part"          # Verifica que el archivo no esté corrupto
mv "$DB_FILE.part" "$DB_FILE"

echo "[$(date '+%F %T')] ▶ Respaldando archivos subidos → $STORAGE_FILE"
$COMPOSE exec -T app tar -czf - -C /var/www/html/storage app > "$STORAGE_FILE.part"
mv "$STORAGE_FILE.part" "$STORAGE_FILE"

echo "[$(date '+%F %T')] ▶ Eliminando respaldos con más de $RETENTION_DAYS días"
find "$BACKUP_DIR" -maxdepth 1 -type f -name 'abogadox-*' -mtime +"$RETENTION_DAYS" -delete
find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.part' -delete

echo "[$(date '+%F %T')] ✅ Respaldo terminado ($(du -h "$DB_FILE" | cut -f1) BD, $(du -h "$STORAGE_FILE" | cut -f1) archivos)"
