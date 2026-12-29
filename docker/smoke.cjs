// Run on the host from the project root. Uses the existing host Playwright.
const { chromium } = require('../packages/Webkul/Admin/node_modules/playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');

const env = Object.fromEntries(fs.readFileSync('.env.docker', 'utf8').split(/\r?\n/)
    .filter(line => line.startsWith('CRM_DOCKER_') && line.includes('='))
    .map(line => [line.slice(0, line.indexOf('=')), line.slice(line.indexOf('=') + 1)]));
const url = new URL(env.CRM_DOCKER_URL);
if (!['127.0.0.1', 'localhost'].includes(url.hostname)) throw new Error('Use only the isolated loopback stack.');
if (!env.CRM_DOCKER_ADMIN_PASSWORD) throw new Error('Private Docker administrator credential missing.');

(async () => {
    const browser = await chromium.launch({
        headless: true, executablePath: process.env.CHROME_BIN || '/opt/google/chrome/chrome',
        args: ['--no-sandbox'],
    });
    const token = randomBytes(8).toString('hex');
    let fixtureStarted = false;
    const fixture = (action) => execFileSync('./docker/crm', ['exec', '-T', 'app', 'sh', '-c',
        'set -e; f=$(mktemp /tmp/crm-fixture-XXXXXX.php); trap "rm -f $f" EXIT; cat >"$f"; php "$f" "$1" "$2"',
        'sh', action, token], { input: fs.readFileSync('docker/smoke-fixture.php'), timeout: 30000 }).toString().trim();
    try {
        const page = await browser.newPage({ timezoneId: 'Asia/Karachi', viewport: { width: 1500, height: 950 } });
        let sawEvent = false;
        page.on('websocket', ws => ws.on('framereceived', frame => {
            if (String(frame.payload).includes('crm.changed')) sawEvent = true;
        }));
        const response = await page.goto(new URL('/admin/login', url).href);
        assert.equal(response.status(), 200);
        await page.locator('input[name=email]').fill(env.CRM_DOCKER_ADMIN_EMAIL);
        await page.locator('input[name=password]').fill(env.CRM_DOCKER_ADMIN_PASSWORD);
        await page.locator('input[name=password]').press('Enter');
        await page.waitForURL(u => !u.pathname.includes('login'), {timeout: 25000});
        await page.waitForFunction(() => window.crmRealtime?.isConnected(), null, { timeout: 20000 });
        assert.ok(await page.locator('meta[name=crm-realtime]').count());
        console.log('PASS: Nginx/PHP-FPM login, built frontend assets, Redis-backed session, private Reverb channel through Nginx.');
        const statuses = await page.evaluate(async () => {
            const cfg = JSON.parse(document.querySelector('meta[name=crm-realtime]').content);
            const payload = { socket_id: '123.456', channel_name: 'private-crm.user.987654321' };
            const request = (csrf) => fetch(cfg.authEndpoint, {
                method: 'POST', headers: {'Accept':'application/json','Content-Type':'application/json', ...(csrf ? {'X-CSRF-TOKEN':cfg.csrfToken} : {})},
                body: JSON.stringify(payload),
            }).then(r => r.status);
            return [await request(true), await request(false)];
        });
        assert.deepEqual(statuses, [403, 419]);
        assert.equal((await page.request.get(new URL('/apps/forbidden', url).href)).status(), 404);
        console.log('PASS: private-channel cross-user and CSRF protection, internal broadcast API not exposed.');
        // Copy only the test into a temporary file in the container. Never pass a secret on the CLI.
        const output = execFileSync('./docker/crm', ['exec', '-T', 'app', 'sh', '-c',
            'set -e; f=$(mktemp /tmp/crm-smoke-XXXXXX.php); trap "rm -f $f" EXIT; cat >"$f"; php "$f"'],
            { input: fs.readFileSync('docker/smoke-runtime.php'), timeout: 45000 });
        console.log(output.toString().trim());
        for (let i = 0; i < 50 && !sawEvent; i++) await new Promise(r => setTimeout(r, 200));
        assert.ok(sawEvent, 'No real crm.changed frame received.');
        console.log('PASS: Dockerized Laravel -> Reverb -> Nginx -> authenticated browser end-to-end.');
        fixtureStarted = true;
        const data = JSON.parse(fixture('prepare'));
        const login = async (email) => {
            const tab = await browser.newPage({ timezoneId: 'Asia/Karachi', viewport: { width: 1500, height: 950 } });
            await tab.goto(new URL('/admin/login', url).href);
            await tab.locator('input[name=email]').fill(email);
            await tab.locator('input[name=password]').fill(data.password);
            await tab.locator('input[name=password]').press('Enter');
            await tab.waitForURL(u => !u.pathname.includes('login'), { timeout: 20000 });
            return tab;
        };
        const lge = await login(data.emails[0]);
        const developer = await login(data.emails[1]);
        const detailUrl = new URL('/admin/job-applications/'+data.application, url).href;
        assert.equal((await lge.goto(detailUrl)).status(), 200);
        await lge.locator('[data-job-activity-create] select[name=type]').waitFor();
        await lge.waitForFunction(() => window.crmRealtime?.isConnected(), null, {timeout: 20000});
        await developer.goto(new URL('/admin/developer/notifications', url).href);
        await developer.waitForFunction(() => window.crmRealtime?.isConnected(), null, {timeout: 20000});
        const csrf = await lge.evaluate(() => JSON.parse(document.querySelector('meta[name=crm-realtime]').content).csrfToken);
        const title = 'Docker synthetic assignment '+token;
        const deadline = new Date(Date.now()+86400000).toLocaleDateString('en-CA',{timeZone:'Asia/Karachi'})+' 18:00:00';
        const assignment = await lge.request.post(detailUrl+'/developer-activities', {
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
            data: {type:'assessment',title,assigned_developer_id:data.developer,assessment_url:'https://example.test/assessment',deadline},
            maxRedirects:0,
        });
        assert.ok([302,303].includes(assignment.status()), 'Assignment response: '+assignment.status());
        await developer.locator('#crm-notification-list').getByText(title,{exact:false}).first().waitFor({timeout:20000});
        console.log('PASS: separate Docker LGE Jobs and Developer sessions; assignment arrives in Developer inbox in real time.');
        const outcome = await lge.request.post(detailUrl+'/transition', {
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept':'application/json' },
            data: {bucket:'won',offer_salary:45000,offer_currency:'CAD'},
        });
        assert.equal(outcome.status(),200);
        await lge.goto(detailUrl);
        await lge.getByText('45,000.00 CAD',{exact:true}).waitFor({timeout:10000});
        console.log('PASS: Docker job pipeline Won transition and currency persisted.');
    } finally {
        await browser.close();
        if (fixtureStarted) console.log(fixture('cleanup'));
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
