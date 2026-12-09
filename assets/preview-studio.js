/* global McpPreviewStudio */
(function () {
	'use strict';
	const toolbar = document.getElementById('mcp-preview-toolbar');
	const image = document.getElementById('mcp-preview-image');
	if (!toolbar || !image || typeof McpPreviewStudio === 'undefined') return;

	let selectedWidth = 1440;
	let lastMode = document.getElementById('mcp-preview-capture') ? 'browser' : 'layout';
	let previewUrl = null;
	let requestSequence = 0;
	const buttons = toolbar.querySelectorAll('.mcp-preview-size');
	const refresh = document.getElementById('mcp-preview-refresh');
	const browserButton = document.getElementById('mcp-preview-capture');
	const phpButton = document.getElementById('mcp-preview-wireframe');
	const layoutButton = document.getElementById('mcp-preview-layout');
	const download = document.getElementById('mcp-preview-download');
	const status = document.getElementById('mcp-preview-result');

	function clearPreview() {
		if (previewUrl) URL.revokeObjectURL(previewUrl);
		previewUrl = null;
		image.hidden = true;
		image.removeAttribute('src');
		if (download) { download.hidden = true; download.removeAttribute('href'); }
		if (status) status.textContent = '';
	}
	function setBusy(busy) {
		if (browserButton) browserButton.disabled = busy;
		if (phpButton) phpButton.disabled = busy;
		if (layoutButton) layoutButton.disabled = busy;
		if (refresh) refresh.disabled = busy;
	}

	async function requestPng(mode, failureNote, sequence) {
		const params = new URLSearchParams({
			action: McpPreviewStudio.action,
			nonce: McpPreviewStudio.nonce,
			post_id: toolbar.getAttribute('data-post-id'),
			width: String(selectedWidth),
			mode: mode
		});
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
		const kind = response.headers.get('X-MCP-Preview-Kind');
		if ((mode === 'wireframe' && kind !== 'structural-wireframe') ||
			(mode === 'layout' && kind !== 'layout-approximation') ||
			(mode === 'browser' && kind !== 'browser-screenshot')) {
			throw new Error('Unrecognized preview rendering mode.');
		}
		const blob = await response.blob();
		if (!blob.size || blob.type !== 'image/png') throw new Error(McpPreviewStudio.failureLabel);
		if (sequence !== requestSequence) return;
		previewUrl = URL.createObjectURL(blob);
		image.src = previewUrl;
		image.alt = mode === 'wireframe'
			? 'PHP structural block wireframe only, NOT a screenshot'
			: (mode === 'layout' ? 'PHP Divi layout approximation ONLY, NOT a screenshot' : 'Real Chromium screenshot generated on the WordPress server');
		image.hidden = false;
		if (download) {
			download.href = previewUrl;
			download.download = mode === 'wireframe'
				? 'divi-PHP-STRUCTURE-NOT-SCREENSHOT-' + selectedWidth + '.png'
				: (mode === 'layout' ? 'divi-PHP-LAYOUT-APPROX-NOT-SCREENSHOT-' + selectedWidth + '.png' : 'divi-browser-screenshot-' + selectedWidth + '.png');
			download.hidden = false;
		}
		const description = mode === 'wireframe' ? McpPreviewStudio.fallbackLabel : (mode === 'layout' ? McpPreviewStudio.layoutLabel : McpPreviewStudio.successLabel);
		if (status) status.textContent = (failureNote ? failureNote + ' ' : '') +
			description + ' · PNG ' + selectedWidth + ' × 800 · ' + Math.round(blob.size / 1024) + ' KB';
	}

	async function captureMode(mode) {
		lastMode = mode;
		requestSequence += 1;
		const sequence = requestSequence;
		clearPreview();
		setBusy(true);
		if (status) status.textContent = mode === 'browser'
			? McpPreviewStudio.workingLabel : (mode === 'layout' ? McpPreviewStudio.layoutLabel : McpPreviewStudio.fallbackLabel);
		try {
			await requestPng(mode, '', sequence);
		} catch (error) {
			const message = error && error.message ? error.message : McpPreviewStudio.failureLabel;
			if (mode === 'browser') {
				// Preserve the real Chromium failure in the visible status:
				// an approximate diagram is NEVER labelled a screenshot.
				try {
					await requestPng('layout', message + '.', sequence);
					lastMode = 'layout';
				} catch (fallbackError) {
					if (status) status.textContent = message + ' · PHP fallback: ' + fallbackError.message;
				}
			} else if (status) {
				status.textContent = message;
			}
		} finally {
			if (sequence === requestSequence) setBusy(false);
		}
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
			captureMode(lastMode);
		});
	});
	if (refresh) refresh.addEventListener('click', function () { captureMode(lastMode); });
	if (browserButton) browserButton.addEventListener('click', function () { captureMode('browser'); });
	if (phpButton) phpButton.addEventListener('click', function () { captureMode('wireframe'); });
	if (layoutButton) layoutButton.addEventListener('click', function () { captureMode('layout'); });
	// The visitor's browser ONLY displays server-generated PNG bytes: never
	// an iframe, client-side Divi rendering or a user-screen capture.
	captureMode(lastMode);
	window.addEventListener('pagehide', clearPreview);
}());
