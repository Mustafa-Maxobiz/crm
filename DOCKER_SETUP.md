# MaxoBiz CRM — Docker Compose

## Architecture

PHP 8.3-FPM application, Nginx, Laravel Reverb, MySQL 8.0, Redis, a Redis queue
worker, and Laravel's scheduler run as separate services. Nginx proxies the
browser WebSocket path /app/ on the same origin as HTTP; the signed Reverb
server API /apps/ stays internal. Only Nginx is published, on loopback.
The current host CRM, host MySQL, host Redis, and host .env are not used.

## Local start

Prerequisites: Docker Engine, Docker Compose v2+, Python 3, sufficient disk
space (allow at least 10 GB for images, build cache, and data).

From the repository root:

    ./docker/crm init-env
    ./docker/crm up -d --build

The wrapper is equivalent to:

    docker compose --project-name crm-docker --env-file .env.docker -f compose.yaml up -d --build

Open http://127.0.0.1:8880/admin/login. The first run bootstraps a **new, empty**
Docker database with the existing baseline seeders and CRM-specific migrations.
The generated administrator email and password are stored in the ignored
mode-600 .env.docker file; inspect it privately on your machine. Do not commit
it, paste it into chat, or regenerate it for an existing installation.

The Docker init service exits successfully after migrations. Subsequent starts
only check for pending migrations. Never run the upstream destructive installers,
migrate:fresh, db:wipe, or destructive seeders on a persisted database.

    ./docker/crm ps -a
    ./docker/crm logs -f web app reverb worker scheduler
    ./docker/crm exec app php artisan migrate:status
    ./docker/crm exec app php artisan schedule:list
    ./docker/crm down

Stop/down retains the MySQL, Redis and storage volumes. Do not use down -v
unless deliberately deleting this particular Docker installation. For a failed
fresh bootstrap, inspect init logs first; initialization refuses to seed a
non-empty database without its own persistent marker. Do not delete any existing
database/storage to recover from an incomplete install. Repair the new
installation explicitly after verifying the affected volumes.

When changing code, rebuild/recreate the containers with the startup command.
Production dependencies and frontend assets are rebuilt from composer.lock and
the Admin package-lock.json. Host node_modules, vendor, and .env are excluded.
The app container runs as the non-root www-data user.

## Verification

With the isolated stack running and host Admin Node dependencies installed:

    node docker/smoke.cjs

This verifies Nginx/PHP-FPM login, Redis-backed sessions/cache/queue, a real
private WebSocket event through Nginx, CSRF and cross-user access checks,
LGE Jobs to Developer assignment notifications, and a Won salary/currency
transition. The test creates and removes only synthetic fixtures in crm_docker.
The standard application regression suite remains independently available:

    tests/Integration/run.sh --do-not-cache-result

The latter targets the pre-existing restricted integration DB, not the Docker
database. Do not run the legacy hard-coded PHPUnit configuration on live data.

## Data and secrets

Named volumes: crm-docker_mysql_data, crm-docker_redis_data,
crm-docker_crm_storage. Preserve all three plus .env.docker; keep database dumps
encrypted and access-restricted. Redis holds sessions/queues/cache, not CRM
records. Back up storage and MySQL regularly. The app uses an array mailer and
blank external integration credentials by default to avoid sending real email
or importing live integration data during evaluation.

This installation does not contain the existing CRM's users, leads, uploads,
custom role assignments, or integration settings. A production cutover needs a
separate reviewed backup/restore plan: preserve the original application
encryption key, import a verified database backup into a dedicated target,
restore storage, verify exact schema and permissions, configure integration
secrets, and only then enable scheduler/worker on the new data. Never run two
schedulers against the same live database. No production DB is exposed to the
Docker network by default.

## HTTPS and WSS deployment

The online CRM currently remains separate. For deployment, use a reverse proxy
with a valid certificate in front of Nginx. It must forward both HTTP requests
and WebSocket Upgrade/Connection headers on /app/. Set the external URL,
WebSocket host, port 443, scheme https, exact origin hostname(s), and secure
cookies in the private .env.docker. Review trusted-proxy configuration before
public exposure. Keep internal Reverb host reverb:8080 (plain HTTP private
network) and MySQL/Redis unexposed. Do not expose the signed broadcast API or
Reverb directly. APP_DEBUG is false in Compose. TLS certificates, public DNS,
backups, resource limits, retention and monitoring are deployment-specific and
not automatically configured here.

The stack is for an isolated local deployment/evaluation until cutover review.
