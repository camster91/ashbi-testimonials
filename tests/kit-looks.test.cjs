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
