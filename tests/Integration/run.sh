#!/usr/bin/env bash
set -euo pipefail

repo_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
credential_file="$repo_root/.env.integration.local"

if [[ ! -r "$credential_file" ]]; then
    printf '%s\n' "Missing $credential_file. It must contain the restricted integration DB credentials and be chmod 600." >&2
    exit 2
fi

set -a
# shellcheck disable=SC1090
. "$credential_file"
set +a

if [[ "${DB_DATABASE:-}" != "krayin_crm_integration_test" || "${DB_USERNAME:-}" != "crm_integration_test" || -z "${DB_PASSWORD:-}" ]]; then
    printf '%s\n' 'Integration credentials must target krayin_crm_integration_test with crm_integration_test.' >&2
    exit 2
fi

export APP_ENV=testing
export DB_CONNECTION=mysql
export DB_HOST=127.0.0.1
export DB_PORT=3306
export MAIL_MAILER=array
export CACHE_DRIVER=array
export QUEUE_CONNECTION=sync
export SESSION_DRIVER=array
export XDG_CONFIG_HOME="${XDG_CONFIG_HOME:-/tmp}"

cd "$repo_root"
exec ./vendor/bin/pest -c phpunit.integration.xml "$@"
