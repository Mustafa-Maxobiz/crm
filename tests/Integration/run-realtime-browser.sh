#!/usr/bin/env bash
set -euo pipefail
unset CRM_DARK_MODE_BROWSER CRM_JOB_ID_BROWSER CRM_TEAM_PERFORMANCE_BROWSER
case "${1:-}" in
    --dark-mode) export CRM_DARK_MODE_BROWSER=1 ;;
    --job-id) export CRM_JOB_ID_BROWSER=1 ;;
    --team-performance) export CRM_TEAM_PERFORMANCE_BROWSER=1 ;;
    "") unset CRM_DARK_MODE_BROWSER ;;
    *) echo "Usage: $0 [--dark-mode|--job-id|--team-performance]" >&2; exit 2 ;;
esac
repo_root="$(cd -- "$(dirname -- "$0")/../.." && pwd)"
cd "$repo_root"
exec 9>/tmp/crm-realtime-browser.lock
flock -n 9 || { echo 'An isolated realtime browser run is already in progress.' >&2; exit 2; }
set -a; . .env.integration.local; set +a
[[ "$DB_DATABASE" = krayin_crm_integration_test && "$DB_USERNAME" = crm_integration_test && -n "$DB_PASSWORD" ]] || exit 2
if ss -ltn | grep -Eq ':(8877|8878) '; then echo 'Test ports 8877/8878 unavailable.' >&2; exit 2; fi
export APP_ENV=testing APP_DEBUG=false APP_TIMEZONE=Asia/Karachi DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 MAIL_MAILER=array CACHE_DRIVER=array QUEUE_CONNECTION=sync SESSION_DRIVER=file APP_URL=http://127.0.0.1:8877
export CRM_REALTIME_ENABLED=true BROADCAST_CONNECTION=reverb REVERB_HOST=127.0.0.1 REVERB_PORT=8878 REVERB_SCHEME=http REVERB_SERVER_HOST=127.0.0.1 REVERB_SERVER_PORT=8878 REVERB_ALLOWED_ORIGINS=127.0.0.1,localhost REVERB_CLIENT_HOST=127.0.0.1 REVERB_CLIENT_PORT=8878 REVERB_CLIENT_SCHEME=http
export REVERB_APP_ID=$(openssl rand -hex 12) REVERB_APP_KEY=$(openssl rand -hex 20) REVERB_APP_SECRET=$(openssl rand -hex 32)
temp="$(mktemp -d -t crm-realtime-browser-XXXXXXXX)"
export CRM_REALTIME_FIXTURE_PATH="$temp/fixture.json"
server=''; reverb=''
cleanup() {
    if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; fi
    if [[ -n "$reverb" ]]; then kill "$reverb" 2>/dev/null || true; fi
    if CRM_REALTIME_ENABLED=false php tests/Integration/realtime-browser-fixture.php cleanup; then
        rm -rf -- "$temp"
    else
        echo "Fixture cleanup failed; isolated fixture metadata retained at $temp" >&2
    fi
}
trap cleanup EXIT
CRM_REALTIME_ENABLED=false php tests/Integration/realtime-browser-fixture.php
php artisan reverb:start --host=127.0.0.1 --port=8878 >"$temp/reverb.log" 2>&1 & reverb=$!
(cd public && exec php -S 127.0.0.1:8877 -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >"$temp/http.log" 2>&1 & server=$!
sleep 2
if [[ "${CRM_DARK_MODE_BROWSER:-0}" == 1 ]]; then
    node tests/Integration/dark-mode-browser.cjs
elif [[ "${CRM_JOB_ID_BROWSER:-0}" == 1 ]]; then
    node tests/Integration/job-id-browser.cjs
elif [[ "${CRM_TEAM_PERFORMANCE_BROWSER:-0}" == 1 ]]; then
    node tests/Integration/team-performance-browser.cjs
else
    node tests/Integration/realtime-browser.cjs
fi
