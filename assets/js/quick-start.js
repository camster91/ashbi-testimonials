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

	function draw(canvas, matrix) {
		const quiet = 4;
		const scale = Math.max(4, Math.floor(240 / (matrix.length + quiet * 2)));
		const size = (matrix.length + quiet * 2) * scale;
		canvas.width = size;
		canvas.height = size;
		const ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, size, size);
		ctx.fillStyle = '#000000';
		matrix.forEach((row, r) => row.forEach((dark, c) => {
			if (dark) {
				ctx.fillRect((c + quiet) * scale, (r + quiet) * scale, scale, scale);
			}
		}));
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
		document.querySelectorAll('canvas[data-ashbte-qr-url]').forEach(canvas => {
			if (!canvas.dataset.ashbteQrUrl || !root.qrcode) {
				return;
			}
			draw(canvas, qrMatrix(canvas.dataset.ashbteQrUrl));
			const download = canvas.parentNode.querySelector('[data-ashbte-qr-download]');
			if (download) {
				// Make the PNG only when asked: reading pixels back at load can stall slow GPUs.
				download.addEventListener('click', () => {
					canvas.toBlob(blob => {
						const link = document.createElement('a');
						link.href = URL.createObjectURL(blob);
						link.download = 'leave-a-review-qr.png';
						document.body.appendChild(link);
						link.click();
						link.remove();
						setTimeout(() => URL.revokeObjectURL(link.href), 1000);
					}, 'image/png');
				});
				download.hidden = false;
			}
		});
	});
})(typeof window !== 'undefined' ? window : globalThis);
