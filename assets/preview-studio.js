/* global McpPreviewStudio */
(function () {
	'use strict';
	const toolbar = document.getElementById('mcp-preview-toolbar');
	const image = document.getElementById('mcp-preview-image');
	if (!toolbar || !image) return;

	let selectedWidth = 1440;
	let screenshotUrl = null;
	const buttons = toolbar.querySelectorAll('.mcp-preview-size');
	const refresh = document.getElementById('mcp-preview-refresh');
	const capture = document.getElementById('mcp-preview-capture');
	const download = document.getElementById('mcp-preview-download');
	const status = document.getElementById('mcp-preview-result');

	function clearScreenshot() {
		if (screenshotUrl) URL.revokeObjectURL(screenshotUrl);
		screenshotUrl = null;
		if (image) { image.hidden = true; image.removeAttribute('src'); }
		if (download) { download.hidden = true; download.removeAttribute('href'); }
		if (status) status.textContent = '';
	}
	buttons.forEach(function (button) {
		button.addEventListener('click', function () {
			selectedWidth = Number(button.getAttribute('data-width'));
			image.style.width = String(selectedWidth) + 'px';
			buttons.forEach(function (item) {
				const active = item === button;
				item.setAttribute('aria-pressed', active ? 'true' : 'false');
				item.classList.toggle('button-primary', active);
			});
			clearScreenshot();
			if (capture) capture.click();
		});
	});
	if (refresh) refresh.addEventListener('click', function () {
		clearScreenshot();
		if (capture) capture.click();
	});

	if (!capture || typeof McpPreviewStudio === 'undefined') return;

	capture.addEventListener('click', async function () {
		capture.disabled = true;
		clearScreenshot();
		if (status) status.textContent = McpPreviewStudio.workingLabel;
		const params = new URLSearchParams({
			action: McpPreviewStudio.action,
			nonce: McpPreviewStudio.nonce,
			post_id: toolbar.getAttribute('data-post-id'),
			width: String(selectedWidth)
		});
		try {
			const response = await fetch(McpPreviewStudio.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
				body: params.toString(),
				cache: 'no-store'
			});
			const mime = (response.headers.get('Content-Type') || '').toLowerCase();
			if (!response.ok || mime.indexOf('image/png') !== 0) {
				let message = McpPreviewStudio.failureLabel;
				try {
					const error = await response.json();
					if (error && error.data && typeof error.data.message === 'string') {
						message += ': ' + error.data.message;
					} else if (error && error.data && error.data.error_code) {
						message += ': ' + error.data.error_code;
					}
				} catch (ignored) {}
				throw new Error(message);
			}
			const blob = await response.blob();
			if (!blob.size || blob.type !== 'image/png') throw new Error(McpPreviewStudio.failureLabel);
			screenshotUrl = URL.createObjectURL(blob);
			image.src = screenshotUrl;
			image.hidden = false;
			if (download) {
				download.href = screenshotUrl;
				download.download = 'divi-mcp-preview-' + selectedWidth + '.png';
				download.hidden = false;
			}
			if (status) status.textContent = 'PNG ' + selectedWidth + ' × 800 · ' + Math.round(blob.size / 1024) + ' KB';
		} catch (error) {
			if (status) status.textContent = error.message || McpPreviewStudio.failureLabel;
		} finally {
			capture.disabled = false;
		}
	});
	// First preview is generated on the WordPress server without any
	// frontend iframe or user screen-sharing permission.
	capture.click();
	window.addEventListener('pagehide', clearScreenshot);
}());
