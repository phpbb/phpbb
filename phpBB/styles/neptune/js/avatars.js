/**
 * Crop an uploaded avatar in a dialog, then save it in the same step: a library-free replacement
 * for assets/javascript/phpbb-avatars.js and jquery-cropper.js. Needs Cropper.js (window.Cropper)
 * and Hermite (window.Hermite_class) from assets/.
 *
 * Choosing an image opens <dialog id="avatar-cropper">. Its Submit crops and saves:
 * - UCP profile: the cropped image replaces `avatar_upload_file` and the form is posted with AJAX;
 *   ucp_profile answers with JSON, and errors stay in the dialog.
 * - Group avatar (ucp_groups has no AJAX answer): the cropped file goes into the file input and
 *   the group form is submitted normally.
 * Closing the dialog discards the chosen file. The upload driver still validates the file.
 * Without JavaScript, <dialog> support or the cropper, the form posts the file as chosen.
 */
(() => {
	'use strict';

	const input = document.getElementById('avatar_upload_file');
	const settings = document.getElementById('avatar-cropper-data');
	const dialog = document.getElementById('avatar-cropper');
	const image = document.getElementById('avatar-cropper-image');

	if (!input || !settings || !dialog || !image || typeof dialog.showModal !== 'function' || typeof window.Cropper !== 'function') {
		return;
	}

	const form = input.form;
	const driverSelect = document.getElementById('avatar_driver');
	const box = document.querySelector('.c-avatar-box');
	const stage = dialog.querySelector('.c-avatar-cropper-stage');
	const preview = dialog.querySelector('.c-avatar-cropper-preview');
	const zoomRange = document.getElementById('avatar-cropper-zoom');
	const saveButton = document.getElementById('avatar-cropper-save');
	const errorBox = document.getElementById('avatar-cropper-error');
	const errorText = errorBox ? errorBox.querySelector('.avatar-cropper-error-text') : null;

	// The zoom slider runs from "whole image fits" (0) to four times that (100)
	const ZOOM_RANGE = 3;
	const MOVE_STEP = 10;

	const number = (value, fallback) => (Number.isFinite(Number(value)) && Number(value) > 0 ? Number(value) : fallback);
	const size = {
		minWidth: number(settings.dataset.minWidth, 1),
		minHeight: number(settings.dataset.minHeight, 1),
		maxWidth: number(settings.dataset.maxWidth, 90),
		maxHeight: number(settings.dataset.maxHeight, 90),
	};

	// The board's allowed extensions (".gif,.jpg,.png,...") decide which formats we may send
	const allowed = (settings.dataset.allowedExtensions || '').toLowerCase().split(',').map(ext => ext.trim().replace(/^\./, ''));

	let cropper = null;
	let objectUrl = null;
	let fitRatio = 1;
	let busy = false;
	let saved = false;
	let clamping = false;

	/**
	 * Pick the output format. PNG keeps transparency but is large for photos, and the default
	 * avatar_filesize is only 6 KiB, so a photo is sent as JPEG when the board allows it.
	 *
	 * @param {File} file The chosen file
	 * @returns {{type: string, ext: string, quality: number|undefined}}
	 */
	function outputFormat(file) {
		if (file.type === 'image/jpeg' && (allowed.includes('jpg') || allowed.includes('jpeg'))) {
			return { type: 'image/jpeg', ext: allowed.includes('jpg') ? 'jpg' : 'jpeg', quality: 0.9 };
		}

		if (file.type === 'image/webp' && allowed.includes('webp')) {
			return { type: 'image/webp', ext: 'webp', quality: 0.9 };
		}

		return { type: 'image/png', ext: 'png', quality: undefined };
	}

	/**
	 * @param {string} html Error message(s), HTML as sent by phpBB; empty hides the box
	 */
	function showError(html) {
		if (!errorBox || !errorText) {
			return;
		}

		errorText.innerHTML = html || '';
		errorBox.hidden = !html;

		// The box sits at the end of the dialog's scrolling body, below the stage, preview and
		// tools: on a phone it starts below the fold, so a rejected upload would look like Save
		// did nothing. 'nearest' scrolls only as far as needed (and not at all when it is in view).
		if (html) {
			errorBox.scrollIntoView({ block: 'nearest' });
		}
	}

	/**
	 * Disable the dialog's controls while the upload runs. The focused one is only marked
	 * aria-disabled, as disabling it would drop keyboard focus to <body>.
	 *
	 * @param {boolean} state
	 */
	function setBusy(state) {
		busy = state;
		dialog.setAttribute('aria-busy', String(state));
		dialog.querySelectorAll('button, input').forEach((control) => {
			if (state && control === document.activeElement) {
				control.setAttribute('aria-disabled', 'true');
			} else {
				control.disabled = state;
				control.removeAttribute('aria-disabled');
			}
		});
	}

	/**
	 * Keep the crop area within the admin's minimum size, in source-image pixels.
	 *
	 * @param {CustomEvent} event Cropper.js crop event
	 */
	function onCrop(event) {
		const { width, height } = event.detail;
		const source = cropper ? cropper.getImageData() : null;

		// setData() fires another crop event; an image below the minimum can never satisfy it
		if (clamping || !source || source.naturalWidth < size.minWidth || source.naturalHeight < size.minHeight) {
			return;
		}

		if (width < size.minWidth || height < size.minHeight) {
			clamping = true;
			cropper.setData({
				width: Math.max(size.minWidth, width),
				height: Math.max(size.minHeight, height),
			});
			clamping = false;
		}
	}

	/**
	 * Mirror wheel, pinch and button zoom on the slider.
	 *
	 * @param {CustomEvent} event Cropper.js zoom event
	 */
	function onZoom(event) {
		if (zoomRange) {
			const value = ((event.detail.ratio / fitRatio) - 1) / ZOOM_RANGE * 100;
			zoomRange.value = String(Math.round(Math.min(100, Math.max(0, value))));
		}
	}

	/**
	 * Open the chosen file in the dialog.
	 *
	 * @param {File} file
	 */
	function open(file) {
		release();
		saved = false;
		showError('');
		objectUrl = URL.createObjectURL(file);
		image.src = objectUrl;
		dialog.showModal();

		// Created after showModal() so the stage has its size
		cropper = new window.Cropper(image, {
			aspectRatio: size.maxWidth / size.maxHeight,
			viewMode: 1,
			dragMode: 'move',
			autoCropArea: 1,
			responsive: true,
			toggleDragModeOnDblclick: false,
			preview: preview || '',
			crop: onCrop,
			zoom: onZoom,
			ready() {
				const imageData = cropper.getImageData();
				fitRatio = imageData.width / imageData.naturalWidth || 1;
				if (zoomRange) {
					zoomRange.value = '0';
				}
			},
		});
	}

	/**
	 * Destroy the cropper and free the image URL.
	 */
	function release() {
		if (cropper) {
			cropper.destroy();
			cropper = null;
		}

		if (objectUrl) {
			URL.revokeObjectURL(objectUrl);
			objectUrl = null;
		}

		image.removeAttribute('src');
	}

	/**
	 * Tear down after the dialog closed, and forget the file unless it was saved. Idempotent:
	 * called directly by every close path in this file, and again from the dialog's `close`
	 * event, which also covers Escape. The event alone is not enough, as it is dispatched
	 * asynchronously and not at all in some embedded or background views.
	 */
	function teardown() {
		// A late `close` event must not undo a dialog that was opened again since
		if (dialog.open) {
			return;
		}

		release();
		setBusy(false);

		if (!saved) {
			input.value = '';
		}
	}

	/**
	 * Close the dialog and tear down right away.
	 */
	function closeDialog() {
		if (dialog.open) {
			dialog.close();
		}
		teardown();
	}

	dialog.addEventListener('close', teardown);

	// Escape must not close the dialog while the upload runs
	dialog.addEventListener('cancel', (event) => {
		event.preventDefault();
		if (!busy) {
			closeDialog();
		}
	});

	input.addEventListener('change', () => {
		const file = input.files && input.files[0];

		if (!file || !file.type.startsWith('image/')) {
			return;
		}

		// Not an image the browser can show: leave it to the server to reject
		const probe = new Image();
		const url = URL.createObjectURL(file);
		probe.onload = () => {
			URL.revokeObjectURL(url);
			// Unless another file or avatar type was chosen meanwhile
			if (input.files[0] === file && !dialog.open) {
				open(file);
			}
		};
		probe.onerror = () => URL.revokeObjectURL(url);
		probe.src = url;
	});

	// Buttons: data-cropper-action="method[,arg1[,arg2]]" calls that Cropper.js method
	dialog.querySelectorAll('[data-cropper-action]').forEach((button) => {
		button.addEventListener('click', () => {
			if (busy) {
				return;
			}
			const [action, ...args] = button.dataset.cropperAction.split(',');

			if (action === 'cancel') {
				closeDialog();
				return;
			}

			if (!cropper) {
				return;
			}

			if (action === 'scaleX' || action === 'scaleY') {
				// Flip: set the opposite of the current scale
				cropper[action](-(cropper.getData()[action] || 1));
			} else if (action === 'reset') {
				cropper.reset();
				if (zoomRange) {
					zoomRange.value = '0';
				}
			} else if (typeof cropper[action] === 'function') {
				cropper[action](...args.map(Number));
			}
		});
	});

	if (zoomRange) {
		zoomRange.addEventListener('input', () => {
			if (cropper && !busy) {
				cropper.zoomTo(fitRatio * (1 + (Number(zoomRange.value) / 100) * ZOOM_RANGE));
			}
		});
	}

	// Arrow keys move the image while the stage has focus, as the move buttons did in prosilver
	if (stage) {
		stage.addEventListener('keydown', (event) => {
			const moves = { ArrowLeft: [-MOVE_STEP, 0], ArrowRight: [MOVE_STEP, 0], ArrowUp: [0, -MOVE_STEP], ArrowDown: [0, MOVE_STEP] };

			if (cropper && !busy && moves[event.key]) {
				event.preventDefault();
				cropper.move(...moves[event.key]);
			}
		});
	}

	// Switching to another avatar type drops the upload, as prosilver does
	if (driverSelect) {
		driverSelect.addEventListener('change', () => {
			if (driverSelect.value !== 'avatar_driver_upload') {
				input.value = '';
			}
		});
	}

	/**
	 * Show the new avatar in the "current image" box.
	 *
	 * @param {string} dataUrl
	 */
	function showAsCurrent(dataUrl) {
		if (!box) {
			return;
		}

		const img = document.createElement('img');
		img.src = dataUrl;
		img.alt = '';
		img.width = size.maxWidth;
		img.height = size.maxHeight;
		img.className = 'avatar block max-w-full h-auto rounded-xl';
		box.replaceChildren(img);
	}

	/**
	 * Handle ucp_profile's JSON answer.
	 *
	 * @param {object|null} response Parsed JSON, or null when the reply was not JSON
	 * @param {string} dataUrl The uploaded image
	 */
	function done(response, dataUrl) {
		if (response && response.success && !response.error && response.MESSAGE_TITLE) {
			saved = true;
			closeDialog();
			showAsCurrent(dataUrl);
			phpbb.alert(response.MESSAGE_TITLE, response.MESSAGE_TEXT);

			if (response.REFRESH_DATA && response.REFRESH_DATA.url) {
				setTimeout(() => {
					window.location = response.REFRESH_DATA.url.replace(/&amp;/g, '&');
				}, (response.REFRESH_DATA.time || 3) * 1000);
			}
			return;
		}

		// Errors stay in the dialog, so the crop can be adjusted and saved again
		setBusy(false);
		if (response && response.error) {
			showError((response.error.messages || []).join('<br>'));
		} else {
			// trigger_error() (the board was disabled, the account banned) or an exception: core's own words
			showError((response && (response.MESSAGE_TEXT || response.message)) || settings.dataset.lErrorText || '');
		}
	}

	saveButton.addEventListener('click', () => {
		if (!cropper || busy || !input.files || !input.files[0]) {
			return;
		}

		const file = input.files[0];
		const format = outputFormat(file);

		// A cleared crop box would give no canvas
		if (!cropper.cropped) {
			cropper.crop();
		}

		const canvas = cropper.getCroppedCanvas({
			maxWidth: 4096,
			maxHeight: 4096,
			imageSmoothingQuality: 'high',
			// JPEG has no alpha; fill what would otherwise turn black
			fillColor: format.type === 'image/jpeg' ? '#fff' : 'transparent',
		});

		if (!canvas) {
			return;
		}

		// Never larger than the maximum, never smaller than the minimum, no needless upscaling
		const width = Math.round(Math.min(size.maxWidth, Math.max(size.minWidth, canvas.width)));
		const height = Math.round(Math.min(size.maxHeight, Math.max(size.minHeight, canvas.height)));

		if (typeof window.Hermite_class === 'function' && (width !== canvas.width || height !== canvas.height)) {
			new window.Hermite_class().resample_single(canvas, width, height, true);
		}

		showError('');
		setBusy(true);

		canvas.toBlob((blob) => {
			if (!blob) {
				done(null, '');
				return;
			}

			const upload = new File([blob], file.name.replace(/\.[^/\\.]+$/, '') + '.' + format.ext, { type: format.type });
			const dataUrl = canvas.toDataURL(format.type, format.quality);
			const submitter = form.querySelector('input[type="submit"][name="submit"]');

			// Group avatar: ucp_groups answers with a page, not JSON. Hand the cropped file to the
			// form and submit it with the group form's own button.
			if (!submitter) {
				const transfer = new DataTransfer();
				transfer.items.add(upload);
				input.files = transfer.files;
				// A new upload replaces the avatar. With "Delete avatar" still ticked, core's group
				// handler asks to delete instead and drops the upload, so the tick goes (as below).
				form.querySelectorAll('input[name="avatar_delete"]').forEach((box) => {
					box.checked = false;
				});
				saved = true;
				closeDialog();
				showAsCurrent(dataUrl);
				// theme.js's submitFormWith: Safari 15.x has no requestSubmit, and a throw here,
				// after the dialog has closed, would leave the cropped avatar unsent without a word
				const update = form.querySelector('input[type="submit"][name="update"]');
				if (typeof submitFormWith === 'function') {
					submitFormWith(form, update);
				} else {
					form.requestSubmit(update || undefined);
				}
				return;
			}

			const formData = new FormData(form);
			// A new upload replaces the avatar. With "Delete avatar" still ticked, core would
			// answer with its delete confirmation page instead of JSON, so the tick goes.
			formData.delete('avatar_delete');
			form.querySelectorAll('input[name="avatar_delete"]').forEach((box) => {
				box.checked = false;
			});
			formData.set('avatar_upload_file', upload);
			formData.set(submitter.name, submitter.value);

			// A stalled upload must not leave the dialog locked (setBusy): give up after 60 s and
			// report it like any other failed upload
			const controller = new AbortController();
			const timer = setTimeout(() => controller.abort(), 60000);
			fetch(form.action, {
				method: 'POST',
				body: formData,
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' },
				signal: controller.signal,
			})
				.then(response => response.json().catch(() => null))
				.then(response => done(response, dataUrl))
				.catch(() => done(null, dataUrl))
				.finally(() => clearTimeout(timer));
		}, format.type, format.quality);
	});
})();
