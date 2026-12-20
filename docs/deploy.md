# Abogadox — Despliegue en producción (VPS Contabo + Cloudflare)

> **Destino:** `https://abogadox.sureon.mx` (subdominio de `sureon.mx`), en el mismo VPS donde ya corre **sureon**.
> Si eliges otro subdominio, reemplaza `abogadox.sureon.mx` en: `Caddyfile`, `APP_URL` del `.env` y el registro DNS.

---

## Índice

1. [Arquitectura y qué cambia en el VPS](#1-arquitectura-y-qué-cambia-en-el-vps)
2. [Datos que necesitas a la mano](#2-datos-que-necesitas-a-la-mano)
3. [Cloudflare: crear el subdominio](#3-cloudflare-crear-el-subdominio)
4. [VPS: preparación (una sola vez)](#4-vps-preparación-una-sola-vez)
5. [Repositorio y llave de despliegue](#5-repositorio-y-llave-de-despliegue)
6. [Clonar y configurar el `.env`](#6-clonar-y-configurar-el-env)
7. [Primer despliegue de abogadox](#7-primer-despliegue-de-abogadox)
8. [Migrar Caddy de sureon a un "edge" compartido (una sola vez)](#8-migrar-caddy-de-sureon-a-un-edge-compartido-una-sola-vez)
9. [Verificación](#9-verificación)
10. [Respaldos](#10-respaldos)
11. [Despliegues siguientes](#11-despliegues-siguientes)
12. [Comandos del día a día](#12-comandos-del-día-a-día)
13. [Solución de problemas](#13-solución-de-problemas)
14. [Rollback](#14-rollback)

---

## 1. Arquitectura y qué cambia en el VPS

### Hoy

```
Cloudflare (sureon.mx) ─► VPS :80/:443 ─► [ caddy  ]  ← vive DENTRO del compose de sureon
                                          [ app    ]  sureon (8080)
                                          [ db     ]
```

El Caddy de sureon **ocupa los puertos 80/443**. Un segundo proyecto no puede publicar esos mismos puertos,
así que el Caddyfile no es lo único que cambia: hace falta **un solo Caddy para todo el VPS**.

### Después

```
                      ┌──────────────── red Docker "edge" (compartida) ────────────────┐
Cloudflare            │                                                               │
 sureon.mx ──────┐    │                    ┌─► sureon-app:8080   (stack de sureon)    │
                 ├─► VPS :80/:443 ─► [ Caddy "edge" ]                                  │
 abogadox.sureon.mx ┘ │                    └─► abogadox-web:80  (stack abogadox-prod) │
                      └───────────────────────────────────────────────────────────────┘

Stack abogadox-prod (red interna, sin puertos públicos):
  web (Nginx: estáticos + /storage) ─► app (PHP-FPM 8.3) ─► db (MySQL 8.4, volumen db_data)
                                       queue · scheduler
```

| Pieza | Dónde vive | Notas |
|---|---|---|
| **Caddy "edge"** | `docker-compose.edge.yml` + `Caddyfile` (en este repo) | Proyecto Compose independiente llamado `edge`. Bajar/reiniciar abogadox o sureon **no** lo afecta. HTTPS automático (Let's Encrypt). |
| **web** | Imagen `abogadox/web` (Nginx) | Sirve `public/` (incluye `build/` de Vite, compilado dentro de la imagen) y `/storage`. |
| **app / queue / scheduler** | Imagen `abogadox/app` | Mismo código; cada contenedor regenera las cachés de Laravel al arrancar. |
| **db** | `mysql:8.4` | Volumen `db_data`. Solo escucha en la red interna y en `127.0.0.1:33061` del VPS (para túnel SSH). |
| **storage** | Volumen `storage` | Archivos subidos, logs. Lo comparten app (rw) y web (ro). |

---

## 2. Datos que necesitas a la mano

| Dato | Ejemplo |
|---|---|
| IP pública del VPS | `203.0.113.10` |
| Usuario SSH del VPS | `deploy` (o el que uses hoy para sureon) |
| Subdominio | `abogadox.sureon.mx` |
| Correo para Let's Encrypt | el tuyo (va en el `Caddyfile`) |
| URL del repo Git | `git@github.com:TU_USUARIO/abogadox.git` |
| Carpeta de sureon en el VPS | `~/apps/lonas-del-sureste` (según su `backup.sh`) |

> ⚠️ Este proyecto **todavía no es un repositorio Git**. El despliegue usa `git pull`, así que primero:
> ```bash
> cd ~/projects/abogadox
> git init -b main && git add . && git commit -m "Proyecto inicial con Docker"
> git remote add origin git@github.com:TU_USUARIO/abogadox.git   # repo PRIVADO
> git push -u origin main
> ```
> `.env` está en `.gitignore`: nunca se sube.

---

## 3. Cloudflare: crear el subdominio

1. Cloudflare → selecciona **sureon.mx** → **DNS → Records → Add record**:

   | Type | Name | IPv4 address | Proxy status | TTL |
   |---|---|---|---|---|
   | `A` | `abogadox` | IP del VPS | **DNS only (nube gris)** al inicio | Auto |

2. **¿Nube gris o naranja?** Usa la **misma** configuración que ya tiene `sureon.mx`:
   - Mira en **SSL/TLS → Overview** el modo de cifrado. Si usas la nube naranja (proxy), debe ser
     **Full (strict)**. ⚠️ Con **Flexible** obtendrás `ERR_TOO_MANY_REDIRECTS`.
   - Recomendación: crea el registro en **gris**, despliega, confirma que Caddy obtuvo el certificado
     (sección 9) y después, si quieres CDN/protección de Cloudflare, cámbialo a **naranja**.
   - El certificado gratuito de Cloudflare (*Universal SSL*) ya cubre `*.sureon.mx`, así que `abogadox.sureon.mx`
     funciona con el proxy sin configurar nada más.
3. Verifica la propagación (desde WSL o el VPS):

   ```bash
   dig +short abogadox.sureon.mx
   ```

   **Esperado:** la IP del VPS (en gris) o IPs de Cloudflare (en naranja).

---

## 4. VPS: preparación (una sola vez)

> Si sureon ya corre con Docker en el VPS, la mayoría de esto ya está hecho: solo **verifica**.

```bash
ssh deploy@IP_DEL_VPS

docker --version && docker compose version     # Docker Engine + Compose v2
groups | grep -q docker && echo "OK: usuario en grupo docker"
free -h                                         # RAM libre: el nuevo MySQL usa ~400–500 MB
df -h /                                         # espacio en disco
```

Si falta algo:

```bash
# Docker (oficial)
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER && newgrp docker

# Firewall: solo SSH, HTTP y HTTPS
sudo apt install -y ufw make git
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp      # HTTP/3
sudo ufw enable
```

> 🔐 Docker publica puertos saltándose `ufw`. Por eso ningún servicio de abogadox publica puertos a internet:
> solo Caddy (80/443) y MySQL **únicamente en `127.0.0.1`**.

> 💡 Si el VPS tiene poca RAM (≤ 4 GB) y no tiene swap: `sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile && echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab`

---

## 5. Repositorio y llave de despliegue

Una llave SSH de **solo lectura**, exclusiva para este repo:

```bash
ssh-keygen -t ed25519 -C "vps-abogadox" -f ~/.ssh/abogadox_deploy -N ""
cat ~/.ssh/abogadox_deploy.pub
```

GitHub → repo **abogadox** → *Settings → Deploy keys → Add deploy key* → pega la llave (sin marcar *write access*).

```bash
cat >> ~/.ssh/config <<'EOF'

Host github-abogadox
    HostName github.com
    User git
    IdentityFile ~/.ssh/abogadox_deploy
    IdentitiesOnly yes
EOF

ssh -T github-abogadox
```

**Esperado:** `Hi TU_USUARIO/abogadox! You've successfully authenticated...`

---

## 6. Clonar y configurar el `.env`

```bash
mkdir -p ~/apps && cd ~/apps
git clone github-abogadox:TU_USUARIO/abogadox.git abogadox
cd abogadox

cp .env.production.example .env
```

Genera los secretos y el UID/GID de una sola vez:

```bash
sed -i \
  -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
  -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" \
  -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(openssl rand -hex 24)|" \
  -e "s|^DOCKER_UID=.*|DOCKER_UID=$(id -u)|" \
  -e "s|^DOCKER_GID=.*|DOCKER_GID=$(id -g)|" \
  .env
chmod 600 .env
nano .env     # revisa APP_URL, MAIL_*, etc.
```

| Variable | Valor |
|---|---|
| `APP_URL` | `https://abogadox.sureon.mx` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `DB_HOST` | `db` (el contenedor; **no** cambiar) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | generadas arriba. ⚠️ Sin `$`: Docker Compose lo interpreta. |
| `SESSION_DOMAIN` | `null` → las cookies son solo de `abogadox.sureon.mx` (no se mezclan con sureon). |

> 🔐 **Guarda una copia de `.env` fuera del VPS** (gestor de contraseñas). Sin `APP_KEY` no se pueden
> descifrar datos cifrados ni sesiones; sin `DB_ROOT_PASSWORD` no podrás respaldar.

### ¿Quién crea la BD y el usuario en producción?

**No hay que crear nada a mano.** La imagen oficial `mysql:8.4`, la primera vez que arranca con el volumen
`db_data` vacío, lee estas variables (el compose las toma de tu `.env`) y crea todo:

| Variable en `.env` | Se pasa al contenedor `db` como | Qué crea MySQL |
|---|---|---|
| `DB_ROOT_PASSWORD` | `MYSQL_ROOT_PASSWORD` | La contraseña de `root` (solo para respaldos y administración). |
| `DB_DATABASE` | `MYSQL_DATABASE` | La BD `abogadox` (utf8mb4, ver `docker/mysql/my.cnf`). |
| `DB_USERNAME` / `DB_PASSWORD` | `MYSQL_USER` / `MYSQL_PASSWORD` | El usuario `abogadox`@`%` con **todos los privilegios sobre esa BD** (y solo sobre esa). |

Después, `deploy.sh` corre `php artisan migrate --force` y crea las tablas. La app se conecta con el usuario
`abogadox`, no con `root`.

> ⚠️ En producción **no** pongas `DB_USERNAME=root`: la imagen de MySQL se niega a arrancar
> (`MYSQL_USER` es para un usuario normal) y además no es seguro. `root` en local (sin contraseña) y un usuario
> propio en producción es justo la configuración prevista: cada entorno tiene su propio `.env`.

> ⚠️ Todo esto ocurre **solo la primera vez**, cuando el volumen `db_data` está vacío. En los deploys siguientes
> MySQL ignora esas variables y conserva los datos. Por eso, si después cambias `DB_PASSWORD` en el `.env`,
> también tienes que cambiarla dentro de MySQL:
> `make prod-db-shell` → `ALTER USER 'abogadox'@'%' IDENTIFIED BY 'nueva';` y luego `make prod-restart`.

---

## 7. Primer despliegue de abogadox

```bash
cd ~/apps/abogadox
chmod +x deploy.sh backup.sh     # por si Git no conservó los permisos
./deploy.sh                      # o: make prod-deploy
```

Qué hace `deploy.sh`:

| Paso | Acción |
|---|---|
| 1 | Crea la red `edge` si no existe. |
| 2 | Respaldo de la BD con `backup.sh` (en el primer deploy se omite: aún no hay BD). |
| 3 | `git pull --ff-only` de `main` (otra rama: `BRANCH=develop ./deploy.sh`). |
| 4 | `docker compose build`: instala dependencias y **compila Vite dentro de la imagen**. |
| 5 | `up -d --wait`: recrea contenedores y espera a que MySQL esté *healthy*. |
| 6 | `php artisan migrate --force`. |
| 7 | Reinicia `queue` y `scheduler` y borra imágenes viejas. |

**Esperado al final:**

```
NAME                           SERVICE     STATUS
abogadox-prod-app-1            app         Up
abogadox-prod-db-1             db          Up (healthy)
abogadox-prod-queue-1          queue       Up
abogadox-prod-scheduler-1      scheduler   Up
abogadox-prod-web-1            web         Up

✅ Despliegue terminado — abc1234 Mensaje del último commit
```

Prueba interna (antes de tocar Caddy):

```bash
docker run --rm --network edge curlimages/curl -s -o /dev/null -w "%{http_code}\n" http://abogadox-web/up
```

**Esperado:** `200`.

Crear el primer usuario (si aplica):

```bash
make prod-artisan CMD="tinker"
```

---

## 8. Migrar Caddy de sureon a un "edge" compartido (una sola vez)

Objetivo: sacar el Caddy del compose de sureon y usar el Caddy de `docker-compose.edge.yml`, que atiende
**ambos** dominios. Corte estimado de sureon: unos segundos.

### 8.1 Respaldar la configuración actual de sureon

```bash
cd ~/apps/lonas-del-sureste
cp docker-compose.prod.yml docker-compose.prod.yml.bak
cp Caddyfile Caddyfile.bak
docker compose -f docker-compose.prod.yml ps      # anota cómo está hoy
```

### 8.2 Editar `docker-compose.prod.yml` de sureon

1. **Elimina** el servicio `caddy` completo (y, en `volumes:`, `caddy_data` y `caddy_config`).
2. Conecta el servicio `app` a la red `edge` con el alias `sureon-app`:

```yaml
services:
  app:
    # ... (todo lo que ya tiene)
    networks:
      internal:
      edge:
        aliases:
          - sureon-app      # el Caddyfile del edge apunta a sureon-app:8080

  # ... queue y db se quedan igual (solo en "internal")

networks:
  internal:
  edge:
    external: true
```

> ¿Por qué un alias? Ambos proyectos tienen un servicio llamado `app`. En la red compartida, Caddy
> necesita nombres **únicos**: `sureon-app` y `abogadox-web`.

Valida:

```bash
docker compose -f docker-compose.prod.yml config -q && echo OK
```

### 8.3 Ajustar el `Caddyfile` del edge (en abogadox)

```bash
cd ~/apps/abogadox
nano Caddyfile
```

- Cambia `email tu-correo-real@ejemplo.com` por tu correo.
- Confirma que los bloques `sureon.mx` / `www.sureon.mx` coinciden con el Caddyfile actual de sureon
  (si sureon tenía headers u otras directivas, cópialas aquí).

> 💡 Recomendado: haz estos cambios en tu equipo, commit y `git pull` en el VPS, para que el Caddyfile quede versionado.

### 8.4 (Opcional) Reusar los certificados actuales

Evita volver a pedir certificados a Let's Encrypt (no es obligatorio; Caddy los obtiene solo en segundos):

```bash
docker volume ls | grep caddy_data        # p. ej. lonas-del-sureste_caddy_data
docker volume create edge_caddy_data
docker run --rm -v lonas-del-sureste_caddy_data:/from:ro -v edge_caddy_data:/to alpine cp -a /from/. /to/
```

### 8.5 Hacer el cambio (aquí ocurre el corte de segundos)

```bash
# 1) sureon: quitar su Caddy (orphan) y recrear app dentro de la red edge
cd ~/apps/lonas-del-sureste
docker compose -f docker-compose.prod.yml up -d --remove-orphans

# 2) abogadox: levantar el Caddy edge (toma los puertos 80/443)
cd ~/apps/abogadox
make edge-up            # = docker network create edge (si falta) + docker compose -f docker-compose.edge.yml up -d
make edge-logs          # verás "certificate obtained successfully" para cada dominio
```

### 8.6 Agregar más proyectos en el futuro

1. Conecta el servicio web del nuevo proyecto a la red `edge` con un alias único.
2. Agrega su bloque al `Caddyfile`.
3. `make edge-validate && make edge-reload` (sin cortar conexiones).

> **Alternativa rápida (no recomendada a largo plazo):** dejar el Caddy dentro de sureon, conectarlo a la red
> `edge` y agregar ahí el bloque de `abogadox.sureon.mx`. Funciona, pero el ruteo de abogadox quedaría
> dependiendo del repo y de los reinicios de sureon.

---

## 9. Verificación

```bash
curl -I https://abogadox.sureon.mx            # HTTP/2 200 (o 302 a /login)
curl -I https://sureon.mx                     # sureon sigue funcionando
curl -s https://abogadox.sureon.mx/up         # 200 + página de salud
make prod-ps
make prod-artisan CMD="about"                 # Environment: production, Debug: OFF, cachés: CACHED
make prod-artisan CMD="db:show"               # MySQL 8.4, BD abogadox
make prod-logs S=app                          # sin errores
```

En el navegador: abre `https://abogadox.sureon.mx`, inicia sesión y revisa en DevTools que los assets
(`/build/assets/*.js`) carguen sin errores de *mixed content*.

Si todo está bien y quieres proxy de Cloudflare: cambia el registro `abogadox` a **naranja** (SSL/TLS: **Full (strict)**).

---

## 10. Respaldos

`backup.sh` genera en `~/backups/abogadox/`:

- `abogadox-db-AAAA-MM-DD_HHMMSS.sql.gz` → `mysqldump` (transacción consistente, rutinas, triggers, eventos), verificado con `gzip -t`.
- `abogadox-storage-AAAA-MM-DD_HHMMSS.tar.gz` → archivos subidos (`storage/app`).
- Elimina los de más de **14 días** (`RETENTION_DAYS=30 ./backup.sh` para cambiarlo).

```bash
make prod-backup       # respaldo manual
make prod-backups      # listar
```

**Automatizar (cron diario 03:30):**

```bash
crontab -e
```

```cron
30 3 * * * cd $HOME/apps/abogadox && ./backup.sh >> $HOME/backups/abogadox/backup.log 2>&1
```

**Restaurar la BD** (⚠️ sobrescribe la de producción; pide confirmación):

```bash
make prod-restore FILE=~/backups/abogadox/abogadox-db-2026-12-20_033000.sql.gz
```

**Restaurar archivos subidos:**

```bash
docker compose -f docker-compose.prod.yml exec -T app \
  tar -xzf - -C /var/www/html/storage < ~/backups/abogadox/abogadox-storage-XXXX.tar.gz
```

> ⚠️ Los respaldos viven en el mismo VPS: si el VPS se pierde, se pierden con él. Pendiente definir una copia
> externa (rclone a S3/Backblaze/Google Drive, o `rsync` a otro servidor).

> 🚨 **Nunca** ejecutes `docker compose -f docker-compose.prod.yml down -v`: `-v` borra los volúmenes
> `db_data` (la BD) y `storage` (archivos subidos).

---

## 11. Despliegues siguientes

En tu equipo:

```bash
git add . && git commit -m "..." && git push origin main
```

En el VPS:

```bash
ssh deploy@IP_DEL_VPS
cd ~/apps/abogadox && make prod-deploy
```

Variantes:

```bash
SKIP_BACKUP=1 ./deploy.sh        # sin respaldo previo
BRANCH=develop ./deploy.sh       # otra rama
```

Si **solo** cambiaste el `.env` (sin código nuevo):

```bash
make prod-restart                # recrea app/queue/scheduler/web y regenera cachés
```

Si cambiaste el `Caddyfile`:

```bash
git pull && make edge-validate && make edge-reload
```

---

## 12. Comandos del día a día

| Acción | Make | Docker Compose |
|---|---|---|
| Deploy completo | `make prod-deploy` | `./deploy.sh` |
| Estado | `make prod-ps` | `docker compose -f docker-compose.prod.yml ps` |
| Logs (todos / uno) | `make prod-logs` / `make prod-logs S=queue` | `docker compose -f docker-compose.prod.yml logs -f queue` |
| Artisan | `make prod-artisan CMD="about"` | `docker compose -f docker-compose.prod.yml exec app php artisan about` |
| Migraciones | `make prod-migrate` | `... exec -T app php artisan migrate --force` |
| Shell | `make prod-shell` | `... exec app sh` |
| Consola MySQL | `make prod-db-shell` | `... exec db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot abogadox'` |
| Recrear tras cambiar `.env` | `make prod-restart` | `... up -d --force-recreate app queue scheduler web` |
| Detener (conserva datos) | `make prod-down` | `... down` |
| Levantar | `make prod-up` | `... up -d --wait` |
| Respaldo / restaurar | `make prod-backup` / `make prod-restore FILE=...` | `./backup.sh` |
| Caddy: logs / recargar | `make edge-logs` / `make edge-reload` | `docker compose -f docker-compose.edge.yml ...` |

**Conectarte a MySQL desde tu equipo** (TablePlus, Workbench, DBeaver) con túnel SSH:

```bash
ssh -N -L 3307:127.0.0.1:33061 deploy@IP_DEL_VPS
# Luego conecta a 127.0.0.1:3307 con DB_USERNAME / DB_PASSWORD del .env de producción
```

---

## 13. Solución de problemas

| Síntoma | Causa / solución |
|---|---|
| `502 Bad Gateway` en abogadox | `web` no está corriendo o no está en la red `edge`. `make prod-ps`; `docker network inspect edge` debe listar `abogadox-prod-web-1`. |
| `502` en sureon tras la migración | Falta `edge` + alias `sureon-app` en el `app` de sureon, o el puerto no es `8080`. Revisa 8.2. |
| `Bind for 0.0.0.0:80 failed: port is already allocated` al hacer `make edge-up` | El Caddy viejo de sureon sigue corriendo: `docker ps | grep caddy` y repite 8.5 paso 1. |
| `ERR_TOO_MANY_REDIRECTS` | Cloudflare en modo **Flexible**. Cámbialo a **Full (strict)**. |
| Caddy no obtiene certificado | El DNS aún no apunta al VPS (`dig`), puertos 80/443 cerrados en `ufw`/Contabo, o proxy naranja + "Always Use HTTPS" durante la primera emisión: ponlo en gris, espera el certificado y vuelve a naranja. |
| Links/assets con `http://` (mixed content) | `APP_URL` debe ser `https://...`. Laravel confía en los proxies (`bootstrap/app.php`); luego `make prod-restart`. |
| `419 Page Expired` al iniciar sesión | `SESSION_DOMAIN`/`APP_URL` incorrectos o `SESSION_SECURE_COOKIE=true` accediendo por `http`. |
| Cambié el `.env` y no se refleja | Las cachés de config se generan al arrancar: `make prod-restart`. |
| `SQLSTATE[HY000] [1045] Access denied` | Cambiaste `DB_PASSWORD` después de crear el volumen (ver nota en sección 6). |
| `deploy.sh` falla en `git pull --ff-only` | Hay cambios locales en el VPS: `git status`; no edites código en el servidor. |
| El build se queda sin memoria (`Killed`) | Agrega swap (sección 4). |
| Disco lleno | `docker system df`; `docker image prune -a` (las imágenes en uso no se borran); revisa `~/backups`. |
| El scheduler no ejecuta tareas | `make prod-logs S=scheduler`; las tareas se definen en `routes/console.php`. |

---

## 14. Rollback

**Código** (volver al commit anterior):

```bash
cd ~/apps/abogadox
git log --oneline -5
git checkout <commit-bueno>
make prod-build && make prod-up
```

**Si el deploy fallido corrió migraciones**, restaura el respaldo que `deploy.sh` hizo justo antes:

```bash
make prod-backups
make prod-restore FILE=~/backups/abogadox/abogadox-db-<el-más-reciente>.sql.gz
```

Para volver a la rama normal después: `git checkout main` y el siguiente `./deploy.sh`.
