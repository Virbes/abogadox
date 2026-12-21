# Abogadox — Levantar el proyecto en localhost

> **Stack:** Laravel 13 · PHP 8.3 · Inertia + TypeScript · Vite · Docker (WSL2) · MySQL de WAMP/XAMPP en Windows.

---

## 1. Cómo está armado

```
Navegador (Windows)
  ├─► http://localhost:8000 ──► [ contenedor app: php artisan serve ] ─┐
  └─► http://localhost:5173 ──► [ contenedor app: Vite (HMR)       ]  ├─ un solo contenedor
                                [ contenedor app: queue:listen     ] ─┘   (composer run dev)
                                          │
                                          └─ host.docker.internal:3306 ──► MySQL de WAMP/XAMPP (Windows)
```

- **Un solo contenedor** (`app`) con PHP 8.3 + Node 24 + Composer. Corre `composer run dev` → `php artisan dev`
  (servidor, cola y Vite al mismo tiempo).
- El código se monta en vivo (`.:/var/www/html`): editas en tu editor y los cambios se ven al instante.
- **La BD NO está en Docker**: es el MySQL instalado nativamente en Windows (WAMP/XAMPP).
  `host.docker.internal` es "tu Windows" visto desde el contenedor.

| Archivo | Para qué sirve |
|---|---|
| `Dockerfile` | Imagen multi-etapa: `dev` (local), `prod`, `web` (Nginx) y `frontend` (build de Vite). |
| `docker-compose.yml` | Entorno de **desarrollo** (este documento). |
| `docker-compose.prod.yml` | Producción (ver `docs/deploy.md`). |
| `docker/edge/abogadox.caddy` | Registro del sitio en el proxy del VPS (solo producción). |
| `docker/php/dev-entrypoint.sh` | Instala `vendor/` y `node_modules/` si faltan al arrancar. |
| `docker/php/php-common.ini` | Límites de PHP (memoria, uploads 50 MB, zona horaria). |
| `Makefile` | Atajos: `make help` lista todo. |

---

## 2. Requisitos

1. **Docker Desktop** con WSL2 y la integración activada para tu distro
   (Docker Desktop → *Settings → Resources → WSL integration*).
2. El proyecto **dentro de WSL** (`/home/virbes/projects/abogadox`), no en `C:\` ni `/mnt/c` (es mucho más rápido).
3. **WAMP o XAMPP** encendido en Windows.
4. `make` en WSL (`sudo apt install make` si no lo tienes).

Verifica:

```bash
docker --version && docker compose version
make --version | head -1
```

---

## 3. Preparar MySQL en Windows (una sola vez)

### 3.1 ¿MySQL o MariaDB?

En phpMyAdmin (pestaña **SQL**) ejecuta:

```sql
SELECT VERSION();
```

| Resultado | Qué hacer |
|---|---|
| `8.x` / `9.x` (típico de **WAMP**) | Perfecto. Producción usa **MySQL 8.4**. Deja `DB_CONNECTION=mysql`. (Este equipo: MySQL 8.4.7.) |
| `10.x-MariaDB` / `11.x-MariaDB` (típico de **XAMPP**) | Cambia a `DB_CONNECTION=mariadb` en tu `.env`. Ojo: producción es MySQL 8.4; prueba las migraciones contra MySQL antes de desplegar (funciones JSON, collations `utf8mb4_0900_*`, etc.). Si puedes, usa WAMP con MySQL 8.4 para tener paridad. |

### 3.2 Crear la BD

En local se usa **`root` sin contraseña** (lo que traen WAMP/XAMPP), así que solo hay que crear la BD:

```sql
CREATE DATABASE abogadox CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

En `.env`:

```dotenv
DB_USERNAME=root
DB_PASSWORD=
```

> ⚠️ La conexión llega desde la red de Docker, no desde `localhost`, así que tiene que existir **`root@'%'`**
> (WAMP lo trae). Compruébalo con `SELECT user, host FROM mysql.user WHERE user = 'root';`.
> Si solo aparece `root@localhost`, créalo:
> `CREATE USER 'root'@'%' IDENTIFIED BY ''; GRANT ALL PRIVILEGES ON *.* TO 'root'@'%' WITH GRANT OPTION;`
>
> 🔐 `root` sin contraseña y accesible desde `'%'` está bien **solo** si el puerto 3306 no queda abierto a tu red:
> en el Firewall de Windows, no permitas 3306 desde fuera (o limítalo a tu propia máquina).

### 3.3 Permitir conexiones desde Docker

1. En `my.ini` (WAMP: menú → MySQL → `my.ini`; XAMPP: `C:\xampp\mysql\bin\my.ini`) verifica que **no** exista
   `skip-networking`, y que `bind-address` no sea `127.0.0.1` (usa `0.0.0.0` o elimínalo).
2. Reinicia MySQL desde el panel.
3. Si el contenedor no conecta (*timeout*), permite el puerto 3306 en el **Firewall de Windows** (solo red privada).

> ✅ Ya se comprobó que desde el contenedor `host.docker.internal:3306` es alcanzable en esta máquina.

---

## 4. Primer arranque

### Opción rápida (recomendada)

```bash
cd ~/projects/abogadox
make setup     # .env, UID/GID, build, composer install, npm install, APP_KEY, migraciones
make up        # levanta serve + queue + Vite en segundo plano
make logs      # ver la salida (Ctrl+C para salir de los logs; el contenedor sigue corriendo)
```

Abre **http://localhost:8000** 🎉

### Opción manual (lo mismo, paso a paso)

```bash
cp .env.example .env                       # si no existe
sed -i "s/^DOCKER_UID=.*/DOCKER_UID=$(id -u)/; s/^DOCKER_GID=.*/DOCKER_GID=$(id -g)/" .env

docker compose build
docker compose run --rm app composer install
docker compose run --rm app npm install
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan db:show      # ¿conecta al MySQL de Windows?
docker compose run --rm app php artisan migrate

docker compose up -d
docker compose logs -f
```

**Resultado esperado en los logs** (algo similar a):

```
server │ INFO  Server running on [http://0.0.0.0:8000].
vite   │ VITE+ v1.x  ready in ... ms
vite   │ ➜  Local:   http://localhost:5173/
queue  │ INFO  Processing jobs from the [default] queue.
```

---

## 5. Día a día

| Acción | Make | Docker Compose |
|---|---|---|
| Levantar | `make up` | `docker compose up -d` |
| Ver logs | `make logs` | `docker compose logs -f` |
| Detener | `make stop` / `make down` | `docker compose stop` / `down` |
| Shell en el contenedor | `make shell` | `docker compose exec app sh` |
| Artisan | `make artisan CMD="make:model Cliente -m"` | `docker compose exec app php artisan make:model Cliente -m` |
| Migrar | `make migrate` | `docker compose exec app php artisan migrate` |
| Reset BD local + seeders | `make fresh` | `docker compose exec app php artisan migrate:fresh --seed` |
| Composer | `make composer CMD="require paquete/x"` | `docker compose exec app composer require paquete/x` |
| npm | `make npm CMD="install paquete"` | `docker compose exec app npm install paquete` |
| Tests | `make test` | `docker compose exec app php artisan test` |
| Tinker | `make tinker` | `docker compose exec app php artisan tinker` |
| Probar conexión a BD | `make db-check` | `docker compose run --rm app php artisan db:show` |
| Reconstruir imagen | `make rebuild` | `docker compose up -d --build` |

> 💡 Ejecuta `composer`, `npm` y `artisan` **dentro** del contenedor (con `make` o `docker compose exec`), no con el PHP
> de WSL: tu WSL tiene PHP 8.5 y el proyecto apunta a **PHP 8.3**. `composer.json` fija `config.platform.php = 8.3.0`
> para que, aunque corras `composer update` fuera del contenedor, no se instalen paquetes que exijan PHP 8.4+.

> 💡 Versiona `composer.lock` **y** `package-lock.json`: el build de producción los usa para instalar exactamente las
> mismas versiones.

---

## 6. Solución de problemas

| Síntoma | Causa / solución |
|---|---|
| `SQLSTATE[HY000] [2002] Connection refused / timed out` | MySQL de Windows apagado, `bind-address = 127.0.0.1`, `skip-networking` o el firewall bloquea 3306 (ver 3.3). |
| `Host '172.x.x.x' is not allowed to connect` | Solo existe `root@localhost`. Crea `root@'%'` (ver 3.2). |
| `SQLSTATE[HY000] [1524] Plugin 'mysql_native_password' is not loaded` | Casi siempre significa que **el usuario no existe** (MySQL 8.4 responde así ante usuarios desconocidos): revisa `DB_USERNAME` y que exista `root@'%'` (ver 3.2). Si el usuario sí existe pero se creó con el plugin viejo, cámbialo al actual: `ALTER USER 'root'@'%' IDENTIFIED WITH caching_sha2_password BY '';` |
| `1071 Specified key was too long; max key length is 1000 bytes` | El servidor crea tablas **MyISAM** (WAMP trae `default-storage-engine=MyISAM`). El proyecto ya fuerza InnoDB (`DB_ENGINE` en `config/database.php`); si aparece, las tablas se crearon antes: `make fresh`. Opcional: en `my.ini` pon `default-storage-engine=InnoDB`. |
| `SQLSTATE[HY000] [1045] Access denied` | Usuario/contraseña de `.env` distintos a los de MySQL. |
| `Bind for 0.0.0.0:8000 failed: port is already allocated` | Otro proyecto usa el puerto. Cambia `APP_PORT` (y/o `VITE_PORT`) en `.env`, y `APP_URL` acorde. Si cambias `VITE_PORT`, cambia también `server.port` en `vite.config.ts`. |
| La página carga sin estilos / HMR no conecta | Revisa `make logs` (¿arrancó Vite?) y que `http://localhost:5173/@vite/client` responda. Si quedó un `public/hot` viejo, bórralo. |
| Los cambios no se detectan | Pasa si el proyecto está en `/mnt/c`. Muévelo a WSL o activa `usePolling: true` en `vite.config.ts`. |
| `✗ No existe .env` al arrancar | `cp .env.example .env` (o `make setup`). |
| Archivos con dueño `root` o `Permission denied` en `storage/` | `DOCKER_UID`/`DOCKER_GID` del `.env` no coinciden con `id -u` / `id -g`. Corrígelos y `make rebuild`. |
| `/bin/sh^M: bad interpreter` | Un `.sh` se guardó con CRLF. `.gitattributes` fuerza LF; conviértelo con `sed -i 's/\r$//' archivo.sh`. |
| Cambié `.env` y no se refleja | `make artisan CMD="optimize:clear"` y `make restart`. |
