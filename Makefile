# Abogadox — atajos Docker
# Uso: make <target>   |   make help

.DEFAULT_GOAL := help
SHELL := /bin/bash

COMPOSE_DEV  := docker compose
COMPOSE_PROD := docker compose -f docker-compose.prod.yml
COMPOSE_EDGE := docker compose -f docker-compose.edge.yml

.PHONY: help \
	setup up down start stop build rebuild restart logs ps shell artisan composer npm \
	migrate fresh seed test tinker db-check storage-link \
	prod-up prod-down prod-build prod-restart prod-logs prod-ps prod-shell prod-artisan \
	prod-migrate prod-optimize prod-db-shell prod-deploy prod-backup prod-restore prod-backups \
	edge-network edge-up edge-down edge-reload edge-logs edge-validate

##@ Ayuda

help: ## Mostrar esta ayuda
	@awk 'BEGIN {FS = ":.*##"; printf "\nTargets:\n"} \
		/^[a-zA-Z0-9_-]+:.*?##/ { printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2 } \
		/^##@/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 5) }' $(MAKEFILE_LIST)
	@echo ""

##@ Desarrollo (docker-compose.yml — BD en WAMP/XAMPP de Windows)

setup: ## Primera vez: .env + build + dependencias + APP_KEY + migraciones
	@test -f .env || (cp .env.example .env && echo "→ .env creado desde .env.example")
	@sed -i "s/^DOCKER_UID=.*/DOCKER_UID=$$(id -u)/; s/^DOCKER_GID=.*/DOCKER_GID=$$(id -g)/" .env
	$(COMPOSE_DEV) build
	$(COMPOSE_DEV) run --rm app composer install --no-interaction
	$(COMPOSE_DEV) run --rm app npm install
	@grep -qE '^APP_KEY=base64:' .env || $(COMPOSE_DEV) run --rm app php artisan key:generate
	$(COMPOSE_DEV) run --rm app php artisan migrate
	@echo "✅ Listo. Ejecuta: make up  →  http://localhost:8000"

up: ## Levantar el entorno local (serve + queue + Vite)
	$(COMPOSE_DEV) up -d

start: ## Iniciar contenedores ya creados
	$(COMPOSE_DEV) start

stop: ## Detener contenedores (sin eliminarlos)
	$(COMPOSE_DEV) stop

down: ## Detener y eliminar contenedores
	$(COMPOSE_DEV) down

build: ## Construir la imagen de desarrollo
	$(COMPOSE_DEV) build

rebuild: ## Rebuild + up
	$(COMPOSE_DEV) up -d --build

restart: ## Reiniciar el contenedor app
	$(COMPOSE_DEV) restart

logs: ## Logs locales (sigue la salida)
	$(COMPOSE_DEV) logs -f

ps: ## Estado de contenedores locales
	$(COMPOSE_DEV) ps

shell: ## Shell en el contenedor app
	$(COMPOSE_DEV) exec app sh

artisan: ## Artisan (uso: make artisan CMD="make:model Cliente -m")
	$(COMPOSE_DEV) exec app php artisan $(CMD)

composer: ## Composer (uso: make composer CMD="require vendor/paquete")
	$(COMPOSE_DEV) exec app composer $(CMD)

npm: ## npm (uso: make npm CMD="install paquete")
	$(COMPOSE_DEV) exec app npm $(CMD)

migrate: ## php artisan migrate
	$(COMPOSE_DEV) exec app php artisan migrate

fresh: ## migrate:fresh --seed (⚠️ BORRA la BD local)
	$(COMPOSE_DEV) exec app php artisan migrate:fresh --seed

seed: ## php artisan db:seed
	$(COMPOSE_DEV) exec app php artisan db:seed

test: ## php artisan test
	$(COMPOSE_DEV) exec app php artisan test

tinker: ## php artisan tinker
	$(COMPOSE_DEV) exec app php artisan tinker

db-check: ## Verificar conexión al MySQL de Windows
	$(COMPOSE_DEV) run --rm app php artisan db:show

storage-link: ## php artisan storage:link (local)
	$(COMPOSE_DEV) exec app php artisan storage:link

##@ Producción (docker-compose.prod.yml)

prod-up: ## Levantar producción
	$(COMPOSE_PROD) up -d --wait

prod-down: ## Detener producción (conserva volúmenes: BD y storage)
	$(COMPOSE_PROD) down

prod-build: ## Construir imágenes de producción
	$(COMPOSE_PROD) build

prod-restart: ## Recrear servicios (relee .env y regenera cachés)
	$(COMPOSE_PROD) up -d --force-recreate --wait app queue scheduler web

prod-logs: ## Logs de producción (uso: make prod-logs S=app)
	$(COMPOSE_PROD) logs -f --tail=200 $(S)

prod-ps: ## Estado de contenedores de producción
	$(COMPOSE_PROD) ps

prod-shell: ## Shell en app (producción)
	$(COMPOSE_PROD) exec app sh

prod-artisan: ## Artisan en producción (uso: make prod-artisan CMD="about")
	$(COMPOSE_PROD) exec app php artisan $(CMD)

prod-migrate: ## Migraciones en producción
	$(COMPOSE_PROD) exec -T app php artisan migrate --force

prod-optimize: ## Limpiar y regenerar cachés de Laravel
	$(COMPOSE_PROD) exec -T app php artisan optimize:clear
	$(COMPOSE_PROD) exec -T app php artisan optimize

prod-db-shell: ## MySQL CLI de producción
	$(COMPOSE_PROD) exec db sh -c 'MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" mysql -uroot "$$MYSQL_DATABASE"'

prod-deploy: ## Deploy completo (respaldo + pull + build + up + migrate)
	./deploy.sh

prod-backup: ## Respaldo de BD + archivos (backup.sh)
	./backup.sh

prod-backups: ## Listar respaldos
	@ls -lh $${BACKUP_DIR:-$$HOME/backups/abogadox}

prod-restore: ## Restaurar BD (uso: make prod-restore FILE=~/backups/abogadox/abogadox-db-XXXX.sql.gz)
	@test -n "$(FILE)" || (echo "✗ Uso: make prod-restore FILE=ruta/al/respaldo.sql.gz"; exit 1)
	@test -f "$(FILE)" || (echo "✗ No existe $(FILE)"; exit 1)
	@read -p "⚠️  Esto SOBRESCRIBE la BD de producción con $(FILE). Escribe 'si' para continuar: " ok; [ "$$ok" = "si" ]
	gunzip -c "$(FILE)" | $(COMPOSE_PROD) exec -T db sh -c 'MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" mysql -uroot'
	@echo "✅ BD restaurada"

##@ Edge (Caddy único del VPS — docker-compose.edge.yml)

edge-network: ## Crear la red compartida "edge" (una sola vez)
	@docker network inspect edge > /dev/null 2>&1 && echo "red edge ya existe" || docker network create edge

edge-up: edge-network ## Levantar Caddy (80/443)
	$(COMPOSE_EDGE) up -d

edge-down: ## Detener Caddy (⚠️ deja sin web a TODOS los sitios del VPS)
	$(COMPOSE_EDGE) down

edge-validate: ## Validar sintaxis del Caddyfile
	$(COMPOSE_EDGE) exec caddy caddy validate --config /etc/caddy/Caddyfile

edge-reload: ## Recargar Caddyfile sin cortar conexiones
	$(COMPOSE_EDGE) exec caddy caddy reload --config /etc/caddy/Caddyfile

edge-logs: ## Logs de Caddy
	$(COMPOSE_EDGE) logs -f --tail=200
