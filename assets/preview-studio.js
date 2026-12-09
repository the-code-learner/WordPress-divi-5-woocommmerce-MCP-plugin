/* global McpPreviewStudio */
(function () {
	'use strict';
	const toolbar = document.getElementById('mcp-preview-toolbar');
	const frame = document.getElementById('mcp-preview-frame');
	if (!toolbar || !frame) return;

	let selectedWidth = 1440;
	let screenshotUrl = null;
	const buttons = toolbar.querySelectorAll('.mcp-preview-size');
	const refresh = document.getElementById('mcp-preview-refresh');
	const capture = document.getElementById('mcp-preview-capture');
	const localCapture = document.getElementById('mcp-preview-local-capture');
	const download = document.getElementById('mcp-preview-download');
	const status = document.getElementById('mcp-preview-result');
	const image = document.getElementById('mcp-preview-image');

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
			frame.width = String(selectedWidth);
			buttons.forEach(function (item) {
				const active = item === button;
				item.setAttribute('aria-pressed', active ? 'true' : 'false');
				item.classList.toggle('button-primary', active);
			});
			clearScreenshot();
		});
	});
	if (refresh) refresh.addEventListener('click', function () {
		// Same-origin WordPress preview; never reuse an old screenshot after a refresh.
		clearScreenshot();
		frame.src = frame.src;
	});

	// User-initiated browser capture works without Cloudflare. The browser
	// forces a tab/window chooser; capture never starts automatically.
	if (localCapture) {
		if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
			localCapture.disabled = true;
			localCapture.title = 'Screen capture is not supported by this browser.';
		} else {
			localCapture.addEventListener('click', async function () {
				localCapture.disabled = true;
				clearScreenshot();
				if (status) status.textContent = 'Select the open frontend preview tab in the browser sharing dialog.';
				let stream = null;
				let video = null;
				try {
					stream = await navigator.mediaDevices.getDisplayMedia({
						video: true,
						audio: false,
						preferCurrentTab: false
					});
					video = document.createElement('video');
					video.muted = true;
					video.playsInline = true;
					video.srcObject = stream;
					await video.play();
					// Browser compositor may need a frame after first playback.
					await new Promise(function (resolve) {
						requestAnimationFrame(function () { requestAnimationFrame(resolve); });
					});
					if (!video.videoWidth || !video.videoHeight) throw new Error('No video frame received.');
					const canvas = document.createElement('canvas');
					canvas.width = video.videoWidth;
					canvas.height = video.videoHeight;
					canvas.getContext('2d').drawImage(video, 0, 0);
					const blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/png'); });
					if (!blob || !blob.size) throw new Error('The browser could not create a PNG.');
					screenshotUrl = URL.createObjectURL(blob);
					image.src = screenshotUrl;
					image.hidden = false;
					if (download) {
						download.href = screenshotUrl;
						download.download = 'divi-browser-preview-' + toolbar.getAttribute('data-post-id') + '.png';
						download.hidden = false;
					}
					if (status) status.textContent = 'Local browser PNG ' + canvas.width + ' × ' + canvas.height + ' · no server upload';
				} catch (error) {
					if (status) status.textContent = 'Browser capture cancelled or unavailable: ' + (error.message || 'permission not granted');
				} finally {
					if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
					if (video) video.srcObject = null;
					localCapture.disabled = false;
				}
			});
		}
	}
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
	window.addEventListener('pagehide', clearScreenshot);
}());
