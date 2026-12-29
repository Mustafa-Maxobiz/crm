# CRM realtime (Laravel Reverb / Echo)

## Local development
The current branch includes Reverb, Echo, Pusher JS and the admin npm lockfile.
No new database migration is needed for the realtime layer. Existing CRM feature
migrations and test credentials still apply. The ignored local .env has generated
Reverb credentials and binds the server to loopback. Never commit its keys or
copy its secret into JavaScript. A separate public app key is intentionally
provided to the authenticated frontend.

Start from the CRM root:
    
    composer install
    cd packages/Webkul/Admin && npm ci && npm run build && cd ../../..
    php artisan reverb:start --host=127.0.0.1 --port=8080

Run the existing Laravel HTTP server separately. The realtime client connects
from http://localhost or http://127.0.0.1 using the configured port. Sign in,
open the dashboard or bucket in another browser session, and modify an authorized
record. Reconnects reconcile data; on socket failure visible pages fall back to
polling (30 seconds), and the notification bell retains its shorter fallback.

## Secure remote deployment
The current public HTTPS/ngrok URL does NOT automatically expose a local
loopback WebSocket server. Do not expose a plaintext public WebSocket or
change the working HTTP tunnel. Configure a TLS reverse proxy/tunnel that
forwards the browser WebSocket path /app to Reverb's loopback port, allows
the exact CRM frontend hostname, and leaves the signed server publish API
(/apps) private whenever the topology permits. Configure the deployment's
REVERB_CLIENT_HOST, REVERB_CLIENT_PORT=443, REVERB_CLIENT_SCHEME=https and
REVERB_ALLOWED_ORIGINS (comma-separated hostnames, never wildcard).
Keep REVERB_HOST/PORT/SCHEME pointing to the server-side publish endpoint.
Use separate generated application credentials for each environment.
Run with APP_DEBUG=false on any publicly reachable CRM. Restart Reverb
and reload cached application config after changes. Configure Supervisor or
systemd in production for restart-on-failure; horizontal scaling requires
separate Redis and capacity planning. Existing scheduler still creates
reminders and notification history; Reverb does not replace that scheduler.

## Security and implementation
- POST /broadcasting/auth uses the user guard, active role validation,
  CSRF, request throttling and exact self-channel validation.
- Each private crm.user.* stream contains only scope ("workspace" or
  "inbox"), never lead identifiers, names, personal data, notification text
  or authorization-bearing URLs.
- Direct record participants, previous owners, assigned developers, same-role
  team leads and all-access administrators are candidate workspace recipients;
  inactive users are excluded. Team membership is evaluated independently of
  the modifying browser's active role. Notification-only signals target the
  actual recipient, not the team. The workspace signal is coarse: each view
  must retrieve authorized data through its existing permission-filtered API.
- Database transactions publish after commit. Rolled-back operations do not
  send signals. Broadcast failures cannot fail committed CRM writes;
  one failure bounds subsequent sends in the same request.
- Exact allowed origins, disabled client-triggered events, a small channel
  cap and Reverb rate limiting protect the transport. Do not rely on a
  socket subscription for record access; all reads and writes require normal
  CRM authorization. No public channels are used.
- Data grids/buckets, role dashboards and calendars refresh their existing
  data sources. The inbox retains loaded history and filter; reconnects
  reconcile data with the database. Raw SQL/DB writes outside application
  services are not observed automatically.

## Verification (isolated only)
    tests/Integration/run.sh --do-not-cache-result
    tests/Integration/run-realtime-browser.sh
    node --test packages/Webkul/Admin/tests/scheduling-timezones.test.js
    composer audit --locked
    cd packages/Webkul/Admin && npm audit

The browser runner uses restricted integration DB credentials, isolated ports
8877/8878, generated temporary WebSocket keys, synthetic records and an actual
Chrome/Playwright browser. It temporarily applies the existing role permission
migrations to that isolated fixture and restores original role permissions on
exit. Do not run alongside other DB-writing integration tests. CHROME_BIN can
override the local Chrome executable path. No production DB is used.
