/**
 * phpBB Neptune: attachment uploader for the posting form (posting_attach_body.html).
 *
 * The native counterpart of prosilver's plupload.html + assets/javascript/plupload.js, without
 * plupload or jQuery. It talks to core exactly the way plupload does, so nothing changes on the
 * server (phpbb\plupload\plupload, message_parser::parse_attachments()):
 *
 * - Every request is a multipart POST to S_PLUPLOAD_URL with the headers
 *   X-PHPBB-USING-PLUPLOAD: 1 and X-Requested-With: XMLHttpRequest, and carries the current
 *   attachment list as attachment_data[i][key], the comments as comment_list[i], plus
 *   creation_time and form_token from the form.
 * - Upload: add_file, real_filename, name (a unique name keeping the extension) and fileupload.
 *   A file larger than CHUNK_SIZE goes in slices with chunk / chunks; the server answers each
 *   slice but the last with {result: null}. The last answer is {data: [...], download_url},
 *   with the new file at data[0].
 * - Delete: delete_file[i]. The answer is the new attachment list.
 * - Errors come back as {error: {message}}, or as {title, message} from trigger_error().
 *
 * Requests run one at a time, deletes included, because each one sends the list the server
 * has to continue from. [attachment=n] BBCodes in the message are renumbered on every change,
 * as plupload.js does.
 *
 * Without this file the panel stays a plain form: one file per submit, deleting by submit.
 *
 * Differences from plupload: images are scaled down (S_RESIZE) through a canvas, which always
 * drops their metadata, even when the board keeps it (img_strip_metadata off); the size limits
 * are checked after scaling, so a large photo that shrinks under the limit is accepted.
 */
(() => {
	const panel = document.querySelector('[data-attach-panel]');
	const form = panel?.closest('form');
	if (!form || !panel.dataset.attachUrl || typeof FormData !== 'function' || !('content' in document.createElement('template'))) {
		return;
	}

	const $ = (selector, root = panel) => root.querySelector(selector);

	const readJson = (selector, fallback) => {
		try {
			return JSON.parse($(selector)?.textContent || '') ?? fallback;
		} catch {
			return fallback;
		}
	};

	// Language strings arrive HTML-escaped: decode them for text, keep them for phpbb.alert()
	const decoder = document.createElement('textarea');
	const decode = (value) => {
		decoder.innerHTML = String(value ?? '');
		return decoder.value;
	};
	const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
	const toText = (html) => new DOMParser().parseFromString(String(html ?? ''), 'text/html').body.textContent || '';

	const lang = readJson('[data-attach-lang]', {});
	const t = (key) => decode(lang[key] || '');

	const config = {
		url: panel.dataset.attachUrl,
		chunkSize: Number(panel.dataset.attachChunkSize) || 0,
		maxFileSize: Number(panel.dataset.attachMaxFileSize) || 0,
		maxFiles: Number(panel.dataset.attachMaxFiles) || 0,
		prepend: panel.dataset.attachOrder === 'desc',
		addFile: panel.dataset.attachAddFile || '1',
	};

	/**
	 * FILTERS is the body of plupload's mime_types array:
	 * {title: 'Images', extensions: 'gif,png', max_file_size: 0},{...}
	 * Returns extension => that group's size limit (0 = only the board limit).
	 */
	const parseFilters = (source) => {
		const limits = new Map();
		const unslash = (str) => str.replace(/\\(.)/g, '$1');
		const pattern = /extensions:\s*'((?:[^'\\]|\\.)*)'\s*,\s*max_file_size:\s*(\d+)/g;
		for (const [, extensions, max] of source.matchAll(pattern)) {
			unslash(extensions).split(',').forEach((extension) => {
				const key = extension.trim().toLowerCase();
				if (key) {
					limits.set(key, Number(max));
				}
			});
		}
		return limits;
	};

	// S_RESIZE: "resize: {width: 800, height: 600, quality: 85, preserve_headers: false},"
	const parseResize = (source) => {
		const match = /width:\s*(\d+)\s*,\s*height:\s*(\d+)\s*,\s*quality:\s*(\d+)/.exec(source);
		return match ? { width: Number(match[1]), height: Number(match[2]), quality: Number(match[3]) } : null;
	};

	const extensionLimits = parseFilters(panel.dataset.attachFilters || '');
	const resize = parseResize(panel.dataset.attachResize || '');

	const list = $('[data-attach-list]');
	const listContainer = $('[data-attach-list-container]');
	const multi = $('[data-attach-multi]');
	const browse = $('[data-attach-browse]');
	const input = $('[data-attach-input]');
	const dropzone = $('[data-attach-dropzone]');
	const rowTemplate = $('[data-attach-row-tpl]');
	const status = $('[data-attach-status]');
	// The live region sits in #attach-panel, which is [hidden] while another posting tab is
	// open, and a hidden live region is never announced: move it to the form itself.
	if (status) {
		form.append(status);
	}
	const message = form.elements.message instanceof HTMLTextAreaElement ? form.elements.message : null;
	if (!list || !listContainer || !multi || !browse || !input || !rowTemplate) {
		return;
	}

	/**
	 * The attachment list as the server knows it, index = the n of attachment_data[n]. Values are
	 * kept decoded, like the values a browser submits from the hidden fields.
	 */
	let data = [];
	const setData = (raw) => {
		const rows = Array.isArray(raw) ? raw : Object.values(raw || {});
		data = rows.map((entry) => Object.fromEntries(Object.entries(entry).map(([key, value]) => [key, decode(value)])));
	};
	setData(readJson('[data-attach-data]', []));

	const rowFor = (attachId) => list.querySelector(`[data-attach-row][data-attach-id="${CSS.escape(String(attachId))}"]`);
	const indexOf = (attachId) => data.findIndex((entry) => String(entry.attach_id) === String(attachId));

	// Rows still waiting for or in the middle of an upload
	const pending = new Map();

	const formatSize = (bytes) => {
		const units = [t('BYTES_SHORT'), t('KIB'), t('MIB'), t('GIB')];
		let size = Number(bytes) || 0;
		let unit = 0;
		while (size >= 1024 && unit < units.length - 1) {
			size /= 1024;
			unit++;
		}
		return `${unit ? Number(size.toFixed(2)) : size} ${units[unit]}`;
	};

	const announce = (text) => {
		if (status) {
			status.textContent = '';
			// A fresh text node so screen readers repeat an identical message
			requestAnimationFrame(() => {
				status.textContent = text;
			});
		}
	};

	const alertError = (messages) => {
		if (!messages.length) {
			return;
		}
		if (typeof window.phpbb?.alert === 'function') {
			window.phpbb.alert(lang.ERROR || '', messages.join('<br>'));
		} else {
			window.alert(messages.map(toText).join('\n'));
		}
	};

	/**
	 * Renumber [attachment=n] in the message. Call it before setData(), with the old list:
	 * an addition shifts every index from `index` up by one, a removal drops the BBCode of the
	 * removed file and shifts the ones after it down.
	 */
	const updateBbcode = (action, index) => {
		if (!message || !message.value.includes('[attachment=')) {
			return;
		}

		const removal = action === 'removal';
		let text = message.value;
		const run = (i) => {
			text = text.replace(new RegExp(`\\[attachment=${i}\\](.*?)\\[\\/attachment\\]`, 'g'), (match, name) => {
				if (removal && i === index) {
					return '';
				}
				return `[attachment=${i + (removal ? -1 : 1)}]${name}[/attachment]`;
			});
		};

		// Forwards when removing and backwards when adding, so no index is renumbered twice
		if (removal) {
			for (let i = index; i < data.length; i++) {
				run(i);
			}
		} else {
			for (let i = data.length - 1; i >= index; i--) {
				run(i);
			}
		}

		if (text !== message.value) {
			message.value = text;
			message.dispatchEvent(new Event('input', { bubbles: true }));
		}
	};

	// Copy what members typed into the comment fields into the list before it goes out
	const collectComments = () => {
		data.forEach((entry) => {
			const row = rowFor(entry.attach_id);
			const comment = row && $('[data-attach-comment]', row);
			if (comment) {
				entry.attach_comment = comment.value;
			}
		});
	};

	// Point every row's fields at its current index and rewrite its hidden fields
	const sync = () => {
		data.forEach((entry, i) => {
			const row = rowFor(entry.attach_id);
			if (!row) {
				return;
			}

			const comment = $('[data-attach-comment]', row);
			if (comment) {
				comment.name = `comment_list[${i}]`;
				comment.id = `comment_list_${i}`;
				const label = $('[data-attach-comment-label]', row);
				if (label) {
					label.htmlFor = comment.id;
				}
			}

			$('[data-attach-delete]', row)?.setAttribute('name', `delete_file[${i}]`);

			const inline = $('[data-attach-inline]', row);
			if (inline) {
				inline.dataset.attachInline = String(i);
				inline.dataset.attachFilename = entry.real_filename || '';
			}

			const hidden = $('[data-attach-hidden]', row);
			if (hidden) {
				hidden.replaceChildren(...Object.entries(entry).map(([key, value]) => {
					const field = document.createElement('input');
					field.type = 'hidden';
					field.name = `attachment_data[${i}][${key}]`;
					field.value = value ?? '';
					return field;
				}));
			}
		});

		listContainer.hidden = !list.querySelector('[data-attach-row]');
		updateBrowse();
	};

	const limitReached = () => config.maxFiles > 0 && data.length + pending.size >= config.maxFiles;

	// aria-disabled rather than disabled: the button stays in the tab order and says why
	// on activation, instead of silently dropping out of it at the attachment limit
	const updateBrowse = () => {
		browse.setAttribute('aria-disabled', limitReached() ? 'true' : 'false');
	};

	// The fields every request carries: the list, the comments and the form key
	const baseFields = () => {
		collectComments();
		const fields = new FormData();
		data.forEach((entry, i) => {
			Object.entries(entry).forEach(([key, value]) => fields.append(`attachment_data[${i}][${key}]`, value ?? ''));
			fields.append(`comment_list[${i}]`, entry.attach_comment ?? '');
		});
		['creation_time', 'form_token'].forEach((name) => {
			const field = form.elements[name];
			if (field && 'value' in field) {
				fields.append(name, field.value);
			}
		});
		return fields;
	};

	class UploadError extends Error {}

	/** No upload progress (or no answer after sending) for this long aborts the request */
	const STALL_TIMEOUT = 60000;

	/**
	 * POST to the upload URL. Resolves with the parsed answer, rejects with an UploadError whose
	 * message is HTML from the server or the language file, or with an AbortError.
	 */
	const send = (fields, { onProgress, signal } = {}) => new Promise((resolve, reject) => {
		const xhr = new XMLHttpRequest();
		xhr.open('POST', config.url);
		xhr.setRequestHeader('X-PHPBB-USING-PLUPLOAD', '1');
		xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

		// Stall timer (thirteenth audit, P2-4): a request that hangs would hold up every later
		// upload and delete in the queue. It is reset by every progress event and once more when
		// the file has been sent, so a slow upload that keeps moving is never cut off; only 60s
		// without progress, or 60s waiting for the server's answer, aborts it. The file then gets
		// the usual error ("Request timed out." from #phpbb_alert, else HTTP_ERROR).
		let stalled = false;
		let stallTimer = null;
		const resetStallTimer = () => {
			clearTimeout(stallTimer);
			stallTimer = setTimeout(() => {
				stalled = true;
				xhr.abort();
			}, STALL_TIMEOUT);
		};

		xhr.upload.addEventListener('progress', (event) => {
			resetStallTimer();
			if (onProgress && event.lengthComputable) {
				onProgress(event.loaded, event.total);
			}
		});
		xhr.upload.addEventListener('load', resetStallTimer);
		xhr.addEventListener('loadend', () => clearTimeout(stallTimer));

		xhr.addEventListener('load', () => {
			let json = null;
			try {
				json = JSON.parse(xhr.responseText);
			} catch {
				json = null;
			}

			if (json && !Array.isArray(json) && typeof json === 'object') {
				// trigger_error(): most likely a permission problem
				if (typeof json.title !== 'undefined' && typeof json.message !== 'undefined') {
					reject(new UploadError(json.message));
					return;
				}
				if (json.error) {
					reject(new UploadError(json.error.message || lang.GENERIC_ERROR));
					return;
				}
			}

			if (xhr.status < 200 || xhr.status >= 300) {
				reject(new UploadError(lang.HTTP_ERROR));
			} else if (json === null) {
				reject(new UploadError(lang.GENERIC_ERROR));
			} else {
				resolve(json);
			}
		});
		xhr.addEventListener('error', () => reject(new UploadError(lang.HTTP_ERROR)));
		xhr.addEventListener('abort', () => {
			if (stalled) {
				reject(new UploadError(document.getElementById('phpbb_alert')?.dataset.lTimeoutProcessingReq || lang.HTTP_ERROR));
				return;
			}
			reject(new DOMException('Aborted', 'AbortError'));
		});

		if (signal) {
			if (signal.aborted) {
				reject(new DOMException('Aborted', 'AbortError'));
				return;
			}
			signal.addEventListener('abort', () => xhr.abort(), { once: true });
		}

		resetStallTimer();
		xhr.send(fields);
	});

	// One request at a time: each one sends the list the server continues from
	let queue = Promise.resolve();
	let running = 0;
	const enqueue = (task) => {
		running++;
		const run = queue.then(task, task);
		queue = run.catch(() => {});
		queue.then(() => {
			running--;
		});
		return run;
	};

	// Post, Preview and Save draft navigate away: while an upload or a delete is still running that
	// aborts the request, so the message would lose the file (or keep its [attachment] tag for a
	// file that never arrived). The submit waits for the queue and is then sent again with the same
	// button. The rows keep showing their progress meanwhile.
	let held = false;
	form.addEventListener('submit', (event) => {
		if (!running || event.defaultPrevented) {
			return;
		}

		event.preventDefault();
		if (held) {
			return;
		}

		held = true;
		const submitter = event.submitter;
		queue.then(() => {
			held = false;
			// theme.js's submitFormWith: Safari before 16 has no requestSubmit, and a bare submit()
			// drops the pressed button's name, so posting.php would only show the form again
			if (typeof submitFormWith === 'function') {
				submitFormWith(form, submitter);
			} else if (typeof form.requestSubmit === 'function') {
				form.requestSubmit(submitter || undefined);
			} else {
				form.submit();
			}
		});
	});

	// JPEG and PNG larger than img_max_width x img_max_height are scaled down, as plupload does
	const maybeResize = async(file) => {
		if (!resize || !['image/jpeg', 'image/png'].includes(file.type) || typeof createImageBitmap !== 'function') {
			return file;
		}

		let bitmap;
		try {
			bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
		} catch {
			return file;
		}

		const scale = Math.min(resize.width / bitmap.width, resize.height / bitmap.height);
		if (!(scale < 1)) {
			bitmap.close();
			return file;
		}

		const canvas = document.createElement('canvas');
		canvas.width = Math.max(1, Math.round(bitmap.width * scale));
		canvas.height = Math.max(1, Math.round(bitmap.height * scale));
		const context = canvas.getContext('2d');
		context.imageSmoothingQuality = 'high';
		context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();

		const blob = await new Promise((done) => canvas.toBlob(done, file.type, resize.quality / 100));
		return blob && blob.size ? new File([blob], file.name, { type: file.type, lastModified: file.lastModified }) : file;
	};

	const extensionOf = (name) => {
		const dot = name.lastIndexOf('.');
		return dot > 0 ? name.slice(dot + 1).toLowerCase() : '';
	};

	const uniqueName = (name) => {
		const random = (crypto.randomUUID?.() || `${Date.now()}${Math.random()}`).replace(/[^a-z0-9]/gi, '');
		const extension = extensionOf(name);
		return `o_${random}${extension ? `.${extension}` : ''}`;
	};

	const setProgress = (row, fraction) => {
		const percent = Math.max(0, Math.min(100, Math.round(fraction * 100)));
		const bar = $('[data-attach-progress]', row);
		if (bar) {
			bar.setAttribute('aria-valuenow', String(percent));
			$('[data-attach-progress-bar]', bar).style.width = `${percent}%`;
		}
	};

	// The focused button is only marked aria-disabled (styled like disabled, clicks ignored while
	// the row is aria-busy): disabling it would drop keyboard focus to <body> (fifteenth audit P2-4)
	const setBusy = (row, busy) => {
		if (busy) {
			row.setAttribute('aria-busy', 'true');
		} else {
			row.removeAttribute('aria-busy');
		}
		row.querySelectorAll('button').forEach((button) => {
			if (busy && button === document.activeElement) {
				button.setAttribute('aria-disabled', 'true');
			} else {
				button.disabled = busy;
				button.removeAttribute('aria-disabled');
			}
		});
	};

	const insertRow = (file) => {
		const row = rowTemplate.content.firstElementChild.cloneNode(true);
		const name = $('[data-attach-name]', row);
		name.textContent = file.name;
		$('[data-attach-size]', row).textContent = formatSize(file.size);
		$('[data-attach-progress]', row).setAttribute('aria-label', file.name);
		$('[data-attach-comment-label]', row).textContent = `${t('FILE_COMMENT')} ${file.name}`;
		$('[data-attach-delete]', row).setAttribute('aria-label', `${$('[data-attach-delete]', row).textContent.trim()}${t('COLON') || ':'} ${file.name}`);
		const inline = $('[data-attach-inline]', row);
		if (inline) {
			inline.setAttribute('aria-label', `${inline.textContent.trim()}${t('COLON') || ':'} ${file.name}`);
		}

		if (config.prepend) {
			list.prepend(row);
		} else {
			list.append(row);
		}
		listContainer.hidden = false;
		return row;
	};

	// The server took the file: turn the pending row into a normal one
	const markUploaded = (row, entry, downloadUrl) => {
		row.dataset.attachId = String(entry.attach_id);

		const name = $('[data-attach-name]', row);
		if (downloadUrl) {
			const link = document.createElement('a');
			link.href = String(downloadUrl).replace(/&amp;/g, '&');
			link.target = '_blank';
			link.rel = 'noopener';
			link.className = 'text-brand-700 dark:text-brand-300 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 rounded-sm';
			link.textContent = entry.real_filename;
			name.replaceChildren(link);
		} else {
			name.textContent = entry.real_filename;
		}
		$('[data-attach-size]', row).textContent = formatSize(entry.filesize);

		$('[data-attach-progress]', row)?.remove();
		$('[data-attach-comment-wrap]', row).hidden = false;
		$('[data-attach-comment]', row).value = entry.attach_comment || '';
		$('[data-attach-inline]', row)?.classList.remove('hidden');
	};

	const markFailed = (row, html) => {
		$('[data-attach-progress]', row)?.remove();
		const error = $('[data-attach-error]', row);
		error.textContent = toText(html);
		error.hidden = false;
	};

	// Progress of the current batch, for the screen reader announcement
	let batch = { total: 0, done: 0 };

	const upload = async(file, row, controller) => {
		try {
			const blob = await maybeResize(file);

			const extension = extensionOf(file.name);
			const typeLimit = extensionLimits.get(extension) || 0;
			if ((config.maxFileSize && blob.size > config.maxFileSize) || (typeLimit && blob.size > typeLimit)) {
				throw new UploadError(`${lang.TOO_LARGE} ${escapeHtml(file.name)}`);
			}
			if (config.maxFiles > 0 && data.length >= config.maxFiles) {
				throw new UploadError(lang.TOO_MANY);
			}
			$('[data-attach-size]', row).textContent = formatSize(blob.size);

			const target = uniqueName(file.name);
			const chunkSize = config.chunkSize > 0 ? config.chunkSize : Math.max(blob.size, 1);
			const chunks = Math.max(1, Math.ceil(blob.size / chunkSize));
			let answer = null;

			for (let chunk = 0; chunk < chunks; chunk++) {
				const start = chunk * chunkSize;
				const part = chunks > 1 ? blob.slice(start, start + chunkSize) : blob;
				const fields = baseFields();
				fields.append('add_file', config.addFile);
				fields.append('real_filename', file.name);
				fields.append('name', target);
				if (chunks > 1) {
					fields.append('chunk', String(chunk));
					fields.append('chunks', String(chunks));
				}
				fields.append('fileupload', part, chunks > 1 ? 'blob' : file.name);

				// eslint-disable-next-line no-await-in-loop -- slices must arrive in order
				answer = await send(fields, {
					signal: controller.signal,
					onProgress: (loaded) => setProgress(row, (start + loaded) / (blob.size || 1)),
				});
			}

			if (!answer || !Array.isArray(answer.data) || !answer.data.length) {
				throw new UploadError(lang.GENERIC_ERROR);
			}

			updateBbcode('addition', 0);
			setData(answer.data);
			markUploaded(row, data[0], answer.download_url);
			batch.done++;
			announce(t('UPLOADED').replace('%d', batch.done).replace('%d', batch.total));
		} catch (error) {
			if (error?.name === 'AbortError') {
				return;
			}
			const html = error instanceof UploadError ? error.message : lang.GENERIC_ERROR;
			markFailed(row, html);
			announce(`${file.name}${t('COLON')} ${toText(html)}`);
		} finally {
			pending.delete(row);
			if (!pending.size) {
				batch = { total: 0, done: 0 };
			}
			sync();
		}
	};

	// Files dropped on the message box while another tab is open: show the attachments tab
	const revealPanel = () => {
		const hiddenPanel = panel.closest('[hidden]');
		if (hiddenPanel?.id) {
			panel.closest('[data-tabs]')?.dispatchEvent(new CustomEvent('tabs:show', { detail: hiddenPanel.id }));
		}
	};

	const addFiles = (files) => {
		const errors = [];
		if (files.length) {
			revealPanel();
		}

		for (const file of files) {
			if (!extensionLimits.has(extensionOf(file.name))) {
				errors.push(`${lang.INVALID_EXT} ${escapeHtml(file.name)}`);
				continue;
			}
			if (limitReached()) {
				errors.push(lang.TOO_MANY);
				break;
			}

			const row = insertRow(file);
			const controller = new AbortController();
			pending.set(row, controller);
			batch.total++;
			enqueue(() => (controller.signal.aborted ? undefined : upload(file, row, controller)));
		}

		updateBrowse();
		alertError(errors);
	};

	const remove = (row) => {
		// Not on the server (yet): cancel it and drop the row
		if (!row.dataset.attachId) {
			const controller = pending.get(row);
			if (controller) {
				controller.abort();
				pending.delete(row);
				batch.total = Math.max(0, batch.total - 1);
			}
			removeRow(row);
			return;
		}

		const hadFocus = row.contains(document.activeElement);
		// Still ours to move when the request ends: focus is in the row, or was lost with it
		const keepsFocus = () => hadFocus && (row.contains(document.activeElement)
			|| !document.activeElement || document.activeElement === document.body);
		setBusy(row, true);
		enqueue(async() => {
			const index = indexOf(row.dataset.attachId);
			if (index < 0) {
				removeRow(row, keepsFocus());
				return;
			}

			const fields = baseFields();
			fields.append(`delete_file[${index}]`, '1');
			try {
				const answer = await send(fields);
				updateBbcode('removal', index);
				setData(answer);
				removeRow(row, keepsFocus());
			} catch (error) {
				const refocus = keepsFocus();
				setBusy(row, false);
				// Back on Delete before the alert opens, so closing the alert returns here
				if (refocus) {
					$('[data-attach-delete]', row)?.focus();
				}
				alertError([error instanceof UploadError ? error.message : lang.GENERIC_ERROR]);
			}
		});
	};

	// Drop a row and keep keyboard focus nearby. A delete that waited for the server passes
	// whether focus is still in the row or was lost with it (not moved on by the user).
	const removeRow = (row, hadFocus = row.contains(document.activeElement)) => {
		const next = row.nextElementSibling || row.previousElementSibling;
		row.remove();
		sync();
		if (hadFocus) {
			((next && $('[data-attach-delete]', next)) || browse).focus();
		}
	};

	// Switch the panel to the multi-file uploader
	$('[data-attach-basic]')?.remove();
	multi.hidden = false;
	sync();

	browse.addEventListener('click', () => {
		if (limitReached()) {
			// The alert dialog is announced on its own; the live region would say it twice
			alertError([lang.TOO_MANY]);
			return;
		}
		input.click();
	});
	input.addEventListener('change', () => {
		addFiles([...input.files]);
		input.value = '';
	});

	list.addEventListener('click', (event) => {
		const button = event.target.closest('[data-attach-delete]');
		if (button && list.contains(button)) {
			event.preventDefault();
			const row = button.closest('[data-attach-row]');
			// Already deleting: the focused Delete stays enabled (aria-disabled) to keep focus
			if (!row.hasAttribute('aria-busy')) {
				remove(row);
			}
		}
	});

	// Drag and drop onto the drop zone and onto the message box. Text dragged into the message
	// box is left alone: only drags that carry files are taken.
	const carriesFiles = (event) => [...(event.dataTransfer?.types || [])].includes('Files');
	const highlight = (target, on) => {
		if (target === message) {
			// A solid 2px ring (3.7:1); the 40% halo it replaces was about 1.6:1 (3:1 State Rule)
			['ring-2', 'ring-brand-500'].forEach((name) => message.classList.toggle(name, on));
		} else {
			target.toggleAttribute('data-drag-over', on);
		}
	};

	[dropzone, message].filter(Boolean).forEach((target) => {
		const over = (event) => {
			if (!carriesFiles(event)) {
				return;
			}
			event.preventDefault();
			event.dataTransfer.dropEffect = limitReached() ? 'none' : 'copy';
			highlight(target, true);
		};
		target.addEventListener('dragenter', over);
		target.addEventListener('dragover', over);
		target.addEventListener('dragleave', (event) => {
			if (!target.contains(event.relatedTarget)) {
				highlight(target, false);
			}
		});
		target.addEventListener('drop', (event) => {
			if (!carriesFiles(event)) {
				return;
			}
			event.preventDefault();
			highlight(target, false);
			if (limitReached()) {
				alertError([lang.TOO_MANY]);
				return;
			}
			addFiles([...event.dataTransfer.files]);
		});
	});

	// A file dropped just outside the drop zone would make the browser open it and leave the
	// post behind. Anywhere else on the page a file drag shows "no drop" and the drop is ignored.
	const inZone = target => [dropzone, message].some(zone => zone && zone.contains(target));
	document.addEventListener('dragover', (event) => {
		if (carriesFiles(event) && !inZone(event.target)) {
			event.preventDefault();
			event.dataTransfer.dropEffect = 'none';
		}
	});
	document.addEventListener('drop', (event) => {
		if (carriesFiles(event) && !inZone(event.target)) {
			event.preventDefault();
		}
	});
})();
