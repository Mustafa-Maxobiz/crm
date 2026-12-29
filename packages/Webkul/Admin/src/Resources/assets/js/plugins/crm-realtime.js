/**
 * One private stream per authenticated browser. No record content travels over
 * this stream. Each listener uses its own existing authorized HTTP endpoint.
 */
const listeners = new Set();
let pending = new Set();
let timer;
let connected = false;
let echo;
let fallback;
const configElement = document.querySelector('meta[name="crm-realtime"]');
let options;
try { options = JSON.parse(configElement?.content || 'null'); } catch { options = null; }

function flush() {
    if (document.visibilityState === 'hidden') return;
    const scopes = pending;
    pending = new Set();
    if (scopes.has('workspace')) {
        window.crmLeadsSync?.receive({ type: 'lead-updated', scope: 'workspace' });
    }
    for (const { handler, scope } of listeners) {
        if (scopes.has(scope) || (scope === 'inbox' && scopes.has('workspace'))) {
            try { handler(); } catch (error) { console.warn('CRM refresh unavailable', error?.name); }
        }
    }
}
function invalidate(scope = 'workspace') {
    if (!['workspace', 'inbox'].includes(scope)) return;
    pending.add(scope);
    clearTimeout(timer);
    timer = setTimeout(flush, 350);
}

window.crmRealtime = {
    subscribe(handler, scope = 'workspace') {
        if (typeof handler !== 'function') return () => {};
        const entry = { handler, scope };
        listeners.add(entry);
        return () => listeners.delete(entry);
    },
    isConnected: () => connected,
};

if (options?.enabled) {
    const onVisible = () => {
        if (document.visibilityState === 'visible') invalidate();
    };
    document.addEventListener('visibilitychange', onVisible);
    // Reconnect and polling both reconcile missed invalidations. Never poll a
    // healthy socket, and do not send background requests from hidden tabs.
    fallback = setInterval(() => {
        if (!connected && document.visibilityState === 'visible') invalidate();
    }, 30000);

    if (options.host && options.key && options.userId) {
        (async () => {
        try {
            const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')]);
            window.Pusher = Pusher;
            const secure = options.scheme === 'https';
            echo = new Echo({
                broadcaster: 'reverb',
                key: options.key,
                wsHost: options.host,
                wsPort: options.port,
                wssPort: options.port,
                forceTLS: secure,
                enabledTransports: secure ? ['wss'] : ['ws'],
                disableStats: true,
                authEndpoint: options.authEndpoint,
                auth: { headers: { 'X-CSRF-TOKEN': options.csrfToken, 'Accept': 'application/json' } },
            });
            const channel = echo.private('crm.user.' + options.userId);
            channel.listen('.crm.changed', event => invalidate(event?.scope));
            channel.subscribed(() => {
                connected = true;
                invalidate();
            });
            channel.error(() => { connected = false; });
            echo.connector.pusher.connection.bind('state_change', state => {
                if (state.current !== 'connected') connected = false;
            });
        } catch (error) {
            connected = false;
            console.warn('CRM WebSocket unavailable; using refresh fallback.', error?.name);
        }
        })();
    }
    window.addEventListener('pagehide', event => {
        if (event.persisted) return;
        clearInterval(fallback);
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', onVisible);
        echo?.disconnect();
    });
}

export default { install() {} };
