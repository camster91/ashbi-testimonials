const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = JSON.parse(fs.readFileSync('browser-fixture.log','utf8').match(/ASHBTE_BROWSER_FIXTURE=(\{[^\r\n]*\})/)[1]);
(async () => {
 const browser = await chromium.launch({channel:'chromium',headless:false});
 const context = await browser.newContext({viewport:{width:1440,height:1000}});
 let page = await context.newPage();
 const errors=[];
 let expectedDiscard=false;
 const watch=target=>{
 target.on('pageerror',e=>{
   console.log('Page error at',target.url(),'\n',e.stack||e.message);
   // Chromium's own cross-document view transition (enabled by core admin CSS) reports this, with no script
   // frames, when a navigation cuts it short. It is not a script error, so it is logged but not counted.
   if(e.message==='Transition was skipped' && !/\bat\b/.test(e.stack||'')) return;
   errors.push(e.message);
  });
 target.on('dialog',async dialog=>{
   if(expectedDiscard && dialog.type()==='confirm' && dialog.message()==='Discard your unsaved changes?'){
    expectedDiscard=false;
    await dialog.dismiss();
    return;
   }
   console.error('Unexpected browser dialog:',dialog.message());errors.push(dialog.message());await dialog.dismiss();
  });
 target.on('response',async response=>{if(response.url().includes('admin-post.php')){const headers=await response.allHeaders();console.log('Form transport',response.status(),headers.location||response.url());}});
 };
 watch(page);
 fs.mkdirSync('browser-results',{recursive:true});
 try {
  const noScript=await browser.newContext({javaScriptEnabled:false});
  const fallback=await noScript.newPage();
  await fallback.goto(fixture.url);
  assert.ok(await fallback.locator('.ashbte--grid .ashbte-card__full').first().isVisible(),'the full review is available without JavaScript');
  assert.equal(await fallback.locator('.ashbte-card__more:visible,.ashbte__more:visible,.ashbte-slider__nav:visible').count(),0,'script-dependent controls are hidden without JavaScript');
  await noScript.close();
  for(const width of [375,768,1440]) {
   await page.setViewportSize({width,height:1000});
   await page.goto(fixture.url,{waitUntil:'networkidle'});
   assert.equal(await page.locator('.ashbte-form').count(),2);
   const ids=await page.locator('.ashbte [id]').evaluateAll(nodes=>nodes.map(n=>n.id));
   assert.equal(new Set(ids).size,ids.length,'plugin IDs must remain unique when a form is repeated');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'no horizontal page overflow');
   const accessibility=await new AxeBuilder({page}).include('.ashbte').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
   assert.deepEqual(accessibility.violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.map(n=>n.target)})),[]);
   await page.screenshot({path:`browser-results/reviews-${width}.png`,fullPage:true});
  }
  const grid=page.locator('.ashbte--grid').first();
  const read=grid.locator('.ashbte-card__more').first();
  await read.focus();
  await page.keyboard.press('Enter');
  assert.equal(await read.getAttribute('aria-expanded'),'true');
  assert.ok(await grid.locator('.ashbte-card__full').first().isVisible(),'keyboard opens the full quote');
  await page.keyboard.press('Enter');
  assert.equal(await read.getAttribute('aria-expanded'),'false');
  const count=await grid.locator('.ashbte-card').count();
  await grid.getByRole('button',{name:'Load more'}).click();
  await page.waitForFunction(n=>document.querySelector('.ashbte--grid').querySelectorAll('.ashbte-card').length>n,count);
  assert.ok(await grid.locator('.ashbte-card').nth(count).getByRole('button',{name:'Read more',exact:true}).isVisible(),'new quotes are enhanced after pagination');
  const quoteIds=await grid.locator('.ashbte-card__full').evaluateAll(nodes=>nodes.map(n=>n.id));
  assert.equal(new Set(quoteIds).size,quoteIds.length,'pagination keeps unique disclosure IDs');
  const slider=page.locator('.ashbte-slider__track').first();
  await slider.focus(); await page.keyboard.press('ArrowRight');
  await page.waitForFunction(()=>Math.abs(document.querySelector('.ashbte-slider__track').scrollLeft)>0);
  const form=page.locator('.ashbte-form').first();
  assert.equal(await form.locator('[name=rating]:checked').count(),0,'no star is preselected');
  assert.equal(await form.getByRole('radiogroup',{name:/Your rating/}).getAttribute('aria-required'),'true','star group is announced as required');
  await form.locator('[name=author]').fill('Browser test reviewer');
  await form.locator('[name=email]').fill('browser@example.test');
  await form.locator('[name=content]').fill('Retain this text after a network failure.');
  await form.locator('[name=consent]').check();
  await form.getByLabel('Project (public)').fill('Browser project');
  await form.getByLabel('Private note (not published)').fill('Private browser answer');
  let posted=false;
  const watchPost=request=>{ if(request.method()==='POST'&&request.url().includes('admin-post.php')) posted=true; };
  page.on('request',watchPost);
  await form.getByRole('button',{name:'Submit review'}).focus();
  await page.keyboard.press('Enter');
  const ratingError=form.locator('.ashbte-form__field-error');
  await ratingError.waitFor();
  assert.match(await ratingError.innerText(),/star rating/,'a missing rating is explained next to the stars');
  assert.equal(await page.evaluate(()=>document.activeElement.name+':'+document.activeElement.value),'rating:1','focus moves to the first star');
  assert.equal(await page.evaluate(()=>document.activeElement.closest('fieldset').getAttribute('aria-describedby')),await ratingError.getAttribute('id'),'focused stars are described by the error');
  const ratingAxe=await new AxeBuilder({page}).include('.ashbte-form').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
  assert.deepEqual(ratingAxe.violations.map(v=>v.id),[],'rating error state is accessible');
  assert.equal(posted,false,'nothing is sent without a rating');
  page.off('request',watchPost);
  await form.locator('[name=rating][value="5"]').focus();
  await page.keyboard.press('Space');
  await page.keyboard.press('ArrowLeft');
  assert.equal(await form.locator('[name=rating]:checked').inputValue(),'4','left arrow moves one star lower in LTR');
  assert.equal(await ratingError.isHidden(),true,'choosing a star clears the error');
  const focusStyle=await form.locator('[name=rating]:focus-visible + label').evaluate(label=>getComputedStyle(label).outlineStyle);
  assert.equal(focusStyle,'solid','keyboard star focus has a visible outline');
  await page.route('**/admin-post.php',route=>route.abort());
  await form.getByRole('button',{name:'Submit review'}).click();
  await page.getByRole('alert').first().waitFor();
  assert.equal(await form.locator('[name=content]').inputValue(),'Retain this text after a network failure.');
  await page.unroute('**/admin-post.php');
  await form.getByRole('button',{name:'Submit review'}).click();
  await page.getByRole('status').filter({hasText:'received'}).first().waitFor();
  assert.equal(await form.locator('[name=content]').inputValue(),'');
  await page.goto(fixture.login);
  await page.locator('#user_login').fill(fixture.username);
  await page.locator('#user_pass').fill('ashbte-ci-only-password');
  await page.locator('#wp-submit').click();
  await page.waitForURL('**/wp-admin/**');
  // Keep anonymous network-abort/viewport instrumentation out of authenticated manager flows.
  await page.close(); page=await context.newPage(); watch(page);
  const dashboardUrl = new URL(fixture.admin);
  dashboardUrl.searchParams.delete('collection');
  await page.goto(dashboardUrl.href,{waitUntil:'networkidle'});
  const workspace=page.getByRole('navigation',{name:'Testimonials workspace'});
  await workspace.getByRole('link',{name:'Shortcode reference'}).click();
  assert.equal(await page.locator('#ashbte-shortcode-reference').getAttribute('open'),'');
  await page.getByRole('searchbox',{name:'Filter collections'}).fill('no matching collection name 123');
  await page.getByRole('status').filter({hasText:'No collections match'}).waitFor();
  await page.getByRole('searchbox',{name:'Filter collections'}).fill('');
  await page.getByRole('status').filter({hasText:'No collections match'}).waitFor({state:'hidden'});
  for (const width of [375,768,1440]) {
   await page.setViewportSize({width,height:1000});
   assert.equal(await page.locator('.ashbte-wrap').evaluate(node=>node.scrollWidth<=node.clientWidth+1),true,'dashboard fits the viewport');
  }
  // Collection screens only honour signed links, so open the collection from the dashboard.
  await page.goto(dashboardUrl.href,{waitUntil:'networkidle'});
  const collectionHref=await page.locator('a.ashbte-ccard__link[href*="collection='+new URL(fixture.admin).searchParams.get('collection')+'&"]').first().getAttribute('href');
  assert.match(collectionHref,/[?&]_ashbte_nav=/,'dashboard collection links carry the navigation nonce');
  await page.goto(new URL(collectionHref,page.url()).href,{waitUntil:'networkidle'});
  assert.ok((await page.locator('body').innerText()).includes('Demo reviewer'));
  const place=page.getByRole('button',{name:'Place on site',exact:true});
  const placement=page.getByRole('dialog',{name:'Place on site',exact:true});
  for (const width of [375,768,1440]) {
   await page.setViewportSize({width,height:1000});
   assert.equal(await page.locator('.ashbte-wrap').evaluate(node=>node.scrollWidth<=node.clientWidth+1),true,'collection fits the viewport');
   await place.click();
   assert.equal(await placement.locator('code').count(),3);
   assert.match(await placement.locator('code').last().innerText(),/^\[ashbte_form collection=/);
   assert.equal(await placement.evaluate(node=>node.scrollWidth<=node.clientWidth+1),true,'placement dialog fits the viewport');
   await page.screenshot({path:`browser-results/placement-${width}.png`});
   await page.keyboard.press('Escape');
   assert.equal(await place.evaluate(node=>document.activeElement===node),true,'closing placement returns focus to its opener');
  }
  await place.click();
  const createFormPage=placement.getByRole('link',{name:'Create a review form page',exact:true});
  const formPageUrl=new URL(await createFormPage.getAttribute('href'),page.url());
  const initialReviewLink=await placement.getByRole('button',{name:'Copy review link',exact:true}).getAttribute('data-ashbte-copy');
  const formPage=await context.newPage();
  let publishedFormUrl;
  try {
   await formPage.goto(formPageUrl.href);
   await formPage.waitForFunction(collectionId=>{
    const editor=window.wp?.data?.select('core/editor');
    const blocks=window.wp?.data?.select('core/block-editor')?.getBlocks() || [];
    return editor?.getCurrentPostType()==='page' && ['auto-draft','draft'].includes(editor.getEditedPostAttribute('status')) &&
     blocks.some(block=>block.name==='ashbte/review-form' && block.attributes.collection===collectionId);
   },formPageUrl.searchParams.get('ashbte_review_form_collection'));
   publishedFormUrl=await formPage.evaluate(async ()=>{
    const editor=window.wp.data.dispatch('core/editor');
    editor.editPost({title:'Collect a browser test review',status:'publish'});
    await editor.savePost();
    return window.wp.data.select('core/editor').getCurrentPost().link;
   });
   assert.ok(publishedFormUrl && publishedFormUrl!==initialReviewLink,'the new form page was published in the test site');
  } finally {
   await formPage.close();
  }
  await page.reload();
  await place.click();
  assert.equal(await placement.getByRole('button',{name:'Copy review link',exact:true}).getAttribute('data-ashbte-copy'),publishedFormUrl);
  assert.equal(await placement.getByRole('link',{name:'Open review form',exact:true}).getAttribute('href'),publishedFormUrl);
  await placement.getByRole('button',{name:'Customize display'}).click();
  const builder=page.getByRole('dialog',{name:'Customize display'});
  await builder.locator('[data-ashbte-builder-preview][aria-busy=false]').waitFor();
  assert.match(await builder.locator('[data-ashbte-builder-code]').innerText(),/^\[ashbte_testimonials collection=/);
  await builder.getByText('More display options',{exact:true}).click();
  await builder.getByLabel('Theme',{exact:true}).selectOption('dark');
  assert.match(await builder.locator('[data-ashbte-builder-code]').innerText(),/theme="dark"/);
  await page.keyboard.press('Escape');
  assert.equal(await placement.getByRole('button',{name:'Customize display'}).evaluate(node=>document.activeElement===node),true,'closing the builder returns to placement');
  await page.keyboard.press('Escape');
  await page.getByRole('button',{name:'Add testimonial',exact:true}).first().click();
  const editor=page.locator('#ashbte-editor');
  await editor.getByLabel('Name',{exact:true}).fill('Custom browser manager');
  await editor.locator('[name=content]').fill('Created in the native admin editor.');
  await editor.getByLabel('Project (public)').fill('Manager project');
  await editor.getByLabel('Private note (not published)').fill('Manager private note');
  await editor.getByLabel('Status',{exact:true}).selectOption('draft');
  assert.ok(await editor.getByRole('button',{name:'Save draft',exact:true}).isVisible());
  await editor.getByLabel('Status',{exact:true}).selectOption('publish');
  expectedDiscard=true;
  await page.keyboard.press('Escape');
  assert.equal(expectedDiscard,false,'Escape asks before discarding changed fields');
  assert.equal(await editor.getByLabel('Name',{exact:true}).inputValue(),'Custom browser manager');
  await editor.getByRole('button',{name:'Publish testimonial',exact:true}).click();
  await editor.waitFor({state:'hidden'});
  await page.getByText('Custom browser manager',{exact:true}).first().waitFor();
  const manager=page.locator('.ashbte-row').filter({hasText:'Custom browser manager'});
  await manager.getByRole('button',{name:'Edit',exact:true}).click();
  assert.equal(await editor.getByLabel('Project (public)').inputValue(),'Manager project');
  assert.equal(await editor.getByLabel('Private note (not published)').inputValue(),'Manager private note');
  await editor.locator('[name=content]').fill('Edited manager review in the browser.');
  await editor.screenshot({path:'browser-results/editor-custom-fields.png'});
  await editor.getByRole('button',{name:'Update published testimonial',exact:true}).click();
  await editor.waitFor({state:'hidden'});
  await manager.getByText('Edited manager review in the browser.',{exact:true}).waitFor();
  const pending=page.locator('.ashbte-row').filter({hasText:'Browser test reviewer'});
  await pending.getByRole('button',{name:'Approve',exact:true}).click();
  await pending.getByText('Published',{exact:true}).waitFor();
  await page.waitForFunction(()=>document.activeElement?.matches('#ashbte-status, [data-ashbte-approve]'));
  await page.getByText('Import / export',{exact:true}).click();
  const downloaded=page.waitForEvent('download');
  await page.getByRole('link',{name:'Export CSV',exact:true}).click();
  const csv=fs.readFileSync(await (await downloaded).path(),'utf8');
  assert.ok(csv.includes('custom_fields') && csv.includes('Manager private note'),'authorised CSV exports include portable private answers');
  await page.getByRole('button',{name:'Import CSV',exact:true}).click();
  const importer=page.locator('#ashbte-import-dialog');
  await importer.locator('#ashbte-i-file').setInputFiles({name:'fictional-review.csv',mimeType:'text/csv',buffer:Buffer.from('author,content,rating\nCSV browser reviewer,Imported fictional feedback,4\n')});
  const loseImportResponse = async route => {
   if (!/name="action"\r?\n\r?\nashbte_import\r?\n/.test(route.request().postData() || '')) return route.continue();
   const response = await route.fetch();
   assert.equal(response.ok(),true,'WordPress processed the batch before losing the response');
   await route.abort();
  };
  await page.route('**/admin-ajax.php',loseImportResponse);
  await importer.getByRole('button',{name:'Import',exact:true}).click();
  await importer.getByRole('status').filter({hasText:'Import paused at row 2.'}).waitFor();
  await page.unroute('**/admin-ajax.php',loseImportResponse);
  await importer.getByRole('button',{name:'Import',exact:true}).click();
  await importer.getByRole('status').filter({hasText:'Imported 1 testimonial.'}).waitFor();
  await importer.locator('.ashbte-dialog__foot').getByRole('button',{name:'Close',exact:true}).click();
  await page.getByText('CSV browser reviewer',{exact:true}).first().waitFor();
  assert.equal(await page.getByText('CSV browser reviewer',{exact:true}).count(),1,'retrying after a committed batch must not duplicate reviews');
  await page.getByRole('button',{name:'Collection settings',exact:true}).click();
  const collection=page.locator('#ashbte-collection-dialog');
  assert.equal(await collection.locator('[data-field-label]').count(),2);
  await collection.getByRole('button',{name:'Add field',exact:true}).click();
  await collection.locator('[data-field-label]').last().fill('Extra question');
  console.log('Saving collection question configuration');
  await Promise.all([page.waitForEvent('framenavigated',{predicate:frame=>frame===page.mainFrame()}),collection.getByRole('button',{name:'Save collection',exact:true}).click()]);
  await page.waitForLoadState('networkidle');
  await page.bringToFront();
  await collection.waitFor({state:'hidden'});
  await page.getByRole('button',{name:'Collection settings',exact:true}).click();
  await collection.locator('[data-field-label]').last().waitFor();
  assert.equal(await collection.locator('[data-field-label]').last().inputValue(),'Extra question');
  await collection.getByRole('button',{name:'Cancel',exact:true}).click();
  await page.screenshot({path:'browser-results/admin-1440.png',fullPage:true});
  // Quick start: one field, then a shareable link, QR code and Publish both. Runs in its own signed-in context:
  // CI's headed Chromium stopped painting on this screen after earlier steps (rAF probes: raf:false while
  // visible and complete), so nothing here waits on paint except the optional screenshot.
  const qsContext=await browser.newContext({viewport:{width:1440,height:1000},storageState:await context.storageState()});
  const qs=await qsContext.newPage(); watch(qs);
  const quickStart=new URL('/wp-admin/admin.php?page=ashbte-quick-start',fixture.admin).href;
  await qs.goto(quickStart,{waitUntil:'networkidle'});
  await qs.locator('#ashbte-qs-name').fill('Browser Co');
  // Wait for the redirected GET itself: the URL already matches before the submit, so waitForURL would return at once.
  await Promise.all([qs.waitForResponse(r=>r.request().isNavigationRequest()&&r.request().method()==='GET'&&r.url().includes('page=ashbte-quick-start')),qs.locator('form[action$="admin-post.php"]').evaluate(form=>form.requestSubmit())]);
  await qs.waitForLoadState('networkidle');
  await qs.goto(quickStart,{waitUntil:'networkidle'});
  await qs.waitForFunction(()=>{const s=document.querySelector('svg.ashbte-qs__qr path');return s&&s.getAttribute('d').length>100;},null,{timeout:10000,polling:250});
  assert.equal(await qs.locator('[data-ashbte-qr-download]').evaluate(b=>b.hidden),false,'QR code is drawn and can be downloaded');
  const quickAxe=await new AxeBuilder({page:qs}).include('.ashbte-qs').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
  assert.deepEqual(quickAxe.violations.map(v=>v.id),[],'quick start screen is accessible');
  try { await qs.screenshot({path:'browser-results/quick-start-1440.png',fullPage:true,timeout:10000}); } catch (shot) { console.log('Quick start screenshot skipped:',shot.message.split('\n')[0]); }
  await Promise.all([qs.waitForURL(/ashbte_qs_published=1/),qs.locator('input[name="action"][value="ashbte_quick_start_publish"]').evaluate(input=>input.form.requestSubmit())]);
  await qs.waitForLoadState('networkidle'); // let core admin scripts settle before leaving the page
  const reviewLink=await qs.locator('#ashbte-qs-link').inputValue();
  await qs.goto(reviewLink,{waitUntil:'networkidle'});
  assert.equal(await qs.locator('.ashbte-form').count(),1,'the published link opens the review form');
  await qsContext.close();
  // Match my site fills in the design form and says so; nothing is saved by the click.
  await page.goto(dashboardUrl.href,{waitUntil:'networkidle'});
  const designs=page.locator('#ashbte-design-presets');
  const openDesigns=()=>designs.evaluate(node=>{node.open=true;});
  await openDesigns();
  const savedBefore=await designs.locator('tbody tr').count();
  const designForm=designs.locator('form',{has:page.locator('[data-ashbte-match]')});
  await designForm.locator('[name=font]').selectOption('mono');
  await designForm.getByRole('button',{name:'Match my site',exact:true}).click();
  assert.match(await designForm.locator('[data-ashbte-match-note]').innerText(),/^Filled in .* Save to keep them\.$/,'the button says what it filled in');
  assert.equal(await designForm.locator('[name=font]').inputValue(),'','and sets the font back to the theme\'s');
  const matched=await page.evaluate(()=>window.ashbteAdmin.match.values);
  for(const [key,value] of Object.entries(matched)) assert.equal(await designForm.locator(`[name=${key}]`).inputValue(),value,key+' comes from the theme');
  await page.reload({waitUntil:'networkidle'});
  await openDesigns();
  assert.equal(await designs.locator('tbody tr').count(),savedBefore,'the click saved nothing');
  await page.goto(fixture.url,{waitUntil:'networkidle'});
  const body=await page.locator('.ashbte').allTextContents();
  assert.ok(body.join(' ').includes('Manager project') && !body.join(' ').includes('Manager private note'));
  await page.locator('.ashbte--grid').first().screenshot({path:'browser-results/showcase-grid.png'});
  // Every look in every theme from the shared kit: readable (axe) with the system in light and in dark mode.
  for(const scheme of ['light','dark']) {
   const looks=await browser.newContext({viewport:{width:1280,height:900},colorScheme:scheme});
   const lp=await looks.newPage(); watch(lp);
   await lp.goto(fixture.looks,{waitUntil:'networkidle'});
   const cases=await lp.locator('[data-case]').evaluateAll(nodes=>nodes.map(n=>n.dataset.case));
   assert.equal(cases.length,74,'7 looks x 3 themes + Bold with a light accent (light and dark) + Bold slider + 3 new looks with a light accent (light and dark) + 2 corners + 7 looks x light and dark x 3 shadow and font pairs');
   const radius=async name=>lp.locator(`[data-case="${name}"] .ashbte-card`).first().evaluate(n=>getComputedStyle(n).borderTopLeftRadius);
   assert.equal(await radius('brutal-light-corners-round'),'24px','Round corners override Brutal\'s square cards');
   assert.equal(await radius('aura-light-corners-sharp'),'0px','Sharp corners override Aura\'s round cards');
   const fontOf=(name,part)=>lp.locator(`[data-case="${name}"] ${part}`).first().evaluate(n=>getComputedStyle(n).fontFamily);
   const shadowOf=name=>lp.locator(`[data-case="${name}"] .ashbte-card`).first().evaluate(n=>getComputedStyle(n).boxShadow);
   for(const part of ['.ashbte-card__quote','.ashbte-card__headline']) {
    assert.match(await fontOf('minimal-light-style-hard',part),/^ui-monospace/,part+' uses the chosen Mono, not the theme font');
    assert.match(await fontOf('minimal-light',part),/^"?Papyrus/,part+' keeps the theme font when none is chosen');
   }
   assert.match(await shadowOf('glow-light-style-none'),/^(none|rgba\(0, 0, 0, 0\) 0px 0px 0px 0px)$/,'None removes the look\'s shadow');
   assert.match(await shadowOf('minimal-light-style-hard'),/4px 4px 0px 0px/,'Hard draws a solid shadow');
   if(await lp.locator('[data-case="bold-light-slider"] .ashbte-slider__nav').count()) await lp.waitForSelector('[data-case="bold-light-slider"] .ashbte-slider__nav:not([hidden])');
   for(const name of cases) {
    const scope=`[data-case="${name}"]`;
    assert.equal(await lp.locator(scope+' .ashbte.ashbte-ui[data-ashbte-look][data-ashbte-theme]').count(),1,name+' renders the kit wrapper');
    const result=await new AxeBuilder({page:lp}).include(scope+' .ashbte').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
    assert.deepEqual(result.violations.map(v=>({case:name,scheme,id:v.id,nodes:v.nodes.map(n=>n.target)})),[],name+' in '+scheme+' mode');
    if(scheme==='light'||name.includes('auto')) await lp.locator(scope).screenshot({path:`browser-results/looks-${name}${scheme==='dark'?'-system-dark':''}.png`});
   }
   const kitFirst=await lp.evaluate(()=>{const s=[...document.querySelectorAll('link[rel=stylesheet]')].map(l=>l.id);return s.indexOf('ashbte-ui-css')>-1&&s.indexOf('ashbte-ui-css')<s.indexOf('ashbte-frontend-css');});
   assert.ok(kitFirst,'the kit stylesheet loads before the Testimonials stylesheet');
   await looks.close();
  }
  const rtl=await context.newPage();
  await rtl.addInitScript(()=>document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('.ashbte').forEach(root=>root.dir='rtl')));
  for(const width of [375,1440]) {
   await rtl.setViewportSize({width,height:1000}); await rtl.goto(fixture.url,{waitUntil:'networkidle'});
   assert.equal(await rtl.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'RTL direction smoke has no overflow');
   await rtl.locator('.ashbte--grid').first().screenshot({path:`browser-results/showcase-rtl-${width}.png`});
  }
  await rtl.close();
  assert.deepEqual(errors,[],'no browser runtime errors');
  console.log('OK: responsive/axe checks, repeated forms, real keyboard scrolling, recovery, create/edit/approve, CSV, collection fields and RTL direction smoke');
 } catch (error) { console.error('Original browser failure:',error); console.log('Form notices:',await page.locator('.ashbte-form__notice').allTextContents()); try { await page.screenshot({path:'browser-results/failure.png',fullPage:true,timeout:5000,animations:'disabled'}); } catch (capture) { console.log('Failure capture:',capture.message); } throw error; }
 finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
