/* Quick start: copy the review link and draw its QR code on the device. No network requests. */
(function (root) {
	'use strict';

	/** Square boolean matrix for a URL, encoded as UTF-8 with medium error correction. */
	function qrMatrix(text, factory) {
		const qrcode = factory || root.qrcode;
		qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
		const code = qrcode(0, 'M');
		code.addData(String(text), 'Byte');
		code.make();
		const size = code.getModuleCount();
		const rows = [];
		for (let r = 0; r < size; r++) {
			const row = [];
			for (let c = 0; c < size; c++) {
				row.push(code.isDark(r, c));
			}
			rows.push(row);
		}
		return rows;
	}

	if (typeof module === 'object' && module.exports) {
		module.exports = { qrMatrix };
		return;
	}

	const QUIET = 4;

	/** One SVG path for every dark module, with a white quiet zone. */
	function qrPath(matrix) {
		let d = '';
		matrix.forEach((row, r) => row.forEach((dark, c) => {
			if (dark) {
				d += 'M' + (c + QUIET) + ' ' + (r + QUIET) + 'h1v1h-1z';
			}
		}));
		return d;
	}

	function draw(svg, matrix) {
		const size = matrix.length + QUIET * 2;
		const ns = 'http://www.w3.org/2000/svg';
		svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
		svg.setAttribute('shape-rendering', 'crispEdges');
		const bg = document.createElementNS(ns, 'rect');
		bg.setAttribute('width', size);
		bg.setAttribute('height', size);
		bg.setAttribute('fill', '#ffffff');
		const path = document.createElementNS(ns, 'path');
		path.setAttribute('d', qrPath(matrix));
		path.setAttribute('fill', '#000000');
		svg.replaceChildren(bg, path);
		return size;
	}

	/** Draw the SVG into a temporary canvas and save it as a PNG. */
	function downloadPng(svg, size) {
		const scale = Math.max(8, Math.ceil(512 / size));
		const canvas = document.createElement('canvas');
		canvas.width = canvas.height = size * scale;
		const ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, canvas.width, canvas.height);
		ctx.fillStyle = '#000000';
		const path = new Path2D(svg.querySelector('path').getAttribute('d'));
		ctx.scale(scale, scale);
		ctx.fill(path);
		canvas.toBlob(blob => {
			const link = document.createElement('a');
			link.href = URL.createObjectURL(blob);
			link.download = 'leave-a-review-qr.png';
			document.body.appendChild(link);
			link.click();
			link.remove();
			setTimeout(() => URL.revokeObjectURL(link.href), 1000);
		}, 'image/png');
	}

	document.addEventListener('DOMContentLoaded', () => {
		document.querySelectorAll('[data-ashbte-copy]').forEach(button => {
			button.addEventListener('click', async () => {
				const field = document.querySelector(button.dataset.ashbteCopy);
				const status = button.parentNode.querySelector('.ashbte-qs__copied');
				try {
					await navigator.clipboard.writeText(field.value);
				} catch (e) {
					field.select();
					document.execCommand('copy');
				}
				if (status) {
					status.textContent = (root.ashbteQuickStart && root.ashbteQuickStart.copied) || 'Copied';
				}
			});
		});
		document.querySelectorAll('svg[data-ashbte-qr-url]').forEach(svg => {
			if (!svg.dataset.ashbteQrUrl || !root.qrcode) {
				return;
			}
			const size = draw(svg, qrMatrix(svg.dataset.ashbteQrUrl));
			const download = svg.parentNode.querySelector('[data-ashbte-qr-download]');
			if (download) {
				// The PNG is only made when asked.
				download.addEventListener('click', () => downloadPng(svg, size));
				download.hidden = false;
			}
		});
	});
})(typeof window !== 'undefined' ? window : globalThis);
