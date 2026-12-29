#!/bin/sh
set -eu
if [ ! -f /var/www/html/storage/.docker-bootstrap-complete ] || [ ! -f /var/www/html/storage/installed ]; then
    echo 'CRM Docker database initialization has not completed.' >&2
    exit 1
fi
exec docker-php-entrypoint "$@"
