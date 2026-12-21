# Abogadox — Despliegue en producción (VPS Contabo + Cloudflare)

> **Destino:** `https://abogadox.sureon.mx`, en un VPS que ya aloja otras aplicaciones con Docker.
> Si eliges otro subdominio, reemplaza `abogadox.sureon.mx` en: `docker/edge/abogadox.caddy`, `APP_URL` del `.env` y el registro DNS.
> **Esta app es independiente:** tiene su propio compose y su propia BD, y no toca a las demás aplicaciones del VPS.

---

## Índice

1. [Arquitectura](#1-arquitectura)
2. [Datos que necesitas a la mano](#2-datos-que-necesitas-a-la-mano)
3. [Requisito: proxy compartido y subdominio](#3-requisito-proxy-compartido-y-subdominio)
4. [VPS: preparación (una sola vez)](#4-vps-preparación-una-sola-vez)
5. [Repositorio y llave de despliegue](#5-repositorio-y-llave-de-despliegue)
6. [Clonar y configurar el `.env`](#6-clonar-y-configurar-el-env)
7. [Primer despliegue](#7-primer-despliegue)
8. [Publicar el sitio en el proxy](#8-publicar-el-sitio-en-el-proxy)
9. [Verificación](#9-verificación)
10. [Respaldos](#10-respaldos)
11. [Despliegues siguientes](#11-despliegues-siguientes)
12. [Comandos del día a día](#12-comandos-del-día-a-día)
13. [Solución de problemas](#13-solución-de-problemas)
14. [Rollback](#14-rollback)

---

## 1. Arquitectura

```
Cloudflare ─► VPS :80/:443 ─► [ proxy del VPS (Caddy) ] ─► abogadox-web:80
                                    red Docker "edge"          │
                                                               ▼
Stack "abogadox-prod" (red interna, sin puertos públicos):
  web (Nginx: estáticos + /storage) ─► app (PHP-FPM 8.3) ─► db (MySQL 8.4, volumen db_data)
                                       queue · scheduler
```

**Contrato con el proxy del VPS** (lo único que esta app necesita del exterior):

| Requisito | Valor en esta app |
|---|---|
| Red Docker compartida | `edge` (externa; `deploy.sh` la crea si no existe) |
| Servicio que recibe tráfico | `web`, con alias único `abogadox-web` (puerto 80) |
| Registro del sitio | `docker/edge/abogadox.caddy` → se copia a la carpeta `sites/` del proxy |
| Puertos públicos publicados por esta app | **ninguno** (el proxy es el único dueño de 80/443) |

| Pieza | Notas |
|---|---|
| **web** | Imagen `abogadox/web` (Nginx). Sirve `public/` (incluye `build/` de Vite, compilado en la imagen) y `/storage`. |
| **app / queue / scheduler** | Imagen `abogadox/app`; cada contenedor regenera las cachés de Laravel al arrancar. |
| **db** | `mysql:8.4`, volumen `db_data`. Solo en la red interna y en `127.0.0.1:33061` del VPS (túnel SSH). |
| **storage** | Volumen `storage`: archivos subidos y logs. app (rw) y web (ro). |

---

## 2. Datos que necesitas a la mano

| Dato | Ejemplo |
|---|---|
| IP pública del VPS | `203.0.113.10` |
| Usuario SSH del VPS | `deploy` |
| Subdominio | `abogadox.sureon.mx` |
| Carpeta del proxy compartido en el VPS | `~/edge` |
| URL del repo Git | `git@github.com:Virbes/abogadox.git` |

> `.env` está en `.gitignore`: nunca se sube. El repo es **privado**; el VPS lo lee con una llave de solo lectura (sección 5).

---

## 3. Requisito: proxy compartido y subdominio

### 3.1 El VPS debe tener el proxy compartido corriendo

```bash
docker ps --format '{{.Names}}' | grep -i caddy     # un único Caddy (p. ej. edge-caddy-1)
docker network inspect edge > /dev/null && echo "red edge OK"
ls ~/edge/sites                                     # carpeta donde cada app deja su archivo .caddy
```

Si **no** existe (VPS nuevo), crea uno mínimo una sola vez (lo comparten todas las apps del VPS):

```bash
docker network create edge
mkdir -p ~/edge/sites && cd ~/edge

printf '{\n    email TU_CORREO_REAL\n}\n\nimport /etc/caddy/sites/*.caddy\n' > Caddyfile

cat > docker-compose.yml <<'YAML'
name: edge
services:
  caddy:
    image: caddy:2
    restart: unless-stopped
    ports: ["80:80", "443:443", "443:443/udp"]
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - ./sites:/etc/caddy/sites:ro
      - caddy_data:/data
      - caddy_config:/config
    networks: [edge]
networks:
  edge:
    external: true
volumes:
  caddy_data:
  caddy_config:
YAML

docker compose up -d
```

> ⚠️ Si otro Caddy ya ocupa 80/443 **dentro del compose de otra aplicación**, este sitio no se puede publicar
> hasta que ese Caddy se migre a un proxy compartido. **No levantes un segundo Caddy**: los puertos chocan.

### 3.2 Cloudflare: crear el subdominio

Cloudflare → tu dominio → **DNS → Records → Add record**:

| Type | Name | IPv4 address | Proxy status | TTL |
|---|---|---|---|---|
| `A` | `abogadox` | IP del VPS | **DNS only (nube gris)** al inicio | Auto |

- Usa la **misma** configuración de proxy que ya tiene el dominio raíz. Con nube naranja, **SSL/TLS** debe estar en
  **Full (strict)**: con *Flexible* obtendrás `ERR_TOO_MANY_REDIRECTS`.
- Recomendado: crea el registro en **gris**, despliega, confirma que el proxy obtuvo el certificado (sección 9) y
  después cámbialo a **naranja** si quieres CDN/protección.
- El *Universal SSL* de Cloudflare cubre `*.sureon.mx`: el subdominio funciona con el proxy sin configurar nada más.

```bash
dig +short abogadox.sureon.mx     # gris: IP del VPS · naranja: IPs de Cloudflare
```

---

## 4. VPS: preparación (una sola vez)

> Si el VPS ya corre otras apps con Docker, la mayoría de esto está hecho: solo **verifica**.

```bash
ssh deploy@IP_DEL_VPS

docker --version && docker compose version     # Docker Engine + Compose v2
groups | grep -q docker && echo "OK: usuario en grupo docker"
free -h                                         # RAM libre: el MySQL de esta app usa ~400–500 MB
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

> 🔐 Docker publica puertos saltándose `ufw`. Por eso esta app no publica puertos a internet:
> MySQL solo escucha en `127.0.0.1`.

> 💡 Con poca RAM (≤ 4 GB) y sin swap: `sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile && echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab`

---

## 5. Repositorio y llave de despliegue

Una llave SSH de **solo lectura**, exclusiva para este repo:

```bash
ssh-keygen -t ed25519 -C "vps-abogadox" -f ~/.ssh/abogadox_deploy -N ""
cat ~/.ssh/abogadox_deploy.pub
```

GitHub → repo **abogadox** → *Settings → Deploy keys → Add deploy key* → pega la llave (sin marcar *write access*).

```bash
cat >> ~/.ssh/config <<'CFG'

Host github-abogadox
    HostName github.com
    User git
    IdentityFile ~/.ssh/abogadox_deploy
    IdentitiesOnly yes
CFG

ssh -T github-abogadox
```

**Esperado:** `Hi Virbes/abogadox! You've successfully authenticated...`

---

## 6. Clonar y configurar el `.env`

```bash
mkdir -p ~/apps && cd ~/apps
git clone github-abogadox:Virbes/abogadox.git abogadox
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
| `DB_DATABASE` / `DB_USERNAME` | `abogadox` / `abogadox` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | generadas arriba. ⚠️ Sin `$`: Docker Compose lo interpreta. |
| `SESSION_DOMAIN` | `null` → las cookies son solo de `abogadox.sureon.mx` (no se comparten con otros subdominios). |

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
> (`MYSQL_USER` es para un usuario normal) y además no es seguro. `root` en local y un usuario propio en
> producción es la configuración prevista: cada entorno tiene su propio `.env`.

> ⚠️ Esto ocurre **solo la primera vez**, con el volumen `db_data` vacío. En los deploys siguientes MySQL
> ignora esas variables y conserva los datos. Si después cambias `DB_PASSWORD` en el `.env`, también tienes que
> cambiarla dentro de MySQL: `make prod-db-shell` → `ALTER USER 'abogadox'@'%' IDENTIFIED BY 'nueva';` y luego `make prod-restart`.

---

## 7. Primer despliegue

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

Prueba interna (antes de publicar el sitio en el proxy):

```bash
docker run --rm --network edge curlimages/curl -s -o /dev/null -w "%{http_code}\n" http://abogadox-web/up
```

**Esperado:** `200`.

Crear el primer usuario (si aplica): `make prod-artisan CMD="tinker"`.

---

## 8. Publicar el sitio en el proxy

Con la app corriendo (sección 7) y el DNS apuntando al VPS:

```bash
cp ~/apps/abogadox/docker/edge/abogadox.caddy ~/edge/sites/abogadox.caddy

cd ~/edge
# 1) Validar sin tocar el proxy en marcha (debe decir: Valid configuration)
cd ~/edge
docker run --rm \
  -v "$PWD/Caddyfile":/etc/caddy/Caddyfile:ro \
  -v "$PWD/sites":/etc/caddy/sites:ro \
  caddy:2 caddy validate --config /etc/caddy/Caddyfile
# 2) Recargar sin cortar conexiones
docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile
# 3) Ver la emisión del certificado ("certificate obtained successfully")
docker compose logs -f --tail=50 caddy
```

- Solo se **agrega** el archivo de este sitio: no se edita nada de otras aplicaciones y el proxy **no se reinicia**.
- Si cambias `docker/edge/abogadox.caddy` en el repo, vuelve a copiarlo y a recargar.
- Para retirar el sitio: borra `~/edge/sites/abogadox.caddy` y recarga.

---

## 9. Verificación

```bash
curl -I https://abogadox.sureon.mx            # HTTP/2 200 (o 302 a /login)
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

Si **solo** cambiaste el `.env` (sin código nuevo): `make prod-restart` (recrea app/queue/scheduler/web y regenera cachés).

Si cambiaste `docker/edge/abogadox.caddy`: `git pull`, vuelve a copiarlo a `~/edge/sites/` y recarga el proxy (sección 8).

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

**Conectarte a MySQL desde tu equipo** (TablePlus, Workbench, DBeaver) con túnel SSH:

```bash
ssh -N -L 3307:127.0.0.1:33061 deploy@IP_DEL_VPS
# Luego conecta a 127.0.0.1:3307 con DB_USERNAME / DB_PASSWORD del .env de producción
```

---

## 13. Solución de problemas

| Síntoma | Causa / solución |
|---|---|
| `502 Bad Gateway` | `web` no está corriendo o no está en la red `edge` con alias `abogadox-web`. `make prod-ps`; `docker network inspect edge` debe listar `abogadox-prod-web-1`. |
| `network edge declared as external, but could not be found` | `docker network create edge` (o ejecuta `./deploy.sh`, que la crea). |
| El sitio no responde por HTTPS tras desplegar | Falta publicarlo en el proxy (sección 8) o recargarlo. |
| `ERR_TOO_MANY_REDIRECTS` | Cloudflare en modo **Flexible**. Cámbialo a **Full (strict)**. |
| El proxy no obtiene certificado | Mira sus logs (`docker compose logs caddy` en `~/edge`). Causas: DNS aún no apunta al VPS (`dig`), puertos 80/443 cerrados en `ufw`/Contabo, o proxy naranja + "Always Use HTTPS" durante la primera emisión: ponlo en gris, espera el certificado y vuelve a naranja. |
| Links/assets con `http://` (mixed content) | `APP_URL` debe ser `https://...`. Laravel confía en el proxy (`bootstrap/app.php`); luego `make prod-restart`. |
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

**Sacar el sitio del aire** sin tocar los datos: borra `~/edge/sites/abogadox.caddy`, recarga el proxy (sección 8) y `make prod-down`.
