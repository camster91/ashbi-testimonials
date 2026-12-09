// Kit 1.1.0: the looks come from the kit's looks.php (one list for every Ashbi
// plugin), and Corners (sharp, soft, round) are a choice next to the look.
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');

test('the kit list ships, in this plugin\'s text domain, and loads with the plugin',()=>{
 const looks=read('assets/ashbi-ui/looks.php');
 assert.match(looks,/function ashbte_kit_looks\(/);
 assert.match(looks,/'aura'\s*=>/);
 assert.match(looks,/'ashbi-testimonials'/);
 assert.doesNotMatch(looks,/__P__|__DOMAIN__|__VERSION__/);
 assert.match(read('ashbi-testimonials.php'),/require_once ASHBTE_PLUGIN_DIR \. 'assets\/ashbi-ui\/looks\.php';/);
 assert.match(read('scripts/check-package.sh'),/assets\/ashbi-ui\/looks\.php/);
});

test('no hard-coded look list remains',()=>{
 const problems=[];
 const walk=p=>{const full=path.join(root,p);if(!fs.existsSync(full))return;if(fs.statSync(full).isDirectory())fs.readdirSync(full).forEach(f=>walk(path.join(p,f)));else if(/\.(php|js)$/.test(p)&&!p.includes('ashbi-ui'))read(p).split('\n').forEach((line,i)=>{if(/['"]editorial['"]/.test(line))problems.push(p+':'+(i+1)+': '+line.trim().slice(0,120));});};
 ['includes','admin','assets/js','blocks','ashbi-testimonials.php'].forEach(walk);
 assert.deepEqual(problems,[]);
 assert.doesNotMatch(read('includes/class-ashbte-presets.php'),/minimal, editorial, bold or glass/,'the preset error names no look list');
});

test('every place that sets a look also sets corners',()=>{
 assert.match(read('includes/class-ashbte-shortcode.php'),/'corners'\s*=>\s*''/);
 assert.match(read('includes/class-ashbte-shortcode.php'),/ashbte_kit_sanitize_corners\(/);
 assert.match(read('includes/class-ashbte-render.php'),/data-ashbte-corners=/);
 assert.match(read('includes/class-ashbte-presets.php'),/'corners'/);
 assert.match(read('includes/class-ashbte-elementor-widget.php'),/add_control\(\s*'corners'/);
 assert.match(read('admin/views/presets.php'),/name="corners"/);
 assert.match(read('admin/views/collection.php'),/name="corners"/);
 assert.match(read('assets/js/admin.js'),/atts\.corners/);
 const block=JSON.parse(read('blocks/testimonials/block.json'));
 assert.deepEqual(block.attributes.corners,{type:'string',default:''});
 const blocks=read('assets/js/blocks.js');
 assert.match(blocks,/key: 'corners'/);
 assert.match(blocks,/ashbteBlocks\.looks/);
 assert.match(read('includes/class-ashbte-editors.php'),/'looks'\s*=>\s*ashbte_kit_options\( 'looks' \)/);
});

test('corners print only when set',()=>{
 const render=read('includes/class-ashbte-render.php');
 assert.match(render,/\$corners\s*\?\s*' data-ashbte-corners="'/);
});

const css=read('assets/css/frontend.css');
const block=sel=>{const i=css.indexOf('\n'+sel+' {');assert.ok(i>=0,sel+' rule exists');return css.slice(i,css.indexOf('}',i));};

test('cards and the summary keep the kit card image (Aura\'s soft gradient)',()=>{
 for(const sel of ['.ashbte-card','.ashbte-summary']) assert.match(block(sel),/background-image:\s*var\(--ashbte-card-image\)/,sel+' must not wipe the kit card image with its background shorthand');
});

test('every Bold-only rule has a new-look counterpart or a reason it needs none',()=>{
 // Bold fills the card with the accent, so its text switches to the computed ink.
 // Glow, Brutal and Aura keep a page-coloured or lightly tinted card, so normal ink stays readable.
 const noCounterpart={'.ashbte[data-ashbte-look="bold"] :is(.ashbte-card, .ashbte-summary)':'accent fill only',
  '.ashbte[data-ashbte-look="bold"] :is(.ashbte-card, .ashbte-summary) a':'accent fill only',
  '.ashbte[data-ashbte-look="bold"] .ashbte-slider__nav button':'accent fill only',
  '.ashbte-ui[data-ashbte-theme="auto"][data-ashbte-look="bold"]':'kit 1.0.0 gap; kit 1.1.0 covers auto for the new looks'};
 const bold=[...css.matchAll(/^\s*([^{}\n]*data-ashbte-look="bold"[^{}\n]*)\{/gm)].map(m=>m[1].trim());
 assert.ok(bold.length>0);
 for(const sel of bold){
  if(noCounterpart[sel]) continue;
  for(const look of ['glow','brutal','aura']) assert.ok(css.includes(sel.replace('"bold"','"'+look+'"')),sel+' needs a '+look+' counterpart');
 }
});

test('the browser fixture covers the new looks with a light accent and both corner extremes',()=>{
 const fixture=read('tests/wordpress-browser-fixture.php');
 assert.match(fixture,/foreach \( array\( 'glow', 'brutal', 'aura' \) as \$look \)[\s\S]*?array\( \$look, 'light', '#ffd400'[\s\S]*?array\( \$look, 'dark', '#ffd400'/);
 assert.match(fixture,/corners="%/);
 assert.match(fixture,/'round'/);assert.match(fixture,/'sharp'/);
 const flows=read('tests/browser-flows.cjs');
 assert.match(flows,/cases\.length,32/);
 assert.match(flows,/borderTopLeftRadius/);
});

test('the admin look picker has a swatch for every look',()=>{
 const admin=read('assets/css/admin.css');
 for(const look of ['glow','brutal','aura']) assert.match(admin,new RegExp('\\.ashbte-look-opt--'+look+' i'));
});

test('the readme mentions the new looks and Corners',()=>{
 const readme=read('readme.txt');
 assert.match(readme,/Glow, Brutal and Aura/);
 assert.match(readme,/Corners/);
});

test('muted text on the new looks\' tinted cards is mixed from the text colour (grey fails on a tint)',()=>{
 const m=css.match(/\.ashbte\[data-ashbte-look="glow"\] :is\(\.ashbte-card, \.ashbte-summary\),\s*\.ashbte\[data-ashbte-look="brutal"\] :is\(\.ashbte-card, \.ashbte-summary\),\s*\.ashbte\[data-ashbte-look="aura"\] :is\(\.ashbte-card, \.ashbte-summary\) \{([^}]*)\}/);
 assert.ok(m,'one rule covers the three new looks');
 assert.match(m[1],/--ashbte-muted:\s*color-mix\(in srgb, var\(--ashbte-text\) 78%, var\(--ashbte-card-bg\)\)/);
});
