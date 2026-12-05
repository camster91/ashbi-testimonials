const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const blocks = ['testimonials', 'rating', 'review-form'].map(kind => JSON.parse(read(`blocks/${kind}/block.json`)));

test('block attributes carry no hard-coded English text defaults', () => {
  for (const block of blocks) {
    for (const key of ['title', 'button']) {
      const attr = block.attributes[key];
      assert.ok(!attr || !('default' in attr) || attr.default === '', `${block.name} ${key} default would override the translated shortcode default`);
    }
  }
});

test('each block has a distinct description', () => {
  const descriptions = blocks.map(block => block.description);
  assert.equal(new Set(descriptions).size, blocks.length, descriptions.join(' | '));
});

test('every admin.js string with a placeholder has a translators comment', () => {
  const lines = read('assets/js/admin.js').split('\n');
  const missing = [];
  lines.forEach((line, index) => {
    const call = /\b(?:__|_n|_x|_nx)\(\s*'((?:[^'\\]|\\.)*)'/g;
    let match;
    while ((match = call.exec(line))) {
      if (!/%(\d+\$)?[sd]/.test(match[1])) continue;
      const before = line.slice(0, match.index);
      const inline = /\/\*\s*translators:[^*]*\*\/\s*$/.test(before);
      const above = index > 0 && /^\s*\/\*\s*translators:.*\*\/\s*$/.test(lines[index - 1]) && !/\b(?:__|_n)\(/.test(before.replace(/sprintf\(\s*$/, ''));
      if (!inline && !above) missing.push(`${index + 1}: ${match[1]}`);
    }
  });
  assert.deepEqual(missing, []);
});

test('the honeypot label is translatable', () => {
  assert.doesNotMatch(read('includes/class-ashbte-form.php'), /<label>Website </);
});
