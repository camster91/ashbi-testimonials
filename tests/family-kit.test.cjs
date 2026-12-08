const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');

test('ships the shared kit 1.0.0 built for the ashbte prefix',()=>{
 const kit=read('assets/ashbi-ui/front.css');
 assert.match(kit,/Ashbi UI kit: front end \(1\.0\.0\)/);
 assert.match(kit,/:where\(\.ashbte-ui\)/);
 assert.doesNotMatch(kit,/__P__|__VERSION__/);
 assert.equal(read('assets/ashbi-ui/VERSION').trim(),'1.0.0');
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
