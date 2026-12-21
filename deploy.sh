#!/usr/bin/env bash
# Despliegue de abogadox en el VPS.
#   ./deploy.sh                 → respaldo + pull + build + up + migraciones
#   SKIP_BACKUP=1 ./deploy.sh   → sin respaldo previo
#   BRANCH=develop ./deploy.sh  → desplegar otra rama (por defecto: main)
set -euo pipefail

cd "$(dirname "$0")"

COMPOSE="docker compose -f docker-compose.prod.yml"
BRANCH="${BRANCH:-main}"

step() { echo; echo "▶ $*"; }

# Todo va dentro de main(): bash lo lee completo antes de ejecutarlo, así
# "git pull" puede actualizar este mismo archivo sin romper la ejecución.
main() {
  [ -f .env ] || { echo "✗ Falta .env (cp .env.production.example .env)"; exit 1; }
  grep -qE '^APP_KEY=base64:' .env || { echo "✗ APP_KEY vacío en .env (ver docs/deploy.md)"; exit 1; }

  step "1/7 Verificando red 'edge' compartida con el proxy..."
  docker network inspect edge > /dev/null 2>&1 || docker network create edge

  step "2/7 Respaldo previo de la BD..."
  if [ "${SKIP_BACKUP:-0}" = "1" ]; then
    echo "  (omitido por SKIP_BACKUP=1)"
  elif $COMPOSE ps --status running --services 2>/dev/null | grep -qx db; then
    ./backup.sh
  else
    echo "  (la BD aún no está corriendo: primer despliegue, nada que respaldar)"
  fi

  step "3/7 Actualizando código ($BRANCH)..."
  git fetch origin "$BRANCH"
  git checkout "$BRANCH"
  git pull --ff-only origin "$BRANCH"

  step "4/7 Construyendo imágenes (compila el frontend dentro del build)..."
  $COMPOSE build

  step "5/7 Levantando servicios (espera a que MySQL esté healthy)..."
  $COMPOSE up -d --wait --remove-orphans

  step "6/7 Migraciones..."
  $COMPOSE exec -T app php artisan migrate --force

  step "7/7 Reiniciando workers y limpiando imágenes viejas..."
  $COMPOSE restart queue scheduler
  docker image prune -f > /dev/null

  echo
  $COMPOSE ps
  echo
  echo "✅ Despliegue terminado — $(git log -1 --pretty='%h %s')"
}

main "$@"
