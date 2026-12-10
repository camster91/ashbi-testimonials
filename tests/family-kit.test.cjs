const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');

test('ships the shared kit 1.2.0 built for the ashbte prefix',()=>{
 const kit=read('assets/ashbi-ui/front.css');
 assert.match(kit,/Ashbi UI kit: front end \(1\.2\.0\)/);
 assert.match(kit,/:where\(\.ashbte-ui\)/);
 assert.doesNotMatch(kit,/__P__|__VERSION__/);
 assert.equal(read('assets/ashbi-ui/VERSION').trim(),'1.2.0');
});

test('the front end loads the kit before its own stylesheet',()=>{
 const render=read('includes/class-ashbte-render.php');
 assert.match(render,/wp_register_style\(\s*'ashbte-ui',\s*ASHBTE_PLUGIN_URL \. 'assets\/ashbi-ui\/front\.css'/);
 assert.match(render,/wp_register_style\(\s*'ashbte-frontend',[^;]*array\(\s*'ashbte-ui'\s*\)/);
 const admin=read('includes/class-ashbte-admin.php');
 assert.doesNotMatch(admin,/wp_enqueue_style\(\s*'ashbte-frontend',\s*ASHBTE_PLUGIN_URL/,'admin must enqueue the registered handle so the kit comes with it');
});

test('the package check requires the kit stylesheet',()=>{
 assert.match(read('scripts/check-package.sh'),/assets\/ashbi-ui\/front\.css/);
});

const css=read('assets/css/frontend.css');
const rule=selector=>{let i=css.indexOf('\n'+selector+' {');assert.ok(i>=0,'missing rule '+selector);return css.slice(i,css.indexOf('}',i));};

test('looks and themes come from the kit, not hand-written rules',()=>{
 // Only the Auto-on-dark exception (a kit 1.0.0 gap, pinned below) may set a look's card surface here.
 assert.doesNotMatch(css,/(?<!data-ashbte-theme="auto"\])\[data-ashbte-look="(minimal|editorial|glass)"\]\s*\{[^}]*--ashbte-card-(bg|border|shadow)/,'card surfaces for a look are set by the kit');
 assert.doesNotMatch(css,/\.ashbte--theme-(dark|auto)\[data-ashbte-look/,'glass dark values come from the kit');
});

test('--ashbte-card-border keeps the kit meaning (a full border)',()=>{
 for(const m of css.matchAll(/--ashbte-card-border:\s*([^;]+);/g)) assert.match(m[1],/solid|^0$|none/,'bare colour in --ashbte-card-border: '+m[1]);
 assert.doesNotMatch(css,/solid var\(--ashbte-card-border\)/);
 assert.match(css,/--ashbte-line:\s*#e6e9f0/);
});

test('cards use the kit card tokens',()=>{
 const card=rule('.ashbte-card');
 for(const t of ['background: var(--ashbte-card-bg)','border: var(--ashbte-card-border)','border-radius: var(--ashbte-card-radius)','box-shadow: var(--ashbte-card-shadow)','padding: var(--ashbte-card-pad)']) assert.ok(card.includes(t),'card rule lacks '+t);
});

test('panel defaults never override a kit look',()=>{
 const base=rule('.ashbte');
 for(const t of ['--ashbte-card-bg','--ashbte-card-border','--ashbte-card-shadow','--ashbte-radius:']) assert.ok(!base.includes(t),'.ashbte must not set '+t+' (it would beat every look)');
 const panel=rule(':where(.ashbte:not(.ashbte-ui))');
 assert.match(panel,/--ashbte-card-bg:\s*#ffffff/);
 assert.match(panel,/--ashbte-card-border:\s*1px solid var\(--ashbte-line\)/);
});

test('Bold uses the computed readable ink',()=>{
 assert.match(css,/--ashbte-accent-ink:\s*var\(--ashbte-action-text\)/);
 assert.match(rule('.ashbte-stars'),/letter-spacing:\s*normal/);
});

test('Bold keeps secondary text at full ink so it stays readable on the accent',()=>{
 const bold=css.slice(css.indexOf('.ashbte[data-ashbte-look="bold"] :is(.ashbte-card, .ashbte-summary) {'));
 assert.match(bold.slice(0,bold.indexOf('}')),/--ashbte-muted:\s*var\(--ashbte-action-text\);/);
});

test('Auto on a dark system keeps each look like Dark does (the kit only covers Dark)',()=>{
 const media=[...css.matchAll(/@media \(prefers-color-scheme: dark\) \{([\s\S]*?)\n\}/g)].map(m=>m[1]).join('\n');
 assert.match(media,/\.ashbte-ui\[data-ashbte-theme="auto"\]\[data-ashbte-look="bold"\]\s*\{\s*--ashbte-card-bg:\s*var\(--ashbte-accent\)/);
 assert.match(media,/\.ashbte-ui\[data-ashbte-theme="auto"\]\[data-ashbte-look="editorial"\]\s*\{\s*--ashbte-card-bg:\s*transparent/);
 assert.match(media,/\.ashbte-ui\[data-ashbte-theme="auto"\]\[data-ashbte-look="glass"\]\s*\{[^}]*--ashbte-card-bg:\s*rgb\(255 255 255 \/ 0\.07\)/);
});

test('admin status pills are not restyled as buttons by the kit pill rule',()=>{
 const admin=read('assets/css/admin.css');
 const i=admin.indexOf('\n.ashbte-pill {');assert.ok(i>=0);
 const block=admin.slice(i,admin.indexOf('}',i));
 assert.match(block,/min-height:\s*0/);assert.match(block,/cursor:\s*default/);assert.match(block,/line-height:/);
});

test('Bold slider arrows use the readable ink on the accent',()=>{
 assert.match(css,/\.ashbte\[data-ashbte-look="bold"\] \.ashbte-slider__nav button\s*\{[^}]*color:\s*var\(--ashbte-action-text\)/);
});

test('Spotlight keeps Editorial flush at the sides and bottom',()=>{
 assert.match(css,/\.ashbte\[data-ashbte-look="editorial"\]\.ashbte--spotlight(?::not\([^{]*\))? \.ashbte-card\s*\{[^}]*padding-inline:\s*0;[^}]*padding-block-end:\s*0/);
});

test('the changelog tells theme developers about the border token change',()=>{
 const readme=read('readme.txt');
 const log=readme.slice(readme.indexOf('== Changelog =='));
 assert.match(log.slice(0,log.indexOf('= 1.4.0 =')),/--ashbte-card-border[\s\S]*--ashbte-line/);
});
