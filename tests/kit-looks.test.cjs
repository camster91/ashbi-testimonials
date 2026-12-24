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
 assert.match(flows,/cases\.length,74/);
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

// Kit 1.2.0: Shadow, Font and Match my site.
test('the kit is 1.2.0, and every place that sets corners also sets shadow and font',()=>{
 assert.equal(read('assets/ashbi-ui/VERSION').trim(),'1.2.0');
 const block=JSON.parse(read('blocks/testimonials/block.json'));
 for(const [key,kind] of [['shadow','shadows'],['font','fonts']]){
  assert.match(read('includes/class-ashbte-shortcode.php'),new RegExp("'"+key+"'\\s*=>\\s*''"));
  assert.match(read('includes/class-ashbte-shortcode.php'),new RegExp("ashbte_kit_resolve\\( '"+kind+"'"));
  assert.match(read('includes/class-ashbte-render.php'),new RegExp("\\$"+key+"\\s*\\?\\s*' data-ashbte-"+key+'="'));
  assert.match(read('includes/class-ashbte-presets.php'),new RegExp("'"+key+"'"));
  assert.match(read('includes/class-ashbte-elementor-widget.php'),new RegExp("'"+kind+"'"));
  assert.match(read('includes/class-ashbte-editors.php'),new RegExp("ashbte_kit_placement_options\\( '"+kind+"'"));
  assert.deepEqual(block.attributes[key],{type:'string',default:''});
 }
});

test('both admin screens offer Shadow, Font and Match my site',()=>{
 for(const file of ['admin/views/presets.php','admin/views/collection.php']){
  const view=read(file);
  assert.match(view,/name="shadow"[\s\S]{0,120}ashbte_kit_shadows\(\)/,file);
  assert.match(view,/name="font"[\s\S]{0,160}ashbte_kit_fonts\(\)/,file);
  assert.match(view,/<button type="button" class="button" data-ashbte-match="(preset|builder)"/,file);
  assert.match(view,/data-ashbte-match-note role="status"/,file);
 }
});

test('the shortcode builder adds shadow and font only when chosen',()=>{
 const js=read('assets/js/admin.js');
 const body=js.slice(js.indexOf('function builderAtts()'),js.indexOf('let previewRevision'));
 const run=(shadow,font)=>{
  const els={columns:{value:'3'},limit:{value:'9'},orderby:{value:'date'},min_rating:{value:'0'},theme:{value:'light'},words:{value:'0'},summary:{},load_more:{},featured:{},verified:{},product_current:{}};
  const pick={'select[name="shadow"]':{value:shadow},'select[name="font"]':{value:font}};
  return new Function('builder','collectionSlug','$','$$','defaultParts',body+';return builderAtts();')({elements:els},'',sel=>pick[sel],()=>[],[]);
 };
 assert.deepEqual(run('',''),{layout:'grid'});
 assert.deepEqual(run('hard','mono'),{layout:'grid',shadow:'hard',font:'mono'});
});

test('a chosen Shadow also wins on Glass in Auto on a dark system',()=>{
 for(const m of css.matchAll(/([^{}]*)\{[^{}]*--ashbte-card-shadow:[^{}]*\}/g)) if(/data-ashbte-look/.test(m[1])) assert.match(m[1],/:not\(\[data-ashbte-shadow\]\)/,m[1].trim());
});
test('a chosen Shadow has room: Editorial spotlight keeps its padding, sliders do not cut it off',()=>{
 assert.match(css,/\[data-ashbte-look="editorial"\]\.ashbte--spotlight:not\(\[data-ashbte-shadow="soft"\], \[data-ashbte-shadow="hard"\]\) \.ashbte-card \{ padding-inline: 0/);
 assert.match(css,/:is\(\[data-ashbte-shadow="soft"\], \[data-ashbte-shadow="hard"\]\) \.ashbte-slider__track \{[^}]*padding: 4px 8px 36px/);
});
