#!/bin/sh
# Entrypoint de producción: lo usan app (php-fpm), queue y scheduler.
set -e

cd /var/www/html

# El volumen de storage puede estar vacío la primera vez: crear la estructura.
mkdir -p \
  storage/app/public \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs

if [ ! -f .env ]; then
  echo "✗ No se encontró /var/www/html/.env (se monta desde el host)." >&2
  exit 1
fi

# Cachés de config/rutas/vistas/eventos con el .env actual.
# Cada contenedor arranca con cachés frescas: tras cambiar el .env basta con recrearlos.
php artisan optimize --no-ansi > /dev/null || echo "⚠ php artisan optimize falló; se continúa sin caché" >&2

exec "$@"
