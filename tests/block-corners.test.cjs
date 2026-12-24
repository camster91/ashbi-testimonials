'use strict';
// The block editor's Corners control with design presets (runs assets/js/blocks.js against a tiny wp stub).
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function editor(presets) {
	const blocks = {};
	const tag = name => name;
	const wp = {
		element: { createElement: (type, props, ...children) => ({ type, props: props || {}, children }) },
		i18n: { __: t => t },
		blockEditor: { InspectorControls: tag('InspectorControls'), useBlockProps: () => ({}) },
		components: Object.fromEntries(['Button', 'PanelBody', 'TextControl', 'SelectControl', 'RangeControl', 'ToggleControl', 'Placeholder', 'Disabled'].map(n => [n, n])),
		serverSideRender: { ServerSideRender: 'ServerSideRender' },
		blocks: { registerBlockType: (name, def) => { blocks[name] = def; } },
	};
	const ashbteBlocks = {
		blocks: [{ name: 'ashbte/testimonials', title: 'Testimonials', attributes: {}, supports: {} }],
		collections: [], presets,
		looks: [['minimal', 'Minimal', '']], corners: [['', 'Look default', ''], ['soft', 'Soft', ''], ['round', 'Round', '']],
		shadows: [['', 'Use the preset', ''], ['look', "Look's own shadow", ''], ['none', 'None', ''], ['soft', 'Soft', ''], ['hard', 'Hard', '']],
		fonts: [['', 'Use the preset', ''], ['theme', 'Theme font', ''], ['serif', 'Serif', ''], ['grotesk', 'Grotesk', ''], ['mono', 'Mono', '']],
	};
	vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'blocks.js'), 'utf8'), { window: { wp }, ashbteBlocks });
	return blocks['ashbte/testimonials'];
}

function find(node, key) {
	if (!node || typeof node !== 'object') return null;
	if (node.props && node.props.key === key) return node;
	for (const child of [...(node.children || []), ...(Array.isArray(node.props?.children) ? node.props.children : [])].flat()) {
		const hit = find(child, key);
		if (hit) return hit;
	}
	return null;
}

const presets = [
	{ value: 'soft-one', label: 'Soft one', settings: { layout: 'grid', theme: 'light', accent: '#2457ff', corners: 'soft' } },
	{ value: 'plain', label: 'Plain', settings: { layout: 'grid', theme: 'light', accent: '#2457ff' } },
];

test('switching to a preset without corners clears the corners the last preset copied in', () => {
	const block = editor(presets);
	let attrs = { scope: 'all', preset: 'soft-one', corners: 'soft', look: 'minimal', layout: 'grid', theme: 'light', accent: '' };
	const setAttributes = next => { attrs = { ...attrs, ...next }; };
	find(block.edit({ attributes: attrs, setAttributes }), 'preset').props.onChange('plain');
	assert.equal(attrs.preset, 'plain');
	assert.equal(attrs.corners, '', 'stale Soft corners would keep showing on the page');
});

test('a preset with corners sets them; the Corners select is locked only while the preset sets corners', () => {
	const block = editor(presets);
	let attrs = { scope: 'all', preset: '', corners: 'round', look: 'minimal', layout: 'grid', theme: 'light', accent: '' };
	const setAttributes = next => { attrs = { ...attrs, ...next }; };
	find(block.edit({ attributes: attrs, setAttributes }), 'preset').props.onChange('soft-one');
	assert.equal(attrs.corners, 'soft');
	assert.equal(find(block.edit({ attributes: attrs, setAttributes }), 'corners').props.disabled, true);
	find(block.edit({ attributes: attrs, setAttributes }), 'preset').props.onChange('plain');
	assert.equal(find(block.edit({ attributes: attrs, setAttributes }), 'corners').props.disabled, false, 'a preset without corners leaves the block\'s own');
});

test('switching presets never copies shadow or font, and both stay editable', () => {
	const block = editor([...presets, { value: 'mono', label: 'Mono', settings: { layout: 'grid', theme: 'light', accent: '', shadow: 'hard', font: 'mono' } }]);
	let attrs = { scope: 'all', preset: '', corners: '', shadow: 'soft', font: 'serif', look: 'minimal', layout: 'grid', theme: 'light', accent: '' };
	const setAttributes = next => { attrs = { ...attrs, ...next }; };
	const view = () => block.edit({ attributes: attrs, setAttributes });
	const labels = key => Array.from(find(view(), key).props.options, o => o.label);
	assert.deepEqual(labels('shadow'), ['Look default', 'None', 'Soft', 'Hard']);
	assert.deepEqual(labels('font'), ['Match theme', 'Serif', 'Grotesk', 'Mono']);
	find(view(), 'preset').props.onChange('mono');
	assert.equal(attrs.preset, 'mono');
	assert.equal(attrs.shadow, '', 'a copy would go stale when the preset changes');
	assert.equal(attrs.font, '');
	assert.deepEqual(labels('shadow'), ['Use the preset', "Look's own shadow", 'None', 'Soft', 'Hard']);
	assert.deepEqual(labels('font'), ['Use the preset', 'Theme font', 'Serif', 'Grotesk', 'Mono']);
	for (const key of ['shadow', 'font']) {
		assert.ok(!find(view(), key).props.disabled, key + ' stays editable with a preset');
		find(view(), key).props.onChange(key === 'font' ? 'theme' : 'look');
	}
	assert.equal(attrs.font, 'theme');
	assert.equal(attrs.shadow, 'look');
});
