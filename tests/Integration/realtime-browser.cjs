const { chromium } = require(process.cwd()+'/packages/Webkul/Admin/node_modules/playwright');
const assert = require('node:assert/strict');
const { execFileSync }=require('node:child_process');
const fixture=JSON.parse(require('fs').readFileSync(process.env.CRM_REALTIME_FIXTURE_PATH));
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_BIN || '/opt/google/chrome/chrome',args:['--no-sandbox']});
 try{
 const login=async(email)=>{
   const page=await browser.newPage({locale:'en-US',timezoneId:'Asia/Karachi',viewport:{width:1550,height:1000}});
   await page.goto('http://127.0.0.1:8877/admin/login');
   await page.locator('input[name=email]').fill(email);
   await page.locator('input[name=password]').fill('synthetic-reverb-browser-test');
   await page.locator('input[name=password]').press('Enter');
   await page.waitForURL(url=>!url.pathname.includes('login'),{timeout:15000});
   return page;
 };
 const lge=await login('reverb-browser-lge@example.test');
 let websocketFrames=0;
 lge.on('websocket',ws=>ws.on('framereceived',f=> {if(String(f.payload).includes('crm.changed')) websocketFrames++}));
 lge.on('pageerror',e=>console.log('LGE page error:',e.message));
 await lge.goto('http://127.0.0.1:8877/admin/job-applications?view_type=kanban',{waitUntil:'load'});
 await lge.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 const cards=lge.locator('.job-application-card');
 await cards.first().waitFor({timeout:10000});
 assert.match(await cards.first().getAttribute('aria-label'),/Reverb Browser Newer/);
 const auth=await lge.evaluate(async(other)=>{
   const cfg=JSON.parse(document.querySelector('meta[name=crm-realtime]').content);
   const payload={socket_id:'123.456',channel_name:'private-crm.user.'+other};
   const post=(csrf)=>fetch(cfg.authEndpoint,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json',...(csrf?{'X-CSRF-TOKEN':cfg.csrfToken}:{})},body:JSON.stringify(payload)}).then(r=>r.status);
   return [await post(true),await post(false)];
 },fixture.developer);
 assert.deepEqual(auth,[403,419]);
 console.log('PASS: LGE socket subscribed; another user channel forbidden and missing CSRF rejected.');
 const dev=await login('reverb-browser-dev@example.test');
 dev.on('pageerror',e=>console.log('Developer page error:',e.message));
 await dev.goto('http://127.0.0.1:8877/admin/developer/activities/'+fixture.activity,{waitUntil:'load'});
 await dev.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 const start=dev.getByRole('button',{name:/start/i});
 await start.first().waitFor({timeout:8000});
 await start.first().click();
 await dev.getByText('In Progress',{exact:false}).first().waitFor({timeout:8000});
 await lge.waitForFunction(()=>document.querySelector('.job-application-card')?.getAttribute('aria-label')?.includes('Reverb Browser Company'),null,{timeout:12000});
 assert.ok(websocketFrames>0);
 assert.match(await cards.first().innerText(),/In Progress/i);
 console.log('PASS: Developer starts an activity; LGE bucket updates and reorders via WebSocket without navigation or focus refresh.');
 const dash = await login('reverb-browser-dev@example.test');
 await dash.goto('http://127.0.0.1:8877/admin/developer?period=today',{waitUntil:'load'});
 await dash.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 const inbox = await login('reverb-browser-dev@example.test');
 inbox.on('pageerror',e=>console.log('Inbox page error:',e.message));
 inbox.on('response',r=>{if(r.url().includes('/broadcasting/auth')) console.log('Inbox auth status',r.status());});
 const inboxResponse=await inbox.goto('http://127.0.0.1:8877/admin/developer/notifications',{waitUntil:'load'});
 console.log('Inbox HTTP status',inboxResponse.status(),'path',new URL(inbox.url()).pathname,'title',await inbox.title());
 try { await inbox.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000}); }
 catch(e){console.log('Inbox diagnostics',await inbox.evaluate(()=>({meta:!!document.querySelector('meta[name=crm-realtime]'),plugin:!!window.crmRealtime})));throw e;}
 const jobDash = await login('reverb-browser-lge@example.test');
 await jobDash.goto('http://127.0.0.1:8877/admin/job-applications/dashboard',{waitUntil:'load'});
 await jobDash.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 await new Promise(r=>setTimeout(r,1200));
 const summaryResponse=jobDash.waitForResponse(r=>r.url().includes('/admin/dashboard/lead-sections') && r.ok(),{timeout:15000});
 const csrf=await lge.evaluate(()=>JSON.parse(document.querySelector('meta[name=crm-realtime]').content).csrfToken);
 const today=new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Karachi'});
 const title='Reverb Live Assessment';
 const assignment=await lge.request.post('http://127.0.0.1:8877/admin/job-applications/'+fixture.newer+'/developer-activities',{
  data:{type:'assessment',title,assigned_developer_id:fixture.developer,assessment_url:'https://example.test/assessment',deadline:today+' 23:59:00'},
  headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json'},maxRedirects:0
 });
 assert.ok([302,303].includes(assignment.status()), 'Assignment response: '+assignment.status());
 await Promise.all([
  dash.locator('#crm-developer-live-summary').getByText(title,{exact:false}).first().waitFor({timeout:15000}),
  inbox.locator('#crm-notification-list').getByText(title,{exact:false}).first().waitFor({timeout:15000}),
  summaryResponse
 ]);
 console.log('PASS: new LGE assignment updates Developer schedule, persistent notification inbox, and LGE dashboard in independent open sessions.');
 const sales=await login('reverb-browser-sales@example.test');
 await sales.goto('http://127.0.0.1:8877/admin/leads?view_type=kanban&pipeline_id='+fixture.pipeline,{waitUntil:'load'});
 await sales.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 await sales.locator('.lead-item').first().waitFor({timeout:10000});
 assert.match(await sales.locator('.lead-item').first().innerText(),/Reverb Sales Newer/);
 const adminDash=await login('reverb-browser-sales@example.test');
 await adminDash.goto('http://127.0.0.1:8877/admin/dashboard',{waitUntil:'load'});
 await adminDash.waitForFunction(()=>window.crmRealtime?.isConnected(),null,{timeout:15000});
 await new Promise(r=>setTimeout(r,1200));
 const adminStats=adminDash.waitForResponse(r=>r.url().includes('/admin/dashboard/stats')&&r.ok(),{timeout:15000});
 execFileSync('php',[process.cwd()+'/tests/Integration/realtime-browser-fixture.php','mutate-sales'],{env:process.env});
 await Promise.all([
  sales.waitForFunction(()=>document.querySelector('.lead-item')?.innerText.includes('Reverb Sales Updated'),null,{timeout:15000}),
  adminStats
 ]);
 assert.match(await sales.locator('.lead-item').first().innerText(),/Reverb Sales Updated/);
 console.log('PASS: a Sales Lead edit reorders the Sales bucket and refreshes Administrator dashboard stats via WebSocket.');
 // Dynamic create and edit fields on the actual application detail page.
 await lge.goto('http://127.0.0.1:8877/admin/job-applications/'+fixture.application,{waitUntil:'load'});
 const form=lge.locator('[data-job-activity-create]');
 const select=form.locator('select[name="type"]');
 await select.waitFor();
 const interviewFields=['scheduled_start','scheduled_end','meeting_location','meeting_url'];
 const assessmentFields=['assessment_url','deadline'];
 const formNames=async(target)=>target.evaluate(form=>Array.from(new FormData(form).keys()));
 const checkFields=async(target,present,absent)=>{
   const names=await formNames(target);
   for(const name of present) assert.ok(names.includes(name),'Missing submitted field: '+name);
   for(const name of absent) assert.ok(!names.includes(name),'Unexpected submitted field: '+name);
   for(const name of absent) assert.equal(await target.locator('[name="'+name+'"]').count(),0);
 };
 assert.equal(await select.inputValue(),'interview');
 await form.locator('[data-activity-fields="interview"]').waitFor();
 await checkFields(form,interviewFields,assessmentFields);
 await form.locator('[name="meeting_location"]').fill('Synthetic room');
 await select.selectOption('assessment');
 await form.locator('[data-activity-fields="assessment"]').waitFor();
 await checkFields(form,assessmentFields,interviewFields);
 await form.locator('[name="assessment_url"]').fill('https://example.test/draft');
 // The shared deadline control displays both local times without changing the stored instant.
 const deadline=form.locator('[data-zoned-datetime][data-field="deadline"]');
 const deadlineZone=deadline.locator('xpath=ancestor::*[@data-scheduling-zone][1]');
 const mode=deadlineZone.locator('[data-scheduling-mode]');
 const usZone=deadlineZone.locator('[data-scheduling-us-zone]');
 const wall=deadline.locator('input[type="datetime-local"]');
 const stored=deadline.locator('input[type="hidden"][name="deadline"]');
 const pktCard=deadline.locator('[data-timezone-card="Asia/Karachi"]');
 const usCard=deadline.locator('[data-timezone-card="America/New_York"]');
 await mode.selectOption('pkt');
 await usZone.selectOption('America/New_York');
 await wall.fill('2026-12-29T13:00');
 await pktCard.getByText('01:00 PM',{exact:true}).waitFor();
 assert.match(await pktCard.innerText(),/Selected[\s\S]*01:00 PM[\s\S]*29 Dec 2026[\s\S]*UTC\+05:00/);
 assert.match(await usCard.innerText(),/US Eastern \(EST\)[\s\S]*Converted[\s\S]*03:00 AM[\s\S]*UTC−05:00/);
 const canonical=await stored.inputValue();
 assert.equal(canonical,'2026-12-29 13:00:00');
 const selectedStyle=await pktCard.evaluate(el=>getComputedStyle(el).backgroundColor);
 assert.notEqual(selectedStyle,await usCard.evaluate(el=>getComputedStyle(el).backgroundColor));
 await mode.selectOption('us');
 await usCard.getByText('Selected',{exact:true}).waitFor();
 assert.match(await wall.inputValue(),/^2026-12-29T03:00/);
 assert.equal(await stored.inputValue(),canonical);
 assert.equal(await usCard.getAttribute('data-selected'),'true');
 assert.equal(await pktCard.getAttribute('data-selected'),'false');
 assert.equal(await usCard.evaluate(el=>getComputedStyle(el).backgroundColor),selectedStyle);
 await usZone.selectOption('America/Los_Angeles');
 const pacific=deadline.locator('[data-timezone-card="America/Los_Angeles"]');
 await pacific.getByText('12:00 AM',{exact:true}).waitFor();
 assert.match(await pacific.innerText(),/US Pacific \(PST\)[\s\S]*UTC−08:00/);
 assert.equal(await stored.inputValue(),canonical);
 await wall.fill('2026-03-08T02:30');
 await deadline.getByRole('alert').waitFor();
 assert.equal(await deadline.locator('[data-timezone-preview]').count(),0);
 assert.equal(await stored.inputValue(),'__invalid_schedule_time__');
 console.log('PASS: dual-time deadline cards, selected highlight, canonical instant, and DST gap validation.');
 await select.selectOption('interview');
 await form.locator('[data-activity-fields="interview"]').waitFor();
 await checkFields(form,interviewFields,assessmentFields);
 const interviewEdit=lge.locator('#job-activity-'+fixture.activity+' [data-job-activity-edit]');
 await interviewEdit.locator('..').locator('summary').click();
 await checkFields(interviewEdit,interviewFields,assessmentFields);
 await lge.goto('http://127.0.0.1:8877/admin/job-applications/'+fixture.newer,{waitUntil:'load'});
 const assessmentEdit=lge.locator('article').filter({hasText:title}).locator('[data-job-activity-edit]');
 await assessmentEdit.locator('..').locator('summary').click();
 await checkFields(assessmentEdit,assessmentFields,interviewFields);
 console.log('PASS: dynamic Interview/Assessment create and edit fields, including submitted payload, are type-specific.');
 // Actual Won modal: enter a currency manually and verify the stored salary.
 await lge.goto('http://127.0.0.1:8877/admin/job-applications?view_type=kanban',{waitUntil:'load'});
 const wonCard=lge.locator('.job-application-card').filter({hasText:'Reverb Browser Newer'});
 const wonTarget=lge.locator('[data-job-bucket="won"] .overflow-y-auto');
 await wonCard.waitFor();
 await wonTarget.waitFor();
 await wonCard.dragTo(wonTarget,{targetPosition:{x:90,y:100}});
 const currency=lge.locator('input[name="offer_currency"]');
 await currency.waitFor({timeout:10000});
 assert.equal(await lge.locator('select[name="offer_currency"]').count(),0);
 assert.equal(await currency.inputValue(),'');
 assert.equal(await currency.getAttribute('placeholder'),'USD');
 await lge.locator('input[name="offer_salary"]').fill('85000');
 await currency.fill('CAD');
 await lge.getByRole('button',{name:'Confirm & Move Application'}).click();
 await lge.locator('[data-job-bucket="won"] .job-application-card').filter({hasText:'Reverb Browser Newer'}).waitFor({timeout:12000});
 await lge.goto('http://127.0.0.1:8877/admin/job-applications/'+fixture.newer,{waitUntil:'load'});
 await lge.getByText('85,000.00 CAD',{exact:true}).waitFor();
 console.log('PASS: Won modal restores the optional manual currency field, saves CAD, and displays the entered salary currency.');
 // Verify the actual shared navigation at desktop, short viewport, and mobile widths.
 const adminSidebar=adminDash.locator('[data-desktop-sidebar]');
 assert.equal(await adminSidebar.locator('[data-sidebar-toggle]').count(),0);
 const waitSidebarWidth=async(page,expanded)=>page.waitForFunction(expanded=>{
   const side=document.querySelector('[data-desktop-sidebar]');
   const main=document.querySelector('.admin-layout-main');
   const box=side.getBoundingClientRect();
   return (expanded ? box.width>=210 : box.width<=72) && main.getBoundingClientRect().left>=box.right-1;
 },expanded);
 await adminDash.mouse.move(900,400);
 assert.equal(await adminDash.locator('[data-admin-sidebar]').getAttribute('data-admin-sidebar'),'true');
 await waitSidebarWidth(adminDash,false);
 await adminSidebar.hover();
 await waitSidebarWidth(adminDash,true);
 await adminDash.mouse.move(900,400);
 await waitSidebarWidth(adminDash,false);
 await adminDash.setViewportSize({width:1100,height:700});
 await waitSidebarWidth(adminDash,false);
 await adminSidebar.hover();
 await waitSidebarWidth(adminDash,true);
 await adminDash.mouse.move(900,400);
 await waitSidebarWidth(adminDash,false);
 await adminDash.setViewportSize({width:1550,height:460});
 await waitSidebarWidth(adminDash,false);
 await adminSidebar.hover();
 await waitSidebarWidth(adminDash,true);
 // No manual pin: leaving the sidebar always collapses it.
 await adminDash.mouse.move(900,400);
 await waitSidebarWidth(adminDash,false);
 await adminSidebar.hover();
 await waitSidebarWidth(adminDash,true);
 const scroll=adminSidebar.locator('.crm-sidebar-scroll');
 assert.ok(await scroll.evaluate(el=>el.scrollHeight>el.clientHeight),'short Admin sidebar is vertically scrollable');
 const contacts=adminSidebar.locator('[data-menu-key="contacts"] [data-sidebar-submenu]');
 await contacts.click();
 assert.equal(await contacts.getAttribute('aria-expanded'),'true');
 await adminSidebar.locator('#crm-submenu-contacts a').first().waitFor();
 await contacts.click();
 assert.equal(await contacts.getAttribute('aria-expanded'),'false');
 // Clicking a submenu must not leave the sidebar stuck open.
 await adminDash.mouse.move(900,400);
 await waitSidebarWidth(adminDash,false);
 await adminSidebar.hover();
 await waitSidebarWidth(adminDash,true);
 await adminSidebar.locator('[data-menu-key]').last().scrollIntoViewIfNeeded();
 assert.ok(await scroll.evaluate(el=>el.scrollTop>0),'all sidebar items are reachable');
 assert.ok(await scroll.evaluate(el=>el.scrollWidth<=el.clientWidth+1),'desktop sidebar has no horizontal overflow');
 await adminDash.setViewportSize({width:390,height:620});
 await adminSidebar.waitFor({state:'hidden'});
 await adminDash.locator('[data-mobile-sidebar-toggle]').click();
 const mobileAdmin=adminDash.locator('[data-mobile-sidebar-nav]');
 await mobileAdmin.waitFor();
 assert.ok(await mobileAdmin.evaluate(el=>el.getBoundingClientRect().width<=innerWidth && el.scrollWidth<=el.clientWidth+1));
 const mobileContacts=mobileAdmin.locator('[data-menu-key="contacts"] button');
 await mobileContacts.click();
 assert.equal(await mobileContacts.getAttribute('aria-expanded'),'true');
 await mobileAdmin.locator('#crm-mobile-submenu-contacts a').first().waitFor();

 const devSidebar=dev.locator('[data-desktop-sidebar]');
 assert.equal(await dev.locator('[data-admin-sidebar]').getAttribute('data-admin-sidebar'),'false');
 await dev.mouse.move(900,400);
 await waitSidebarWidth(dev,false);
 await devSidebar.hover();
 await waitSidebarWidth(dev,true);
 await dev.mouse.move(900,400);
 await waitSidebarWidth(dev,false);
 await devSidebar.hover();
 await waitSidebarWidth(dev,true);
 const devDashboard=devSidebar.locator('[data-menu-key="developer_dashboard"] a');
 assert.equal(await devDashboard.innerText(),'Dashboard');
 assert.equal(await devDashboard.getAttribute('aria-label'),'Dashboard');
 assert.equal(await devSidebar.locator('[data-menu-key="dashboard"]').count(),0);
 await dev.setViewportSize({width:390,height:620});
 await devSidebar.waitFor({state:'hidden'});
 await dev.locator('[data-mobile-sidebar-toggle]').click();
 const mobileDev=dev.locator('[data-mobile-sidebar-nav]');
 await mobileDev.waitFor();
 assert.equal(await mobileDev.locator('[data-menu-key="developer_dashboard"] a').innerText(),'Dashboard');
 assert.equal(await mobileDev.locator('[data-menu-key="dashboard"]').count(),0);
 console.log('PASS: hover expansion/collapse for Admin and Developer without a pin, scroll, submenus, and mobile drawer.');

 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
