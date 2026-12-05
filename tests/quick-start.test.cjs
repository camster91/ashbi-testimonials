const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

test('quick start script makes no network requests', () => {
  // The SVG namespace is an identifier, not a request.
  const source = read('assets/js/quick-start.js').replace("'http://www.w3.org/2000/svg'", "''");
  assert.doesNotMatch(source, /fetch\(|XMLHttpRequest|sendBeacon|https?:\/\//);
});

test('vendored QR library keeps its MIT licence header and is credited', () => {
  assert.match(read('assets/js/vendor/qrcode.js').slice(0, 600), /Copyright \(c\) 2009 Kazuhiko Arase[\s\S]*Licensed under the MIT license/);
  assert.match(read('THIRD-PARTY-NOTICES.md'), /qrcode-generator 1\.4\.4[\s\S]*MIT[\s\S]*sha512-HM7yY8O2ilqhmULxGMpcHSF1EhJJ9yBj8gvDEuZ6M\+KGJ0YY2hKpnXvRD\+hZPLrDVck3ExIGhmPtSdcjC\+guuw==/);
});

test('qrMatrix turns a review link into a square QR matrix', () => {
  const { qrMatrix } = require(path.join(root, 'assets/js/quick-start.js'));
  const factory = require(path.join(root, 'assets/js/vendor/qrcode.js'));
  for (const url of ['https://example.test/leave-a-review/', 'https://example.test/avis-clienté/']) {
    const matrix = qrMatrix(url, factory);
    assert.ok(matrix.length >= 21, 'at least a version 1 code');
    assert.ok(matrix.every(row => row.length === matrix.length && row.every(cell => typeof cell === 'boolean')), 'square boolean grid');
    assert.deepEqual(matrix[0].slice(0, 7), [true, true, true, true, true, true, true], 'top-left finder pattern');
  }
});

test('quick start screen escapes output and checks nonces', () => {
  const view = read('admin/views/quick-start.php');
  assert.match(view, /wp_nonce_field\( 'ashbte_quick_start' \)/);
  assert.match(view, /wp_nonce_field\( 'ashbte_quick_start_publish' \)/);
  assert.doesNotMatch(view, /echo \$(?!ashbte_)/, 'no raw echo of unprefixed variables');
});

test('the QR code is an SVG; a PNG is only made when Download is clicked', () => {
  const source = read('assets/js/quick-start.js');
  assert.doesNotMatch(source, /toDataURL/);
  assert.match(read('admin/views/quick-start.php'), /<svg class="ashbte-qs__qr"/);
  assert.match(source, /addEventListener\('click', \(\) => downloadPng\(svg, size\)\)/);
});
