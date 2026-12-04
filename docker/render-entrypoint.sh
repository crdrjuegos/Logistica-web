#!/bin/sh
# Arranque del WMS en Render (plan gratuito: no hay worker ni cron aparte, así que todo corre en este contenedor).
#   1) valida la configuración  2) migra la base  3) roles y administrador inicial (idempotente)
#   4) programador de tareas (conciliación nocturna)  5) servidor web en el puerto que Render indica
set -eu
cd /app

if [ -z "${APP_KEY:-}" ]; then
  echo "[wms] ERROR: falta APP_KEY. Genérela con: docker compose run --rm -T tools php artisan key:generate --show" >&2
  exit 1
fi
if [ -z "${DB_URL:-}" ] && [ -z "${DB_HOST:-}" ]; then
  echo "[wms] ERROR: falta DB_URL (o DB_HOST). En Render se toma de la base wms-db." >&2
  exit 1
fi

echo "[wms] Migrando la base de datos..."
php artisan migrate --force --no-interaction

echo "[wms] Roles, permisos y administrador inicial..."
php artisan db:seed --force --no-interaction

# Programador de tareas dentro del mismo contenedor; si se cae, se reinicia.
( while true; do php artisan schedule:work || true; sleep 5; done ) &

PORT="${PORT:-8000}"
echo "[wms] Sirviendo en el puerto ${PORT}"
exec frankenphp php-server --listen "0.0.0.0:${PORT}" --root /app/public
