/**
 * phpBB Neptune theme script: plain JavaScript, no framework or library. It also provides the phpbb
 * helpers core scripts expect, since Neptune loads neither jQuery nor core.js.
 */

/**
 * Select the contents of a [code] block. Core's "Select all" link calls selectCode(), which
 * prosilver defines in forum_fn.js. Defined only if nothing else did.
 *
 * @param {HTMLElement} control The "Select all" control inside .codebox
 */
if (typeof window.selectCode !== 'function') {
	window.selectCode = (control) => {
		const code = control.closest('.codebox')?.querySelector('code');
		const selection = window.getSelection?.();
		if (!code || !selection) {
			return;
		}

		const range = document.createRange();
		range.selectNodeContents(code);
		selection.removeAllRanges();
		selection.addRange(range);
	};
}

/**
 * BBCode output hooks (bbcode.html):
 *
 * - [data-select-code] in a .codebox header selects the block's code. It ships hidden, as it does
 *   nothing without this script.
 * - a[data-quoted-post] in a quote's <cite> jumps within the page when the quoted post is on it,
 *   and otherwise follows the link to the post's page.
 */
document.addEventListener('click', (event) => {
	const select = event.target.closest?.('[data-select-code]');
	if (select) {
		event.preventDefault();
		window.selectCode(select);
		return;
	}

	// Modified clicks (new tab or window) are left to the browser
	const quoted = event.target.closest?.('a[data-quoted-post]');
	if (quoted && !event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && quoted.hash && document.getElementById(quoted.hash.slice(1))) {
		event.preventDefault();
		window.location.hash = quoted.hash;
	}
});

document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('[data-select-code]').forEach((button) => button.removeAttribute('hidden'));
});

/**
 * Check or uncheck every enabled checkbox in a form whose name starts with a prefix, as
 * forum_fn.js's marklist(). Defined only if nothing else did.
 *
 * @param {string} id Id of the element containing the checkboxes (usually the form)
 * @param {string} name Name prefix of the checkboxes to toggle
 * @param {boolean} state true to check, false to uncheck
 */
if (typeof window.marklist !== 'function') {
	window.marklist = (id, name, state) => {
		const parent = document.getElementById(id);
		if (!parent) {
			return;
		}

		parent.querySelectorAll('input[type="checkbox"][name]').forEach(checkbox => {
			if (checkbox.name.startsWith(name) && !checkbox.disabled && checkbox.checked !== state) {
				checkbox.checked = state;
				// Setting .checked fires no event; announce it so counters (data-mark-count) follow
				checkbox.dispatchEvent(new Event('change', { bubbles: true }));
			}
		});
	};
}

/**
 * <button data-marklist="ucp" data-marklist-name="t f" data-marklist-state="1"> checks (1) or
 * unchecks (0) the boxes of form #ucp whose names start with one of the space-separated prefixes;
 * an empty name means every box.
 *
 * There is deliberately no submit-on-change hook: reloading the page as soon as a control is
 * toggled changes context without warning (WCAG 3.2.2). Use a Go button instead.
 */
document.addEventListener('click', (event) => {
	const button = event.target.closest?.('[data-marklist]');
	if (!button) {
		return;
	}

	event.preventDefault();
	const state = button.dataset.marklistState === '1';
	(button.dataset.marklistName || '').split(' ').forEach((name) => {
		window.marklist(button.dataset.marklist, name, state);
	});
});

/** How long an AJAX action may take before it is aborted, as in core.js */
const AJAX_TIMEOUT = 60000;

/**
 * Short spoken announcements through one polite status region. The region is created empty and
 * the text written a moment later, as screen readers often skip a region created with its text.
 *
 * @param {string} text Empty clears the region
 */
function announcerRegion() {
	let region = document.getElementById('c-announcer');
	if (!region) {
		region = document.createElement('div');
		region.id = 'c-announcer';
		region.className = 'sr-only';
		region.setAttribute('role', 'status');
		document.body.append(region);
	}
	return region;
}

function announce(text) {
	const region = announcerRegion();
	clearTimeout(region.announceTimer);
	region.textContent = '';
	region.pendingText = text || '';
	if (text) {
		region.announceTimer = setTimeout(() => {
			region.textContent = text;
			region.pendingText = '';
		}, 150);
	}
}

/**
 * Clear the announcer, but only if it still says (or is about to say) this text, so a newer
 * announcement isn't wiped.
 *
 * @param {string} text
 */
function unannounce(text) {
	const region = document.getElementById('c-announcer');
	if (text && region && (region.textContent === text || region.pendingText === text)) {
		announce('');
	}
}

document.addEventListener('DOMContentLoaded', announcerRegion);

/**
 * Breadcrumb aria-current where header.html doesn't set it: the last crumb is marked when its URL
 * is this page's (ignoring sid, style and the hash).
 */
document.addEventListener('DOMContentLoaded', () => {
	const crumbs = document.querySelectorAll('#nav-breadcrumbs .crumb > a[href]');
	const last = crumbs[crumbs.length - 1];
	if (!last || document.querySelector('#nav-breadcrumbs [aria-current]')) {
		return;
	}
	const key = (href) => {
		const url = new URL(href, document.baseURI);
		['sid', 'style'].forEach(name => url.searchParams.delete(name));
		url.searchParams.sort();
		return url.origin + url.pathname + '?' + url.searchParams;
	};
	if (key(last.href) === key(location.href)) {
		last.setAttribute('aria-current', 'page');
	}
});

/**
 * Focus the first server-rendered error box once on load, so a screen reader reads it (role="alert"
 * present at load isn't reliably announced) and keyboard users start there. Skipped when a field
 * has autofocus, when the box has data-no-focus or isn't rendered, and when the page was opened on
 * a #fragment that exists.
 */
document.addEventListener('DOMContentLoaded', () => {
	const box = document.querySelector('.c-error-box[role="alert"]:not([data-no-focus])');
	let deepLinked = false;
	try {
		deepLinked = location.hash.length > 1 && !!document.getElementById(decodeURIComponent(location.hash.slice(1)));
	} catch {
		// a malformed %-escape in the fragment: no target
	}
	// autofocus is applied after DOMContentLoaded, so a field that has it still reads as "nothing
	// focused" here: test for the attribute, or the box would take the focus away from the field
	if (box && !deepLinked && (box.checkVisibility?.() ?? true) && !document.querySelector('[autofocus]') && (!document.activeElement || document.activeElement === document.body)) {
		box.tabIndex = -1;
		box.focus();
	}
});

/**
 * Keep keyboard focus when a script outside Neptune (core's webpush.js) disables or hides the
 * focused control: focus moves to the first usable fallback and returns once the control is
 * usable again, if the user hasn't moved on.
 *
 * @param {HTMLElement} control
 * @param {HTMLElement[]} fallbacks Tried in order; the first visible, enabled one gets focus
 */
function keepFocus(control, fallbacks) {
	if (!control) {
		return;
	}
	const usable = (element) => element && !element.disabled && !element.hidden
		&& !element.classList.contains('hidden') && element.getClientRects().length > 0;
	let parkedOn = null;
	// True from the moment the control gets focus until focus lands somewhere else. Focus that
	// the browser drops to <body> (a disabled or hidden control, in browsers that blur it before
	// this observer runs) sends no focusin, so the control still counts as focused.
	let hasFocus = document.activeElement === control;
	document.addEventListener('focusin', (event) => {
		hasFocus = event.target === control;
		if (parkedOn && event.target !== parkedOn && event.target !== control) {
			parkedOn = null;
		}
	});

	new MutationObserver(() => {
		if (!usable(control)) {
			const dropped = document.activeElement === document.body || !document.activeElement;
			if (document.activeElement === control || (hasFocus && dropped)) {
				const target = fallbacks.find(usable);
				if (target) {
					if (target.tabIndex < 0 && !target.hasAttribute('tabindex')) {
						target.tabIndex = -1;
						// Only while it holds the parked focus, so it doesn't stay a click target
						target.addEventListener('blur', () => target.removeAttribute('tabindex'), { once: true });
					}
					target.focus({ preventScroll: true });
					parkedOn = target;
				}
			}
		} else if (parkedOn) {
			if (document.activeElement === parkedOn || document.activeElement === document.body) {
				control.focus({ preventScroll: true });
			}
			parkedOn = null;
		}
	}).observe(control, { attributes: true, attributeFilter: ['disabled', 'class', 'hidden'] });
}

/** "Request timed out." in an alert, with the strings footer.html puts on #phpbb_alert */
function showAjaxTimeout() {
	const strings = document.getElementById('phpbb_alert')?.dataset || {};
	window.phpbb?.alert?.(strings.lErr || '', strings.lTimeoutProcessingReq || '');
}

/**
 * Message editor bindings (posting editor, topic review, PM history), calling the editor functions
 * further down:
 *
 * - [data-bbcode="0"]          toolbar button: bbstyle(0)
 * - [data-insert-smiley=":)"]  smiley: insert_text(':)', true)
 * - [data-quote="12"]          quote button: addquote(12, data-quote-author, data-quote-wrote,
 *                              { post_id (if data-quote-post-id), time, user_id })
 */
document.addEventListener('click', (event) => {
	const bbcode = event.target.closest?.('[data-bbcode]');
	if (bbcode && typeof window.bbstyle === 'function') {
		event.preventDefault();
		window.bbstyle(Number(bbcode.dataset.bbcode));
		return;
	}

	const smiley = event.target.closest?.('[data-insert-smiley]');
	if (smiley && typeof window.insert_text === 'function') {
		event.preventDefault();
		window.insert_text(smiley.dataset.insertSmiley, true);
		return;
	}

	const quote = event.target.closest?.('[data-quote]');
	if (quote && typeof window.addquote === 'function') {
		event.preventDefault();
		const attributes = { time: Number(quote.dataset.quoteTime), user_id: Number(quote.dataset.quoteUserId) };
		if (quote.dataset.quotePostId) {
			attributes.post_id = Number(quote.dataset.quotePostId);
		}
		window.addquote(Number(quote.dataset.quote), quote.dataset.quoteAuthor, quote.dataset.quoteWrote, attributes);
	}
});

/**
 * Font size and colour panels (posting_editor.html): [data-bbcode-size="85"] wraps the selection
 * in [size=85]; a swatch [data-bbcode-colour="#hex"] or the custom colour input wraps it in
 * [color=#hex]. The custom picker inserts on "change" (picker closed), not on every "input".
 */
const insertFontTag = (control, open, close) => {
	if (typeof window.bbfontstyle !== 'function') {
		return;
	}
	const parent = control.closest('[data-dropdown]');
	const button = parent?.querySelector('[data-dropdown-button]');
	parent?.querySelector('[data-dropdown-menu]')?.classList.add('hidden');
	button?.setAttribute('aria-expanded', 'false');
	window.bbfontstyle(open, close);
};

const insertFontColour = (control, colour) => {
	if (/^#[0-9a-f]{6}$/i.test(colour)) {
		insertFontTag(control, `[color=${colour.toUpperCase()}]`, '[/color]');
	}
};

document.addEventListener('click', (event) => {
	const size = event.target.closest?.('[data-bbcode-size]');
	if (size && /^\d+$/.test(size.dataset.bbcodeSize)) {
		event.preventDefault();
		insertFontTag(size, `[size=${size.dataset.bbcodeSize}]`, '[/size]');
		return;
	}

	const swatch = event.target.closest?.('[data-bbcode-colour]');
	if (swatch) {
		event.preventDefault();
		insertFontColour(swatch, swatch.dataset.bbcodeColour);
	}
});

document.addEventListener('change', (event) => {
	if (event.target.matches?.('input[data-bbcode-colour-custom]')) {
		insertFontColour(event.target, event.target.value);
	}
});

/**
 * Unread notifications (notification dropdown and UCP list), the counterpart of core.js's
 * phpbb.markNotifications().
 *
 * - <a href="U_MARK_READ" data-real-url="URL">: an unread item. It is marked read in the background
 *   (keepalive) and the link pointed straight at URL. That avoids core's redirect, which puts URL's
 *   "&amp;" into the Location header unescaped.
 * - <a class="mark_read" data-ajax="notification.mark_read">: the dot marks the item read in place.
 *
 * Either way the row loses its unread styling, and the bell's badge and the "(n)" in the page
 * title count down.
 */
const markNotificationRead = (url) => fetch(url, {
	credentials: 'same-origin',
	keepalive: true,
	headers: { 'X-Requested-With': 'XMLHttpRequest' },
}).then(response => response.ok);

const showNotificationRead = (item) => {
	if (!item?.hasAttribute('data-notification-unread')) {
		return;
	}
	item.removeAttribute('data-notification-unread');
	item.classList.remove('bg-sky-50/70', 'dark:bg-sky-950/25');
	item.classList.add('bg-white', 'dark:bg-slate-900');
	item.querySelector('a.mark_read')?.remove();
	// Title and reference step down to the read ink (classes from the template's data-ink-*)
	item.querySelectorAll('[data-ink-read]').forEach((element) => {
		element.classList.remove(...element.dataset.inkUnread.split(' '));
		element.classList.add(...element.dataset.inkRead.split(' '));
		element.removeAttribute('data-ink-read');
		element.removeAttribute('data-ink-unread');
	});

	const badge = document.querySelector('#notification-button [data-notification-count]');
	const count = Math.max(0, (Number(badge?.textContent) || 0) - 1);
	if (badge) {
		if (count) {
			badge.textContent = String(count);
		} else {
			badge.remove();
		}
	}
	document.title = document.title.replace(/^\(\d+\)\s*/, count ? `(${count}) ` : '');
};

const followNotification = (event) => {
	const link = event.target.closest?.('a[data-real-url]');
	if (!link || (event.type === 'auxclick' && event.button !== 1)) {
		return;
	}
	const markUrl = link.href;
	link.href = link.dataset.realUrl;
	link.removeAttribute('data-real-url');
	const marked = markNotificationRead(markUrl).catch(() => {});
	showNotificationRead(link.closest('[data-notification-unread]'));

	// Firefox before 133 has no keepalive and can drop the request when the page goes: there a click
	// that opens the link in this tab waits for the answer, for a second at most
	if (!('keepalive' in Request.prototype) && event.type === 'click' && !event.defaultPrevented
		&& !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
		event.preventDefault();
		Promise.race([marked, new Promise(resolve => setTimeout(resolve, 1000))])
			.then(() => window.location.assign(link.href));
	}
};
document.addEventListener('click', followNotification);
document.addEventListener('auxclick', followNotification);

document.addEventListener('click', (event) => {
	const dot = event.target.closest?.('a.mark_read[data-ajax="notification.mark_read"]');
	if (!dot) {
		return;
	}
	event.preventDefault();
	const item = dot.closest('[data-notification-unread]');
	markNotificationRead(dot.href).then((ok) => {
		if (!ok) {
			window.location.href = dot.href;
			return;
		}
		// Now read, so the item's own link can go straight to its page
		const link = item?.querySelector('a[data-real-url]');
		if (link) {
			link.href = link.dataset.realUrl;
			link.removeAttribute('data-real-url');
		}
		// The dot is about to go; keep keyboard focus in the panel
		if (document.activeElement === dot) {
			(link || document.getElementById('notification-button'))?.focus();
		}
		showNotificationRead(item);
	}).catch(() => {
		window.location.href = dot.href;
	});
});

/**
 * <input data-reset-on-edit="#a, #b">: editing the field clears the fields it names, as
 * core.js does in prosilver. The Gravatar e-mail uses it, so a new address doesn't keep the
 * old picture's width and height.
 */
document.addEventListener('input', (event) => {
	const selector = event.target.dataset?.resetOnEdit;
	if (!selector) {
		return;
	}
	document.querySelectorAll(selector).forEach((field) => {
		field.value = '';
	});
});

/**
 * "Place inline" in the attachments panel: [data-attach-inline="0"][data-attach-filename="a.png"]
 * inserts [attachment=0]a.png[/attachment]. It ships hidden, as it needs this script.
 */
document.addEventListener('click', (event) => {
	const button = event.target.closest?.('[data-attach-inline]');
	// aria-disabled: its row is busy deleting (attachments.js setBusy keeps the focused button enabled)
	if (!button || button.getAttribute('aria-disabled') === 'true' || typeof window.attachInline !== 'function') {
		return;
	}

	event.preventDefault();
	window.attachInline(Number(button.dataset.attachInline), button.dataset.attachFilename || '');
});

document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('[data-attach-inline]').forEach((button) => button.classList.remove('hidden'));
});

/**
 * Submit button that counts the ticked boxes of its form: "Mark read (2)".
 *
 * <button type="submit" data-mark-count="mark" data-label="Mark read"> watches the checkboxes
 * whose name starts with "mark" and is disabled while none is ticked. The markup ships the
 * button enabled, so the form still submits without JavaScript.
 */
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('button[data-mark-count]').forEach(button => {
	const form = button.form;
	if (!form) {
		return;
	}

	const prefix = button.dataset.markCount;
	const label = button.dataset.label || button.textContent.trim();
	const update = () => {
		const count = [...form.querySelectorAll('input[type="checkbox"][name]')]
			.filter(checkbox => checkbox.name.startsWith(prefix) && checkbox.checked).length;
		button.disabled = count === 0;
		button.textContent = count ? `${label} (${count})` : label;
	};

	form.addEventListener('change', update);
	form.addEventListener('reset', () => setTimeout(update, 0));
	update();
}));

/**
 * Submit a form as if `submitter` had been pressed, so its name/value reach core. Safari before 16
 * has no requestSubmit(): there the name/value go in a hidden field and the form is sent through
 * HTMLFormElement.prototype.submit, which fires no submit event.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} submitter The submit button, or null
 */
function submitFormWith(form, submitter) {
	if (typeof form.requestSubmit === 'function') {
		form.requestSubmit(submitter?.form === form ? submitter : undefined);
		return;
	}

	form.querySelector('input[data-submitter-field]')?.remove();
	if (submitter?.name) {
		form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: submitter.name, value: submitter.value }));
		form.lastElementChild.dataset.submitterField = '';
	}
	HTMLFormElement.prototype.submit.call(form);
}

/**
 * Confirm before submitting: a submit button with data-confirm="Are you sure…?" (and optionally
 * data-confirm-title) opens the confirm dialog (#phpbb_confirm in footer.html) instead. Only its
 * confirm button submits, with the pressed button as the submitter. For destructive actions that
 * core runs without a confirm_box() of its own; don't add a second confirm to those that have one.
 * Listening for 'submit' also catches Enter in a field when this button is the form's default.
 */
(() => {
	let dialog = null;

	const getDialog = () => {
		if (!dialog) {
			const template = document.getElementById('phpbb_confirm');
			const node = template?.content.firstElementChild;
			if (!node || typeof node.showModal !== 'function') {
				return null;
			}
			dialog = document.importNode(node, true);
			document.body.append(dialog);

			// A click on the backdrop lands on the dialog element itself
			dialog.addEventListener('click', (event) => {
				if (event.target === dialog) {
					dialog.close('cancel');
				}
			});
		}
		return dialog;
	};

	// On window, so it runs after every form- and document-level submit listener and sees
	// whether one of them cancelled the submit
	window.addEventListener('submit', (event) => {
		const form = event.target;
		const submitter = event.submitter;
		// A submit something else already cancelled (an extension's own validation, say) is
		// not asked about: confirming would otherwise send a form that was meant to stay put
		if (event.defaultPrevented || !submitter?.dataset.confirm) {
			return;
		}
		if (submitter.dataset.confirmed === '1') {
			delete submitter.dataset.confirmed;
			return;
		}

		const box = getDialog();
		if (!box) {
			// No <dialog> support: the browser's own confirm is still better than none
			if (!window.confirm(submitter.dataset.confirm)) {
				event.preventDefault();
			}
			return;
		}

		event.preventDefault();
		const title = box.querySelector('[data-confirm-title]');
		const label = (submitter.textContent || submitter.value || '').trim() || title.dataset.default;
		// The heading names the action ("Delete all") unless the button gives a title of its own
		title.textContent = submitter.dataset.confirmTitle || label;
		box.querySelector('[data-confirm-text]').textContent = submitter.dataset.confirm;
		box.querySelector('[data-confirm-accept]').textContent = label;
		box.returnValue = '';

		box.addEventListener('close', () => {
			submitter.focus({ preventScroll: true });
			if (box.returnValue !== 'confirm') {
				return;
			}
			submitter.dataset.confirmed = '1';
			submitFormWith(form, submitter);
			// requestSubmit fires the submit event, and so this listener, before it returns, which
			// has already read and dropped the flag. Without a submit event (the submit() fallback,
			// a failed validation, a listener that cancelled first) it would survive and let the
			// next press, or the page restored by Back, skip the question.
			delete submitter.dataset.confirmed;
		}, { once: true });
		box.showModal();
	});
})();

/**
 * Enter in a form field. Browsers click the form's *first* submit button, also from checkboxes,
 * radios, ranges and number and date fields, which in many forms is the wrong button. So:
 *  - data-enter-click="selector" on a one-line field clicks that button instead;
 *  - data-enter-none on a one-line field swallows plain Enter;
 *  - a form with a .default-submit-action button (the posting forms) submits on Ctrl/Cmd+Enter
 *    only, and plain Enter is swallowed;
 *  - in other forms with several submit buttons, plain Enter is swallowed in checkbox, radio and
 *    range controls, unless the first button is meant as the default (data-default-submit).
 * Text fields in other forms keep the browser's behaviour; buttons, textareas and file fields
 * are never touched.
 */
document.addEventListener('keydown', (event) => {
	if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229 || event.defaultPrevented) {
		return;
	}

	const field = event.target;
	const isTextarea = field instanceof HTMLTextAreaElement;
	if (!(isTextarea || field instanceof HTMLInputElement) || !field.form) {
		return;
	}

	// data-enter-click: Enter clicks the named button, in any form
	if (!isTextarea && field.dataset.enterClick && !event.ctrlKey && !event.metaKey) {
		event.preventDefault();
		field.form.querySelector(field.dataset.enterClick)?.click();
		return;
	}

	if (!isTextarea && 'enterNone' in field.dataset && !event.ctrlKey && !event.metaKey) {
		event.preventDefault();
		return;
	}

	const submit = field.form.querySelector('.default-submit-action');
	if (submit && (event.ctrlKey || event.metaKey)) {
		event.preventDefault();
		submit.click();
		return;
	}

	if (isTextarea || ['submit', 'button', 'reset', 'image', 'file'].includes(field.type)) {
		return;
	}

	if (submit) {
		event.preventDefault();
		return;
	}

	if (['checkbox', 'radio', 'range'].includes(field.type)) {
		const buttons = [...field.form.querySelectorAll('input[type="submit"], input[type="image"], button[type="submit"], button:not([type])')];
		if (buttons.length > 1 && !buttons[0].closest('[data-default-submit]')) {
			event.preventDefault();
		}
	}
});

/**
 * data-keep-focus: a mouse press on its buttons doesn't take focus from the field. The quick-reply
 * buttons only show while the form has focus, and Safari doesn't focus a button on press, so the
 * row collapsed before the click landed. Keyboard focus is untouched.
 */
document.addEventListener('mousedown', (event) => {
	if (event.target.closest?.('[data-keep-focus]')) {
		event.preventDefault();
	}
});

/**
 * reCAPTCHA v2 (invisible) and v3, a port of core.js's phpbb.recaptcha. The first submit runs the
 * check; once Google answers, the form is submitted again with the same button. v2 calls
 * window.phpbbRecaptchaOnLoad when loaded and phpbbRecaptchaOnSubmit with the result; v3 asks for
 * a token on submit.
 */
(() => {
	const marker = document.querySelector('.g-recaptcha');
	const form = marker?.closest('form');
	if (!form) {
		return;
	}

	const v3 = form.querySelector('[data-recaptcha-v3]');
	let ready = false;
	let button = null;
	let bound = false;

	const submitForm = () => {
		ready = true;
		submitFormWith(form, button);
	};

	const load = () => {
		if (bound) {
			return;
		}
		bound = true;

		form.addEventListener('click', (event) => {
			const clicked = event.target.closest('[type="submit"]');
			if (clicked && clicked.form === form) {
				button = clicked;
			}
		});

		form.addEventListener('submit', (event) => {
			// Google's script missing or blocked: let the form go, core answers with its
			// normal captcha error instead of a button that does nothing
			if (ready || !window.grecaptcha) {
				return;
			}
			event.preventDefault();
			button = event.submitter || button;

			if (v3) {
				// A failed or stalled check must not strand the form either: on an error, or
				// after 10s without a token, submit without one and let core say so
				let done = false;
				const finish = (token) => {
					if (done) {
						return;
					}
					done = true;
					clearTimeout(timer);
					const tokenField = form.querySelector('input[name="recaptcha_token"]');
					if (tokenField && token) {
						tokenField.value = token;
					}
					// Next task: a submit requested while the first submit event is still being
					// dispatched (a promise that settles at once) is ignored by the browser
					setTimeout(submitForm);
				};
				const timer = setTimeout(finish, 10000);

				try {
					window.grecaptcha.ready(() => {
						window.grecaptcha.execute(v3.dataset.recaptchaV3, { action: v3.value }).then(finish, () => finish());
					});
				} catch (error) {
					console.error(error);
					finish();
				}
			} else {
				// v2 invisible: Google calls phpbbRecaptchaOnSubmit, possibly after a challenge,
				// so there is no timeout here; only a throwing script falls through
				try {
					window.grecaptcha.execute();
				} catch (error) {
					console.error(error);
					setTimeout(submitForm);
				}
			}
		});
	};

	window.phpbbRecaptchaOnLoad = load;
	window.phpbbRecaptchaOnSubmit = submitForm;

	if (v3) {
		load();
	}
})();

/**
 * Code editing in the message textarea, as core.js's phpbb.applyCodeEditor(): inside
 * [code]…[/code], Tab inserts a tab and Enter keeps the indentation of the line above. Shift+Tab
 * always moves focus, so the textarea is never a keyboard trap, and modified Enter is left alone
 * so Ctrl/Cmd+Enter still submits. Inserts go through execCommand to stay on the undo stack.
 */
(() => {
	const textarea = document.querySelector('textarea[data-editor]');
	if (!textarea) {
		return;
	}

	const startTags = ['[code]', '[code='];
	const endTag = '[/code]';

	// Is the caret after an opening [code] that has not been closed yet?
	const inCode = () => {
		const start = textarea.selectionStart;
		const value = textarea.value.toLowerCase();
		const lastStart = Math.max(...startTags.map((tag) => (start >= tag.length ? value.lastIndexOf(tag, start - tag.length) : -1)));
		if (lastStart === -1) {
			return false;
		}
		const lastEnd = start > 0 ? value.lastIndexOf(endTag, start - 1) : -1;
		return lastEnd < lastStart;
	};

	// Leading whitespace of the line before the caret, ignoring an opening tag on that line
	const indentBefore = () => {
		const start = textarea.selectionStart;
		let line = textarea.value.slice(textarea.value.lastIndexOf('\n', start - 1) + 1, start);
		const lower = line.toLowerCase();
		const tagAt = Math.max(...startTags.map((tag) => lower.lastIndexOf(tag)));
		if (tagAt >= 0) {
			line = line.slice(line.indexOf(']', tagAt) + 1);
		}
		return /^[ \t]*/.exec(line)[0];
	};

	const insert = (text) => {
		let done = false;
		try {
			done = document.execCommand('insertText', false, text);
		} catch {
			done = false;
		}
		if (!done) {
			textarea.setRangeText(text, textarea.selectionStart, textarea.selectionEnd, 'end');
			textarea.dispatchEvent(new Event('input', { bubbles: true }));
		}
	};

	textarea.addEventListener('keydown', (event) => {
		if (event.isComposing || event.keyCode === 229 || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
			return;
		}

		if (event.key === 'Tab' && !event.shiftKey && inCode()) {
			event.preventDefault();
			insert('\t');
		} else if (event.key === 'Enter' && !event.shiftKey && inCode()) {
			const indent = indentBefore();
			if (indent) {
				event.preventDefault();
				insert(`\n${indent}`);
			}
		}
	});
})();

/**
 * "Find a member" in a dialog (PM recipients): a[data-member-search] loads the search into the
 * iframe of #member-search-dialog. The search page writes the chosen names into this page's field
 * and fires 'phpbb:member-search-done' on this window. Without JavaScript or with a modifier key
 * the link opens as usual; without <dialog> (Firefox before 98) it opens in a popup window.
 */

/**
 * Open a link's page in a popup window, sized and named as prosilver's popup() does.
 *
 * @param {HTMLAnchorElement} link
 * @param {Event} event Click event; its default is cancelled when the popup opened
 * @param {number} width
 * @param {number} height
 * @param {string} name Window name, so a second click reuses the window
 */
const openPopupWindow = (link, event, width, height, name) => {
	const popup = window.open(link.href, name, `height=${height},resizable=yes,scrollbars=yes,width=${width}`);
	if (popup) {
		event.preventDefault();
		popup.focus();
	}
};

document.addEventListener('click', (event) => {
	const link = event.target.closest?.('a[data-member-search]');
	const dialog = document.getElementById('member-search-dialog');
	if (!link || !dialog || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
		return;
	}

	if (typeof dialog.showModal !== 'function') {
		openPopupWindow(link, event, 760, 570, '_usersearch');
		return;
	}

	event.preventDefault();
	dialog.querySelector('iframe').src = link.href;
	dialog.returnFocusTo = link;
	dialog.showModal();
});

document.addEventListener('DOMContentLoaded', () => {
	const dialog = document.getElementById('member-search-dialog');
	if (!dialog) {
		return;
	}

	// A click on the backdrop lands on the dialog element itself
	dialog.addEventListener('click', (event) => {
		if (event.target === dialog) {
			dialog.close();
		}
	});

	dialog.addEventListener('close', () => {
		dialog.querySelector('iframe').src = 'about:blank';
		dialog.returnFocusTo?.focus();
		dialog.returnFocusTo = null;
	});

	window.addEventListener('phpbb:member-search-done', (event) => {
		const { form, field } = event.detail || {};
		const target = document.forms[form]?.elements[field];
		dialog.returnFocusTo = target || dialog.returnFocusTo;
		dialog.close();
	});
});

/**
 * A page in a dialog instead of a popup window (posting » More smilies).
 *
 * a[data-frame-dialog="smilies-dialog"] loads its href into the iframe of the dialog it names,
 * which keeps its page between openings. Without JavaScript or with a modifier key the link opens
 * in a new tab; without <dialog> it opens in a popup window. The framed page closes the dialog by
 * firing 'phpbb:frame-dialog-close' on this window (Escape inside an iframe never reaches it);
 * [data-dialog-close] buttons close it too.
 *
 * data-modeless opens it without a backdrop, so the page stays usable and the smilies can be seen
 * landing in the textarea. data-draggable lets its [data-drag-handle] move it with a fine pointer
 * from 768px up.
 */
document.addEventListener('click', (event) => {
	const link = event.target.closest?.('a[data-frame-dialog]');
	if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
		return;
	}

	const dialog = document.getElementById(link.dataset.frameDialog);
	const frame = dialog?.querySelector('iframe');
	if (!frame) {
		return;
	}

	if (typeof dialog.showModal !== 'function') {
		openPopupWindow(link, event, 750, 350, '_phpbbsmilies');
		return;
	}

	event.preventDefault();
	if (frame.dataset.src !== link.href) {
		frame.dataset.src = link.href;
		frame.src = link.href;
	}
	dialog.returnFocusTo = link;
	if (dialog.open) {
		dialog.querySelector('[data-dialog-close]')?.focus();
	} else if (dialog.hasAttribute('data-modeless')) {
		dialog.show();
	} else {
		dialog.showModal();
	}
});

document.addEventListener('DOMContentLoaded', () => {
	const dialogs = document.querySelectorAll('dialog[data-frame-dialog-host]');
	if (!dialogs.length) {
		return;
	}

	const canDrag = window.matchMedia('(pointer: fine) and (min-width: 768px)');
	// querySelector(':popover-open') throws where the pseudo-class is unknown (before Chrome 114,
	// Firefox 125, Safari 17). Those engines have no popovers, so "none open" is the right answer.
	const popoverSelector = CSS.supports('selector(:popover-open)');

	dialogs.forEach((dialog) => {
		dialog.addEventListener('click', (event) => {
			// A click on the backdrop lands on the dialog element itself (modal only)
			if ((event.target === dialog && !dialog.hasAttribute('data-modeless')) || event.target.closest('[data-dialog-close]')) {
				dialog.close();
			}
		});

		// A modeless dialog gets no cancel event from Escape, and none at all once focus has moved
		// to the page behind it (it is not trapped), so a document listener covers that case. It
		// leaves an Escape that is closing something else alone: an open popover or disclosure.
		if (dialog.hasAttribute('data-modeless')) {
			document.addEventListener('keydown', (event) => {
				if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing || !dialog.open) {
					return;
				}
				if (!dialog.contains(event.target) && ((popoverSelector && document.querySelector(':popover-open')) || event.target.closest?.('[aria-expanded="true"], [role="listbox"], [role="menu"]'))) {
					return;
				}
				event.preventDefault();
				dialog.close();
			});
		}

		dialog.addEventListener('close', () => {
			dialog.returnFocusTo?.focus();
			dialog.returnFocusTo = null;
		});

		const handle = dialog.hasAttribute('data-draggable') && dialog.querySelector('[data-drag-handle]');
		if (!handle) {
			return;
		}

		const frame = dialog.querySelector('iframe');
		const setCursor = () => {
			handle.style.cursor = canDrag.matches ? 'move' : '';
		};
		setCursor();
		canDrag.addEventListener('change', () => {
			setCursor();
			// Back to the stylesheet's placement when the drag no longer applies (window narrowed)
			if (!canDrag.matches) {
				['left', 'top', 'right', 'bottom', 'margin'].forEach((prop) => dialog.style.removeProperty(prop));
			}
		});

		let drag = null;

		handle.addEventListener('pointerdown', (event) => {
			if (!canDrag.matches || event.button !== 0 || event.target.closest('button, a, input, select, textarea')) {
				return;
			}
			const rect = dialog.getBoundingClientRect();
			drag = { id: event.pointerId, dx: event.clientX - rect.left, dy: event.clientY - rect.top };
			// Pin the current spot in px; from here on left/top alone place the dialog
			Object.assign(dialog.style, { left: `${rect.left}px`, top: `${rect.top}px`, right: 'auto', bottom: 'auto', margin: '0' });
			handle.setPointerCapture(event.pointerId);
			// The iframe would swallow pointer events whenever the pointer outruns the handle
			if (frame) {
				frame.style.pointerEvents = 'none';
			}
			document.documentElement.style.userSelect = 'none';
			event.preventDefault();
		});

		handle.addEventListener('pointermove', (event) => {
			if (!drag || event.pointerId !== drag.id) {
				return;
			}
			// Keep at least the handle on screen
			const maxLeft = window.innerWidth - dialog.offsetWidth;
			const maxTop = window.innerHeight - handle.offsetHeight;
			const left = Math.min(Math.max(event.clientX - drag.dx, 0), Math.max(maxLeft, 0));
			const top = Math.min(Math.max(event.clientY - drag.dy, 0), Math.max(maxTop, 0));
			dialog.style.left = `${left}px`;
			dialog.style.top = `${top}px`;
		});

		const endDrag = (event) => {
			if (!drag || event.pointerId !== drag.id) {
				return;
			}
			drag = null;
			if (frame) {
				frame.style.pointerEvents = '';
			}
			document.documentElement.style.userSelect = '';
		};
		handle.addEventListener('pointerup', endDrag);
		handle.addEventListener('pointercancel', endDrag);
		handle.addEventListener('lostpointercapture', endDrag);
	});

	window.addEventListener('phpbb:frame-dialog-close', () => {
		dialogs.forEach((dialog) => dialog.open && dialog.close());
	});
});

/**
 * Native colour picker beside a hex field (Manage groups » group colour), in place of core.js's
 * web-safe palette. input[type="color"][data-colour-for] follows the text field it names, which
 * holds the hex without "#" and may be empty; while it is, the picker carries data-empty.
 */
document.addEventListener('DOMContentLoaded', () => {
	const isHex = (value) => /^[0-9a-f]{6}$/i.test(value);

	document.querySelectorAll('input[type="color"][data-colour-for]').forEach((picker) => {
		const field = document.getElementById(picker.dataset.colourFor);
		if (!field) {
			return;
		}
		// Ships hidden: without this script it would set nothing
		picker.classList.remove('hidden');

		const fromField = () => {
			const value = field.value.trim();
			picker.toggleAttribute('data-empty', !isHex(value));
			if (isHex(value)) {
				picker.value = `#${value.toLowerCase()}`;
			}
		};
		fromField();
		field.addEventListener('input', fromField);

		picker.addEventListener('input', () => {
			field.value = picker.value.slice(1).toUpperCase();
			picker.removeAttribute('data-empty');
		});
	});
});

/**
 * Minimal phpbb global: core scripts (webpush.js in particular) expect phpbb.alert(),
 * closeDarkenWrapper(), loadingIndicator() and alertTime, which prosilver gets from core.js.
 * Each is defined only if it doesn't exist yet, so loading core.js as well keeps working.
 */
(() => {
	window.phpbb = window.phpbb || {};

	if (typeof phpbb.alertTime !== 'number') {
		phpbb.alertTime = 100;
	}

	/**
	 * Fade an element out and remove it from the DOM.
	 *
	 * @param {HTMLElement} element Element to fade out
	 * @param {number} duration Fade duration in milliseconds
	 */
	function fadeOutAndRemove(element, duration) {
		if (!element || !element.parentNode) {
			return;
		}

		element.style.transition = 'opacity ' + duration + 'ms ease-in-out';
		element.style.opacity = '0';
		setTimeout(() => element.remove(), duration);
	}

	if (typeof phpbb.alert !== 'function') {
		const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
		// Exponential ease-out: settles without the overshoot of a spring
		const easeOutExpo = 'cubic-bezier(.16, 1, .3, 1)';
		let activeAlert = null;
		let alertTimer = null;

		/**
		 * Animation length: phpbb.alertTime, but never so short that the motion can't be
		 * seen, and none at all when the visitor asked for reduced motion.
		 *
		 * @param {number} minimum Shortest duration in milliseconds
		 * @returns {number} Duration in milliseconds
		 */
		const motion = minimum => (reducedMotion.matches ? 0 : Math.max(phpbb.alertTime, minimum));

		/**
		 * Display a modal alert box, like core.js's phpbb.alert(). One at a time; a new one
		 * replaces the current one. Closes on the close button, a backdrop click, Enter or Escape.
		 *
		 * @param {string} title Title of the alert (HTML)
		 * @param {string} message Message of the alert (HTML)
		 * @returns {HTMLElement|null} Alert element; clicking it closes the alert
		 */
		phpbb.alert = (title, message) => {
			const template = document.getElementById('phpbb_alert');
			const node = template?.content.firstElementChild;
			// When replacing an alert, hand focus back to what had it before the first one
			const returnFocus = activeAlert ? activeAlert.returnFocus : document.activeElement;

			clearTimeout(alertTimer);
			if (activeAlert) {
				activeAlert.dispose();
			}

			if (!node || typeof node.showModal !== 'function') {
				// A page without the footer template, or no <dialog> support: fall back to the
				// browser's alert. Parsed in an inert <template>, so nothing in the HTML loads or runs.
				const plain = document.createElement('template');
				plain.innerHTML = title + '\n\n' + message;
				window.alert(plain.content.textContent);
				return null;
			}

			const overlay = document.importNode(node, true);
			const box = overlay.querySelector('.alert_box');
			overlay.returnFocus = returnFocus;

			overlay.querySelector('.alert_title').innerHTML = title;
			overlay.querySelector('.alert_text').innerHTML = message;

			const loadingIndicator = document.getElementById('loading_indicator');
			unannounce(loadingIndicator?.loadingText);
			fadeOutAndRemove(loadingIndicator, phpbb.alertTime);
			document.body.append(overlay);
			overlay.showModal();
			activeAlert = overlay;

			// The backdrop is a pseudo-element; older engines can't animate it, which is harmless
			const animateBackdrop = (keyframes, options) => {
				try {
					return overlay.animate(keyframes, { ...options, pseudoElement: '::backdrop' });
				} catch {
					return null;
				}
			};

			// In: the backdrop fades, the box rises and settles, the icon follows it in
			animateBackdrop([{ opacity: 0 }, { opacity: 1 }], { duration: motion(200), easing: 'ease-out' });
			overlay.animate([{ opacity: 0 }, { opacity: 1 }], { duration: motion(200), easing: 'ease-out' });
			if (!reducedMotion.matches) {
				box.animate([
					{ opacity: 0, transform: 'translateY(12px) scale(.94)' },
					{ opacity: 1, transform: 'none' },
				], { duration: motion(340), easing: easeOutExpo });
				overlay.querySelector('.alert_icon').animate([
					{ opacity: 0, transform: 'scale(.4)' },
					{ opacity: 1, transform: 'none' },
				], { duration: 360, delay: 120, easing: easeOutExpo, fill: 'backwards' });
			}

			// Removes the dialog for good and gives focus back. Called at the end of the
			// out-animation, or straight away when the browser closed the dialog itself.
			const finish = (restoreFocus) => {
				if (overlay.open) {
					overlay.close();
				}
				overlay.remove();
				if (restoreFocus && returnFocus && returnFocus.isConnected) {
					returnFocus.focus({ preventScroll: true });
				}
			};

			function closeAlert() {
				if (overlay.dataset.closing) {
					return;
				}
				overlay.dataset.closing = 'true';
				clearTimeout(alertTimer);

				if (activeAlert === overlay) {
					activeAlert = null;
				}
				// Only take focus back if it is still in the alert (a closing countdown must not
				// pull focus away from wherever the visitor has gone since)
				const restoreFocus = overlay.contains(document.activeElement);

				// Out: the box settles back a little while everything fades. The dialog stays
				// modal until the fade is over, then closes.
				if (!reducedMotion.matches) {
					box.animate([{ transform: 'none' }, { transform: 'scale(.97)' }], { duration: motion(160), easing: 'ease-in', fill: 'forwards' });
				}
				animateBackdrop([{ opacity: 1 }, { opacity: 0 }], { duration: motion(180), easing: 'ease-in', fill: 'forwards' });
				overlay.animate([{ opacity: 1 }, { opacity: 0 }], { duration: motion(180), easing: 'ease-in', fill: 'forwards' })
					.finished.then(() => finish(restoreFocus), () => finish(restoreFocus));
			}

			// Escape fires "cancel": run the animated close instead of the instant one. A browser
			// may still close the dialog anyway (Chrome does on a repeated Escape), so "close"
			// tidies up whatever is left.
			overlay.addEventListener('cancel', (event) => {
				event.preventDefault();
				closeAlert();
			});
			overlay.addEventListener('close', () => {
				if (!overlay.dataset.closing) {
					overlay.dataset.closing = 'true';
					clearTimeout(alertTimer);
					if (activeAlert === overlay) {
						activeAlert = null;
					}
					finish(true);
				}
			});

			// Enter closes too, as in prosilver, unless it is activating a link or the button
			overlay.addEventListener('keydown', (event) => {
				if (event.key === 'Enter' && !document.activeElement.matches('a, button')) {
					event.preventDefault();
					closeAlert();
				}
			});

			// Clicks inside the box keep it open, as in prosilver. The dialog has no padding, so
			// a click on the dialog element itself is a click on the backdrop.
			overlay.addEventListener('click', (event) => {
				if (event.target === overlay) {
					closeAlert();
				}
			});
			overlay.querySelector('.alert_close').addEventListener('click', closeAlert);

			// Instant removal without animation or focus return, for when a new alert replaces this one
			overlay.dispose = () => {
				overlay.dataset.closing = 'true';
				if (overlay.open) {
					overlay.close();
				}
				overlay.remove();
				activeAlert = null;
			};
			box.focus({ preventScroll: true });

			return overlay;
		};

		/**
		 * Close the current alert after a delay, like core.js's phpbb.closeDarkenWrapper(), with a
		 * countdown bar. The limit can be stopped (WCAG 2.2.1): hovering the box pauses it, and any
		 * interaction with the alert keeps it open until closed.
		 *
		 * @param {number} delay Delay in milliseconds
		 */
		phpbb.closeDarkenWrapper = (delay) => {
			const overlay = activeAlert;

			clearTimeout(alertTimer);
			if (!overlay) {
				return;
			}

			const box = overlay.querySelector('.alert_box');
			const countdown = overlay.querySelector('.alert_countdown');
			let bar = null;

			const stopClock = () => {
				clearTimeout(alertTimer);
				bar?.cancel();
				bar = null;
				if (countdown) {
					countdown.hidden = true;
				}
			};

			const startClock = () => {
				stopClock();
				if (countdown && !reducedMotion.matches) {
					countdown.hidden = false;
					bar = countdown.animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }], { duration: delay, easing: 'linear', fill: 'forwards' });
				}
				alertTimer = setTimeout(() => overlay.click(), delay);
			};

			if (box) {
				// Hover: wait while the pointer is on the box, then give the full delay again. (A touch tap
				// fires pointerenter too, but pointerdown below follows at once and cancels for good.)
				box.addEventListener('pointerenter', stopClock);
				box.addEventListener('pointerleave', startClock);

				// Engagement: the reader is using the alert, so it stays until they close it
				const keepOpen = () => {
					stopClock();
					box.removeEventListener('pointerenter', stopClock);
					box.removeEventListener('pointerleave', startClock);
					box.removeEventListener('pointerdown', keepOpen);
					box.removeEventListener('keydown', keepOpen);
					box.removeEventListener('focusin', keepOpen);
				};
				box.addEventListener('pointerdown', keepOpen);
				box.addEventListener('keydown', keepOpen);
				box.addEventListener('focusin', keepOpen);
			}

			startClock();
		};
	}

	if (typeof phpbb.loadingIndicator !== 'function') {
		/**
		 * Show the loading indicator.
		 *
		 * @returns {{fadeOut: function(number): void}} Handle offering a jQuery compatible fadeOut()
		 */
		phpbb.loadingIndicator = () => {
			let indicator = document.getElementById('loading_indicator');

			if (!indicator) {
				// "Loading..." is spoken through the persistent announcer (announce()); the spinner
				// only turns when motion is allowed (with reduced motion it stays a still ring)
				indicator = document.createElement('div');
				indicator.id = 'loading_indicator';
				indicator.className = 'fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/30';
				indicator.innerHTML = '<span class="h-8 w-8 rounded-full border-2 border-white/40 border-t-white motion-safe:animate-spin" aria-hidden="true"></span>';
				document.body.append(indicator);
				indicator.loadingText = document.getElementById('phpbb_alert')?.dataset.lLoading || '';
				announce(indicator.loadingText);
			}

			// Safety net for callers that never fade the indicator out (a hanging request, or an
			// extension's own call): after the AJAX timeout plus a margin, remove the scrim and say
			// the request timed out, as core.js does
			clearTimeout(indicator.timeoutTimer);
			indicator.timeoutTimer = setTimeout(() => {
				// phpbb.alert() can remove the scrim directly (without fadeOut); then there is nothing
				// left to time out
				if (!indicator.isConnected || indicator.style.opacity === '0') {
					return;
				}
				unannounce(indicator.loadingText);
				fadeOutAndRemove(indicator, phpbb.alertTime);
				showAjaxTimeout();
			}, AJAX_TIMEOUT + 5000);

			return {
				fadeOut: (duration) => {
					clearTimeout(indicator.timeoutTimer);
					// Clear "Loading…" from the status region, or it stays there to be found later
					unannounce(indicator.loadingText);
					fadeOutAndRemove(indicator, duration || phpbb.alertTime);
				},
			};
		};
	}
})();

/**
 * fetch() for Neptune's AJAX actions, aborted after AJAX_TIMEOUT: a hanging request never rejects,
 * so the loading scrim would stay up. Not AbortSignal.timeout(), which Safari has only from 16.0.
 *
 * @param {string} url
 * @param {RequestInit} options
 * @param {{requireOk?: boolean}} settings requireOk rejects a non-2xx answer instead of parsing it
 * @returns {Promise<any>} The parsed JSON answer
 */
const ajaxJson = (url, options = {}, { requireOk = true } = {}) => {
	const controller = new AbortController();
	const timer = setTimeout(() => controller.abort(), AJAX_TIMEOUT);

	return fetch(url, { ...options, signal: controller.signal })
		.then(response => (requireOk && !response.ok) ? Promise.reject(response) : response.json())
		.finally(() => clearTimeout(timer));
};

/** True for the AbortError ajaxJson() rejects with when it times out */
const isAjaxTimeout = error => error instanceof DOMException && error.name === 'AbortError';

/**
 * Remove the scrim and say the request timed out.
 *
 * @param {{fadeOut: function(number): void}} indicator Handle from phpbb.loadingIndicator()
 */
const ajaxTimedOut = (indicator) => {
	indicator.fadeOut(phpbb.alertTime);
	showAjaxTimeout();
};

/** Respect the reader's motion setting in the page scripts below */
const reducedMotionPref = window.matchMedia('(prefers-reduced-motion: reduce)');

/**
 * Open dropdowns, one entry ({ button, menu, parent, close? }) per trigger. The generic controller
 * and the phone menu register here, so opening one closes the others.
 */
const dropdowns = [];

/** From lg up the toolbar rows sit at the end edge, so panels keep their template placement */
const dropdownWide = window.matchMedia('(min-width: 1024px)');

/** Smallest gap, in px, a clamped panel keeps to either side of the viewport */
const dropdownGutter = 8;

/**
 * Keep an open panel marked data-dropdown-clamp inside the viewport horizontally. Below lg the
 * toolbars start-align their buttons, so a panel pinned to its button's end edge can run off a
 * phone screen. The shift is an inline transform, so the panel stays attached to its button.
 * getBoundingClientRect is physical, so the arithmetic covers RTL too.
 *
 * @param {HTMLElement} menu Dropdown panel
 */
function clampDropdown(menu) {
	// Unmarked panels (notifications, user menu, the phone menu) are never touched
	if (!('dropdownClamp' in menu.dataset)) {
		return;
	}

	menu.style.transform = '';

	if (menu.classList.contains('hidden') || dropdownWide.matches) {
		return;
	}

	const rect = menu.getBoundingClientRect();
	const viewport = document.documentElement.clientWidth;
	let shift = 0;

	// Start with the left edge: if the panel is somehow wider than the viewport, its
	// left edge (and in LTR its first words) stay on screen
	if (rect.left < dropdownGutter) {
		shift = dropdownGutter - rect.left;
	} else if (rect.right > viewport - dropdownGutter) {
		shift = viewport - dropdownGutter - rect.right;
	}

	if (shift) {
		menu.style.transform = `translateX(${Math.round(shift)}px)`;
	}
}

function closeDropdown(entry, refocus = false) {
	// An entry with its own close (the phone menu, which also swaps its button icon)
	if (entry.close) {
		entry.close(refocus);
		return;
	}
	entry.button.setAttribute('aria-expanded', 'false');
	entry.menu.classList.add('hidden');
	clampDropdown(entry.menu);

	if (refocus) {
		entry.button.focus();
	}
}

document.addEventListener('DOMContentLoaded', () => {

	// Colour scheme switch, cycling light -> dark -> auto. Auto removes the stored choice, so the
	// early detection in base.html.twig and the listener below follow the system setting.
	const themeStorageKey = 'neptune-theme';
	const themeSwitch = document.getElementById('theme-switch');
	const systemDark = window.matchMedia('(prefers-color-scheme: dark)');
	let currentScheme = 'auto';

	function getStoredScheme() {
		try {
			const stored = localStorage.getItem(themeStorageKey);
			return stored === 'light' || stored === 'dark' ? stored : 'auto';
		} catch {
			return 'auto';
		}
	}

	function applyScheme(scheme) {
		currentScheme = scheme;
		const isDark = scheme === 'dark' || (scheme === 'auto' && systemDark.matches);
		document.documentElement.classList.toggle('dark', isDark);

		if (themeSwitch) {
			// Show the icon and label of the active scheme only
			themeSwitch.querySelectorAll('[data-theme-icon], [data-theme-label]').forEach(element => {
				const value = element.dataset.themeIcon || element.dataset.themeLabel;
				element.classList.toggle('hidden', value !== scheme);
			});
		}
	}

	function setScheme(scheme) {
		try {
			if (scheme === 'auto') {
				localStorage.removeItem(themeStorageKey);
			} else {
				localStorage.setItem(themeStorageKey, scheme);
			}
		} catch {
			// Storage unavailable: the choice only lasts for this page view
		}
		applyScheme(scheme);
	}

	applyScheme(getStoredScheme());

	// Follow system changes while on auto, and choices made in other tabs
	systemDark.addEventListener('change', () => applyScheme(currentScheme));
	window.addEventListener('storage', (event) => {
		if (event.key === themeStorageKey || event.key === null) {
			applyScheme(getStoredScheme());
		}
	});

	if (themeSwitch) {
		const schemeCycle = ['light', 'dark', 'auto'];

		themeSwitch.addEventListener('click', () => {
			const next = schemeCycle[(schemeCycle.indexOf(currentScheme) + 1) % schemeCycle.length];
			setScheme(next);
		});
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Dropdowns: toggling, click-outside dismissal, Escape, closing when focus leaves the panel,
	// and only one open at a time. These are disclosures, not ARIA menus: aria-expanded and
	// aria-controls on the trigger, and no role="menu", which would promise arrow-key navigation.
	function bindDropdown(button, menu, parent) {
		const entry = { button, menu, parent };
		dropdowns.push(entry);

		button.addEventListener('click', (e) => {
			e.preventDefault();
			e.stopPropagation();

			const willOpen = menu.classList.contains('hidden');

			// Only one dropdown open at a time
			dropdowns.forEach(other => {
				if (other !== entry) {
					closeDropdown(other);
				}
			});

			button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
			menu.classList.toggle('hidden', !willOpen);
			clampDropdown(menu);
		});

		parent.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
				// Handled: a dialog the panel is in or beside stays open
				e.preventDefault();
				closeDropdown(entry, true);
			}
		});

		// Tabbing out of an open panel closes it. Only when focus lands somewhere else on the
		// page: relatedTarget is null for a click on the panel's own padding, which must not
		// close it (clicks outside are handled by the document listener below).
		parent.addEventListener('focusout', (e) => {
			if (e.relatedTarget && !parent.contains(e.relatedTarget)) {
				closeDropdown(entry);
			}
		});
	}

	function registerDropdown(buttonId, menuId, parentId) {
		const button = document.getElementById(buttonId);
		const menu = document.getElementById(menuId);
		const parent = document.getElementById(parentId);

		if (button && menu && parent) {
			bindDropdown(button, menu, parent);
		}
	}

	registerDropdown('quick-links-button', 'quick-links-menu', 'quick-links-parent');
	registerDropdown('user-menu-button', 'user-menu', 'user-menu-parent');
	registerDropdown('notification-button', 'notification-menu', 'notification-dropdown-parent');

	// Declarative dropdowns: a [data-dropdown] wrapper with [data-dropdown-button] and
	// [data-dropdown-menu]. data-dropdown-clamp on the panel keeps it on screen below lg.
	document.querySelectorAll('[data-dropdown]').forEach((parent) => {
		const button = parent.querySelector('[data-dropdown-button]');
		const menu = parent.querySelector('[data-dropdown-menu]');

		if (button && menu) {
			bindDropdown(button, menu, parent);
		}
	});

	// Single document listener dismisses whichever dropdown the click fell outside of
	document.addEventListener('click', (event) => {
		dropdowns.forEach(entry => {
			if (!(entry.contains ? entry.contains(event.target) : entry.parent.contains(event.target))) {
				closeDropdown(entry);
			}
		});
	});

	// A rotation or a window resized across lg moves the button, so measure again.
	// clampDropdown ignores closed and unmarked panels and clears the shift from lg up.
	let clampFrame = 0;
	window.addEventListener('resize', () => {
		cancelAnimationFrame(clampFrame);
		clampFrame = requestAnimationFrame(() => {
			dropdowns.forEach(entry => entry.menu && clampDropdown(entry.menu));
		});
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Sort menu trigger: with a "Display topics from previous" filter set, add the period to the
	// button's name, e.g. "Sort options, 7 days" (core's sort-days field is "st").
	document.querySelectorAll('[data-sort-days-active]').forEach((trigger) => {
		const period = document.getElementById(trigger.getAttribute('aria-controls'))
			?.querySelector('select[name="st"]')?.selectedOptions[0]?.textContent.trim();
		if (period) {
			// Core's COMMA_SEPARATOR (display_options.html), so the join is localised
			const separator = trigger.dataset.sortDaysActive || ', ';
			trigger.setAttribute('aria-label', `${trigger.getAttribute('aria-label')}${separator}${period}`);
		}
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Current sort column of a sortable table. Core flips sd only on the current column's link,
	// so the template can't tell which column is current. The sort is read from the
	// server-rendered sk/sd selects first (a search POSTs its sort, so the URL has none), then the
	// URL, then the table's data-sort-default="key dir". An unknown sk marks nothing.
	document.querySelectorAll('table[data-sort-default]').forEach((table) => {
		const [defaultKey, defaultDir] = table.dataset.sortDefault.split(' ');
		const params = new URLSearchParams(window.location.search);
		// The member list's table sits in its own form (mark boxes), so fall through to the search form
		const sortForms = [table.closest('form'), document.getElementById('search_memberlist')];
		const selected = (name) => sortForms
			.map((form) => form?.querySelector(`select[name="${name}"] option[selected]`)?.value)
			.find(Boolean);
		const key = selected('sk') || params.get('sk') || defaultKey;
		const dir = (selected('sd') || params.get('sd') || defaultDir) === 'd' ? 'descending' : 'ascending';

		table.querySelectorAll('thead a[href]').forEach((link) => {
			if (new URL(link.href, window.location.href).searchParams.get('sk') === key) {
				link.dataset.sortCurrent = dir;
				// The chevron is a span, not ::after: a link with c-hit uses ::after for its touch area
				const chevron = document.createElement('span');
				chevron.className = 'c-sort-chevron';
				chevron.setAttribute('aria-hidden', 'true');
				link.append(chevron);
				// aria-sort names the whole column, so only the column's own (last) link sets it; a
				// secondary link in the same cell (the member list's Rank) gets aria-current
				const th = link.closest('th');
				const links = th ? th.querySelectorAll('a[href]') : [];
				if (th && links[links.length - 1] === link) {
					th.setAttribute('aria-sort', dir);
				} else {
					link.setAttribute('aria-current', 'true');
				}
			}
		});
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Phone menu
	const mobileMenuBtn = document.getElementById('mobile-menu-button');
	const mobileMenu = document.getElementById('mobile-menu');
	const hamburgerIcon = document.getElementById('hamburger-icon');
	const closeIcon = document.getElementById('close-icon');

	if (mobileMenuBtn && mobileMenu) {
		const setMobileMenu = (open, refocus = false) => {
			mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			mobileMenu.classList.toggle('hidden', !open);
			hamburgerIcon?.classList.toggle('hidden', open);
			closeIcon?.classList.toggle('hidden', !open);
			if (refocus) {
				mobileMenuBtn.focus();
			}
		};

		// Part of the dropdown set: one panel open at a time, and a click outside or Tab leaving
		// closes it. Button and panel aren't in one wrapper, so the entry says what counts as inside.
		const mobileEntry = {
			button: mobileMenuBtn,
			menu: mobileMenu,
			parent: mobileMenu,
			contains: target => mobileMenu.contains(target) || mobileMenuBtn.contains(target),
			close: refocus => setMobileMenu(false, refocus),
		};
		dropdowns.push(mobileEntry);

		mobileMenuBtn.addEventListener('click', () => {
			const willOpen = mobileMenuBtn.getAttribute('aria-expanded') !== 'true';
			if (willOpen) {
				dropdowns.forEach(other => other !== mobileEntry && closeDropdown(other));
			}
			setMobileMenu(willOpen);
		});

		const closeOnFocusLeave = (e) => {
			if (e.relatedTarget && !mobileEntry.contains(e.relatedTarget)) {
				setMobileMenu(false);
			}
		};
		mobileMenu.addEventListener('focusout', closeOnFocusLeave);
		mobileMenuBtn.addEventListener('focusout', closeOnFocusLeave);

		// A disclosure like the dropdowns: Escape closes it and returns focus to the button
		mobileMenu.addEventListener('keydown', (e) => {
			if (e.key === 'Escape') {
				setMobileMenu(false, true);
			}
		});
		mobileMenuBtn.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && mobileMenuBtn.getAttribute('aria-expanded') === 'true') {
				setMobileMenu(false);
			}
		});
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Web push bar in the notifications dropdown: it only offers subscribing, so it hides once
	// webpush.js hides the subscribe button. Unsubscribing is in the UCP.
	const webpushBar = document.querySelector('.webpush-subscribe');
	const barSubscribeButton = document.getElementById('subscribe_webpush_dropdown');

	if (webpushBar && barSubscribeButton) {
		const bell = document.querySelector('[aria-controls="notification-menu"]');
		let pressed = false;
		barSubscribeButton.addEventListener('click', () => {
			pressed = true;
		});

		const syncWebpushBar = () => {
			const subscribed = barSubscribeButton.classList.contains('hidden');
			const active = document.activeElement;
			const hadFocus = webpushBar.contains(active) || (pressed && (!active || active === document.body || active === bell));
			webpushBar.classList.toggle('hidden', subscribed);
			// Subscribing hides the bar under the keyboard user's focus: put focus back on the bell
			// and say it worked (the unsubscribe switch's name is core's "Subscribed").
			if (subscribed && hadFocus) {
				bell?.focus();
				announce(document.getElementById('unsubscribe_webpush_dropdown')?.getAttribute('aria-label') || '');
			}
			if (subscribed) {
				pressed = false;
			}
		};

		new MutationObserver(syncWebpushBar).observe(barSubscribeButton, {
			attributes: true,
			attributeFilter: ['class'],
		});
		// webpush.js disables the switch while it subscribes. After the observer above, which needs
		// to see where the focus was.
		keepFocus(barSubscribeButton, [bell]);

		syncWebpushBar();
	}

	// UCP notification settings: webpush.js swaps `hidden` between the Subscribe and Unsubscribe
	// buttons once the request finishes, which hides the button the keyboard user just pressed,
	// and focus falls to <body>. Move focus to the button now shown and announce the new state.
	const ucpWebpush = document.querySelector('.c-webpush');
	const subscribeButton = document.getElementById('subscribe_webpush');
	const unsubscribeButton = document.getElementById('unsubscribe_webpush');

	if (ucpWebpush && subscribeButton && unsubscribeButton) {
		let pressed = null;
		[subscribeButton, unsubscribeButton].forEach((button) => {
			button.addEventListener('click', () => {
				pressed = button;
			});
		});

		const repairFocus = () => {
			if (!pressed || !pressed.classList.contains('hidden')) {
				return;
			}
			const active = document.activeElement;
			if (active === pressed || active === ucpWebpush || active === document.body || !active) {
				const shown = pressed === subscribeButton ? unsubscribeButton : subscribeButton;
				shown.focus();
				// After subscribing, announce the "Subscribed" chip. After unsubscribing, focus on
				// "Subscribe" already says it, and core has no "unsubscribed" string.
				if (shown === unsubscribeButton) {
					announce(ucpWebpush.querySelector('.c-webpush-on')?.textContent.trim() || '');
				}
			}
			pressed = null;
		};

		// The "Subscribed" chip, for engines without :has() (see main.css)
		const syncSubscribedChip = () => {
			ucpWebpush.classList.toggle('is-subscribed', !unsubscribeButton.classList.contains('hidden'));
		};
		syncSubscribedChip();

		[subscribeButton, unsubscribeButton].forEach((button) => {
			new MutationObserver(() => {
				syncSubscribedChip();
				repairFocus();
			}).observe(button, {
				attributes: true,
				attributeFilter: ['class'],
			});
		});

		// The Subscribe button is disabled while it works, the test button while it sends and during
		// its cooldown, and the "Subscribe again" button hides itself once that worked (webpush.js).
		// Park focus on the next useful control, or the fieldset, until the button is back.
		const testButton = document.getElementById('test_webpush');
		keepFocus(subscribeButton, [ucpWebpush]);
		keepFocus(testButton, [ucpWebpush]);
		keepFocus(document.getElementById('resubscribe_webpush'), [testButton, ucpWebpush]);
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Site hero band: the bar repeats the board identity only once the band has scrolled out of
	// view. One class on <body> drives it, so the animation stays in CSS.
	const siteHero = document.getElementById('site-hero');
	const barBrand = document.querySelector('.c-bar-brand-reveal');

	if (siteHero && barBrand) {
		const showBarBrand = show => {
			document.body.classList.toggle('hero-out', show);

			// Both links point at the board index, so keep the hidden copy out of the
			// tab order and the accessibility tree; otherwise the name is announced twice.
			barBrand.inert = !show;
			barBrand.setAttribute('aria-hidden', String(!show));
		};

		showBarBrand(false);

		new IntersectionObserver(entries => {
			// Several changes can arrive in one batch (a fast scroll past the band): the newest decides
			showBarBrand(!entries[entries.length - 1].isIntersecting);
		}, { threshold: 0 }).observe(siteHero);
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Mark forums read without leaving the page (ajax.js's mark_forums_read in prosilver).
	// Without JavaScript the link works as a plain link.
	const forumReadClasses = ['bg-slate-100', 'dark:bg-slate-800', 'text-slate-400', 'dark:text-slate-500'];
	const forumUnreadClasses = ['bg-sky-100', 'dark:bg-sky-950/40', 'text-sky-600', 'dark:text-sky-400', 'font-bold'];

	document.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-ajax="mark_forums_read"]');

		if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		event.preventDefault();

		// A request is already running (its scrim is up): a second Enter on the focused link must not repeat it
		if (document.getElementById('loading_indicator')) {
			return;
		}

		const indicator = phpbb.loadingIndicator();

		ajaxJson(link.href, {
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
		})
			.then((res) => {
				indicator.fadeOut(phpbb.alertTime);

				// Forum rows: swap the unread icon styling for the read one and drop the dot.
				// The label (title and the sr-only [data-folder-label] text) changes only where it
				// said "Unread posts": core's FORUM_FOLDER_IMG_ALT is "Forum locked" for a locked
				// forum whatever its read state, and that must survive.
				document.querySelectorAll('.row-item-link.unread').forEach((icon) => {
					icon.classList.remove('unread', ...forumUnreadClasses);
					icon.classList.add('read', ...forumReadClasses);
					icon.querySelectorAll('[data-unread-dot]').forEach(dot => dot.remove());

					if (res.NO_UNREAD_POSTS && res.UNREAD_POSTS) {
						if (icon.title === res.UNREAD_POSTS) {
							icon.title = res.NO_UNREAD_POSTS;
						}
						const label = icon.querySelector('[data-folder-label]');
						if (label && label.textContent.trim() === res.UNREAD_POSTS) {
							label.textContent = res.NO_UNREAD_POSTS;
						}
					}
				});

				// Subforum links
				document.querySelectorAll('a.subforum.unread').forEach((subforum) => {
					subforum.classList.remove('unread', 'font-black');
					subforum.classList.add('read');

					if (res.NO_UNREAD_POSTS && res.UNREAD_POSTS && subforum.title === res.UNREAD_POSTS) {
						subforum.title = res.NO_UNREAD_POSTS;
					}
				});

				// The link carries a one-time mark_time; point every copy at the fresh one
				if (res.U_MARK_FORUMS) {
					const href = res.U_MARK_FORUMS.replace(/&amp;/g, '&');
					document.querySelectorAll('a[data-ajax="mark_forums_read"]').forEach(a => a.setAttribute('href', href));
				}

				if (res.MESSAGE_TITLE || res.MESSAGE_TEXT) {
					phpbb.alert(res.MESSAGE_TITLE || '', res.MESSAGE_TEXT || '');
					phpbb.closeDarkenWrapper(3000);
				}
			})
			.catch((error) => {
				if (isAjaxTimeout(error)) {
					ajaxTimedOut(indicator);
					return;
				}
				// Anything else unexpected: fall back to the plain, non-JS behaviour
				window.location.href = link.href;
			});
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Mark topics read without leaving the page (viewforum). The topic rows carry their read
	// state in data-read-class, data-read-title and data-read-href (viewforum_body.html).
	document.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-ajax="mark_topics_read"]');

		if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		event.preventDefault();

		// A request is already running (its scrim is up): a second Enter on the focused link must not repeat it
		if (document.getElementById('loading_indicator')) {
			return;
		}

		const indicator = phpbb.loadingIndicator();

		ajaxJson(link.href, {
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
		})
			.then((res) => {
				indicator.fadeOut(phpbb.alertTime);

				// Status tiles: unread colour -> read colour, drop the dot, update the status text
				document.querySelectorAll('[data-topic-unread]').forEach((tile) => {
					tile.classList.remove(...tile.dataset.unreadClass.split(/\s+/).filter(Boolean));
					tile.classList.add(...tile.dataset.readClass.split(/\s+/).filter(Boolean));
					tile.querySelectorAll('[data-unread-dot]').forEach(dot => dot.remove());

					const readTitle = tile.dataset.readTitle || res.NO_UNREAD_POSTS;
					if (readTitle) {
						tile.title = readTitle;
						const srText = tile.querySelector('.sr-only');
						if (srText) {
							srText.textContent = readTitle;
						}
					}
					tile.removeAttribute('data-topic-unread');
				});

				// Titles pointed at the first unread post; point them at the topic again
				document.querySelectorAll('a[data-read-href]').forEach((title) => {
					title.setAttribute('href', title.dataset.readHref);
					title.removeAttribute('data-read-href');
				});

				// The link carries a one-time mark_time; point every copy at the fresh one
				if (res.U_MARK_TOPICS) {
					const href = res.U_MARK_TOPICS.replace(/&amp;/g, '&');
					document.querySelectorAll('a[data-ajax="mark_topics_read"]').forEach(a => a.setAttribute('href', href));
				}

				if (res.MESSAGE_TITLE || res.MESSAGE_TEXT) {
					phpbb.alert(res.MESSAGE_TITLE || '', res.MESSAGE_TEXT || '');
					phpbb.closeDarkenWrapper(3000);
				}
			})
			.catch((error) => {
				if (isAjaxTimeout(error)) {
					ajaxTimedOut(indicator);
					return;
				}
				// Anything else unexpected: fall back to the plain, non-JS behaviour
				window.location.href = link.href;
			});
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Poll voting without leaving the page (viewtopic). The markup carries its state in data
	// attributes (data-results, data-voted, data-most), so only those, the widths and the numbers
	// change here. On any unexpected response the form is submitted normally.
	document.addEventListener('submit', (event) => {
		const form = event.target.closest('form[data-ajax="vote_poll"]');

		if (!form || event.defaultPrevented) {
			return;
		}

		if (document.getElementById('loading_indicator')) {
			// A request is already running (its scrim is up): a second Enter or Space on the focused
			// control must not send it again. The scrim blocks the pointer, not the keyboard.
			event.preventDefault();
			return;
		}

		event.preventDefault();
		const submitter = event.submitter;
		const data = new FormData(form);

		// The server only counts the vote when the submit button's name is part of the request
		if (submitter && submitter.name) {
			data.append(submitter.name, submitter.value);
		}

		const indicator = phpbb.loadingIndicator();
		const fallback = () => {
			indicator.fadeOut(phpbb.alertTime);
			// A plain submit loses the button name, so add it as a hidden field first
			if (submitter && submitter.name && !form.querySelector('input[type="hidden"][name="' + submitter.name + '"]')) {
				const field = document.createElement('input');
				field.type = 'hidden';
				field.name = submitter.name;
				field.value = submitter.value;
				form.append(field);
			}
			HTMLFormElement.prototype.submit.call(form);
		};

		ajaxJson(form.action, {
			method: 'POST',
			body: data,
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
		}, { requireOk: false })
			.then((res) => {
				indicator.fadeOut(phpbb.alertTime);

				// Errors (no option chosen, too many options, poll ended) come back as a message
				if (typeof res.success === 'undefined') {
					if (res.MESSAGE_TITLE || res.MESSAGE_TEXT) {
						phpbb.alert(res.MESSAGE_TITLE || '', res.MESSAGE_TEXT || '');
					} else {
						fallback();
					}
					return;
				}

				const rows = form.querySelectorAll('[data-poll-option-id]');
				const counts = res.vote_counts || {};
				const userVotes = res.user_votes || {};
				const total = Number(res.total_votes) || 0;
				const mostVotes = Math.max(0, ...Array.from(rows, row => Number(counts[row.dataset.pollOptionId]) || 0));

				// Bars grow from zero when the results were not visible before the vote
				if (form.dataset.results !== 'true' && !reducedMotionPref.matches) {
					rows.forEach(row => {
						row.querySelector('.poll-fill').style.width = '0%';
					});
				}
				form.dataset.results = 'true';
				void form.offsetWidth;

				rows.forEach((row) => {
					const id = row.dataset.pollOptionId;
					const count = Number(counts[id]) || 0;
					const voted = Object.prototype.hasOwnProperty.call(userVotes, id);
					const percent = total ? Math.round((count / total) * 100) : 0;

					row.dataset.voted = String(voted);
					row.dataset.most = String(mostVotes > 0 && count === mostVotes);
					row.title = voted ? (row.dataset.altText || '').trim() : '';

					row.querySelector('.poll-fill').style.width = percent + '%';
					row.querySelector('.poll_option_percent').textContent = percent ? percent + '%' : (res.NO_VOTES || '0%');
					row.querySelector('.poll_option_result').textContent = String(count);

					if (!res.can_vote) {
						row.querySelector('.poll-voted-icon')?.classList.toggle('hidden', !voted);
					}
				});

				const totalCount = form.querySelector('.poll_total_vote_cnt');
				if (totalCount) {
					totalCount.textContent = String(total);
				}
				// Removing the control that has focus (the vote button, an option, "View results")
				// would drop focus to <body>; the poll question takes it instead
				const active = document.activeElement;

				form.querySelector('.poll_view_results')?.remove();

				// The vote can't be changed: drop the inputs and the submit button
				if (!res.can_vote) {
					form.querySelectorAll('.poll_option_select, .poll_vote, .poll_max_votes').forEach(element => element.remove());
				}

				if (active && form.contains(active) === false && !active.isConnected) {
					const question = form.querySelector('h2');
					if (question) {
						question.tabIndex = -1;
						question.focus({ preventScroll: true });
					}
				}

				// The status line is a live region that is always there; writing the text in is
				// what gets it announced. It is cleared again after five seconds.
				const confirmation = form.querySelector('.vote-submitted');
				if (confirmation) {
					clearTimeout(confirmation.clearTimer);
					confirmation.textContent = confirmation.dataset.message || '';
					confirmation.clearTimer = setTimeout(() => {
						confirmation.textContent = '';
					}, 5000);
				}
			})
			.catch(error => (isAjaxTimeout(error) ? ajaxTimedOut(indicator) : fallback()));
	});
});

/**
 * data-ajax links that core answers in JSON, the counterpart of core.js's phpbb.ajaxify() for the
 * callbacks Neptune's templates use (mark_forums_read, mark_topics_read, vote_poll and
 * notification.mark_read have handlers of their own above):
 *
 * - data-ajax="true": the request and core's message only (bump, quickmod actions). With
 *   data-refresh="true" the page follows core's REFRESH_DATA once the message closes.
 * - data-ajax="toggle_link": watch / unwatch. Swaps href with data-toggle-url and the label with
 *   data-toggle-text.
 * - data-ajax="alt_text": bookmark. Swaps the label with data-alt-text.
 * - data-ajax="zebra": add or remove a friend or foe; the links give way to core's message.
 * - data-ajax="notification.mark_all_read": every listed notification shows as read.
 *
 * toggle_link and alt_text change every element matching data-update-all (else the link alone),
 * and toggle the classes in data-toggle-class on it and in data-toggle-icon-class on its icon.
 *
 * When core asks for confirmation (confirm_box()), it sends its form (confirm_body.html without
 * the page around it), which opens in a dialog and is posted from there. Without JavaScript, or
 * on an answer that isn't JSON, the link works as a plain link.
 */
document.addEventListener('DOMContentLoaded', () => {
	const headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
	const splitClasses = value => (value || '').split(/\s+/).filter(Boolean);

	const updateAll = (link) => {
		const elements = link.dataset.updateAll ? [...document.querySelectorAll(link.dataset.updateAll)] : [];
		return elements.includes(link) ? elements : [...elements, link];
	};

	// The label is the link's title, its icon's title and its sr-only text (Icon() in the template)
	const relabel = (element, text) => {
		element.title = text;
		element.querySelectorAll('[title]').forEach((child) => {
			child.title = text;
		});
		element.querySelectorAll('.sr-only').forEach((child) => {
			child.textContent = text;
		});
	};

	const toggleClasses = (element) => {
		splitClasses(element.dataset.toggleClass).forEach(name => element.classList.toggle(name));
		const icon = element.querySelector('.o-icon');
		splitClasses(element.dataset.toggleIconClass).forEach(name => icon?.classList.toggle(name));
	};

	const callbacks = {
		true: () => {},

		toggle_link: (link) => {
			updateAll(link).forEach((element) => {
				const text = element.dataset.toggleText;
				const url = element.dataset.toggleUrl;
				element.dataset.toggleText = element.title;
				element.dataset.toggleUrl = element.getAttribute('href');
				element.setAttribute('href', url);
				relabel(element, text);
				toggleClasses(element);
			});
		},

		alt_text: (link) => {
			updateAll(link).forEach((element) => {
				const text = element.dataset.altText;
				element.dataset.altText = element.title;
				relabel(element, text);
				toggleClasses(element);
			});
		},

		zebra: (link, res) => {
			if (!res.success) {
				return;
			}
			const links = [...document.querySelectorAll('a[data-ajax="zebra"]')];
			const message = document.createElement('p');
			message.className = 'self-center text-sm text-slate-600 dark:text-slate-300';
			message.tabIndex = -1;
			message.innerHTML = res.MESSAGE_TEXT || '';
			links[0]?.replaceWith(message);
			links.slice(1).forEach(element => element.remove());
			// The link that had the focus is gone; the alert hands it back to the message
			message.focus({ preventScroll: true });
		},

		'notification.mark_all_read': (link, res) => {
			if (!res.success) {
				return;
			}
			document.querySelectorAll('[data-notification-unread]').forEach(showNotificationRead);
			// The badge counts more than the panel lists, so it goes rather than counting down
			document.querySelector('#notification-button [data-notification-count]')?.remove();
			document.title = document.title.replace(/^\(\d+\)\s*/, '');
		},
	};

	const showResult = (link, res) => {
		// A warning means the action failed, so the page stays as it is
		if (!res.S_USER_WARNING) {
			callbacks[link.dataset.ajax](link, res);
		}

		const refreshUrl = link.dataset.refresh === 'true' && res.REFRESH_DATA?.url
			? String(res.REFRESH_DATA.url).replace(/&amp;/g, '&')
			: '';
		const delay = (Number(res.REFRESH_DATA?.time) || 3) * 1000;
		const alert = (res.MESSAGE_TITLE || res.MESSAGE_TEXT) ? phpbb.alert(res.MESSAGE_TITLE || '', res.MESSAGE_TEXT || '') : null;

		if (alert) {
			// An error stays until it is closed
			if (!res.S_USER_WARNING) {
				phpbb.closeDarkenWrapper(delay);
			}
			if (refreshUrl) {
				alert.addEventListener('close', () => window.location.assign(refreshUrl), { once: true });
			}
		} else if (refreshUrl) {
			window.location.assign(refreshUrl);
		}
	};

	// A JSON error from core (an exception: { message }) in an alert; anything else falls back to
	// the plain link
	const showError = (link, error, indicator) => {
		if (isAjaxTimeout(error)) {
			ajaxTimedOut(indicator);
			return;
		}
		const fallback = () => window.location.assign(link.href);
		if (!(error instanceof Response)) {
			fallback();
			return;
		}
		error.json().then((res) => {
			if (typeof res?.message !== 'string' || !res.message) {
				return Promise.reject(res);
			}
			indicator.fadeOut(phpbb.alertTime);
			phpbb.alert(document.getElementById('phpbb_alert')?.dataset.lErr || '', res.message);
		}).catch(fallback);
	};

	const send = (link, url, options = {}) => {
		const indicator = phpbb.loadingIndicator();
		ajaxJson(url, { credentials: 'same-origin', headers, ...options })
			.then((res) => {
				indicator.fadeOut(phpbb.alertTime);
				if (res.S_CONFIRM_ACTION) {
					askConfirm(link, res);
				} else {
					showResult(link, res);
				}
			})
			.catch(error => showError(link, error, indicator));
	};

	// confirm_box()'s form in a dialog. "No" just closes it; core needs no answer for that.
	const askConfirm = (link, res) => {
		const dialog = document.createElement('dialog');
		dialog.innerHTML = res.MESSAGE_BODY || '';
		const form = dialog.querySelector('form');
		if (!form || typeof dialog.showModal !== 'function') {
			window.location.assign(link.href);
			return;
		}

		dialog.className = 'c-confirm-dialog';
		dialog.setAttribute('role', 'alertdialog');
		dialog.setAttribute('aria-modal', 'true');
		['labelledby', 'describedby'].forEach((relation, index) => {
			const target = dialog.querySelector(index ? '#confirm_text' : '#confirm_title');
			if (target) {
				dialog.setAttribute('aria-' + relation, target.id);
			}
		});

		const returnFocus = document.activeElement;
		dialog.addEventListener('close', () => {
			dialog.remove();
			if (returnFocus?.isConnected) {
				returnFocus.focus({ preventScroll: true });
			}
		});
		// A click on the backdrop lands on the dialog element itself
		dialog.addEventListener('click', (event) => {
			if (event.target === dialog) {
				dialog.close();
			}
		});

		// Safari before 15.4 has no event.submitter: remember the button that was clicked
		let pressed = null;
		form.addEventListener('click', (event) => {
			pressed = event.target.closest('button[type="submit"], input[type="submit"]') || pressed;
		});
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			// Enter in a field submits through the form's first button, the hidden copy of Yes
			const submitter = event.submitter || pressed || form.querySelector('[name="confirm"]');
			if (submitter?.name !== 'confirm') {
				dialog.close();
				return;
			}
			const data = new FormData(form);
			data.append(submitter.name, submitter.value);
			dialog.close();
			send(link, res.S_CONFIRM_ACTION, { method: 'POST', body: data });
		});

		document.body.append(dialog);
		dialog.showModal();
		// A destructive question starts on "No", not on an option core puts before the buttons
		// (Delete topic's "Delete permanently")
		dialog.querySelector('button[name="cancel"]')?.focus();
	};

	document.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-ajax]');

		if (!link || !Object.prototype.hasOwnProperty.call(callbacks, link.dataset.ajax) || event.defaultPrevented || event.button !== 0
			|| event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		event.preventDefault();

		// A request is already running (its scrim is up): a second Enter on the focused link must not repeat it
		if (document.getElementById('loading_indicator')) {
			return;
		}

		// A link in a dropdown: the panel closes once a dialog takes the focus, so the focus goes
		// back to its button instead of the hidden link
		const owner = dropdowns.find(entry => entry.menu?.contains(link));
		if (owner) {
			closeDropdown(owner, true);
		}

		send(link, link.href);
	});
});

/**
 * Live member search, the counterpart of core.js's phpbb.search for memberlist_search.html. The
 * username field (data-ajax="member_search", data-url = U_LIVE_SEARCH) is an ARIA combobox: from
 * data-min-length characters on, a pause in typing asks memberlist.php?mode=livesearch for up
 * to 10 names, listed in the listbox named by data-results. Arrow keys move through the list,
 * Enter or a click puts the name in the field (without submitting), Escape closes the list.
 * Answers are cached per keyword, and a keyword that only adds letters to one without results
 * isn't sent. Without JavaScript the field is a plain text field.
 */
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('input[data-ajax="member_search"][data-url][data-results]').forEach((input) => {
		const list = document.querySelector(input.dataset.results);
		const template = input.parentElement.querySelector('template[data-result-template]');
		if (!list || !template) {
			return;
		}

		const minLength = Number(input.dataset.minLength) || 3;
		const cache = new Map();
		let timer = null;
		let lastRequest = 0;

		const options = () => [...list.children];
		const active = () => list.querySelector('[aria-selected="true"]');

		const close = () => {
			list.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		};

		const highlight = (option) => {
			options().forEach(element => element.setAttribute('aria-selected', String(element === option)));
			if (option) {
				input.setAttribute('aria-activedescendant', option.id);
				option.scrollIntoView({ block: 'nearest' });
			} else {
				input.removeAttribute('aria-activedescendant');
			}
		};

		const choose = (option) => {
			// A search still waiting for the typing pause would open the list again
			clearTimeout(timer);
			lastRequest++;
			input.value = option.dataset.value;
			close();
			input.dispatchEvent(new Event('change', { bubbles: true }));
		};

		const show = (results) => {
			list.replaceChildren(...results.map((result, index) => {
				const option = template.content.firstElementChild.cloneNode(true);
				option.id = list.id + '-' + index;
				option.dataset.value = result.result;
				// get_username_string('no_profile'): the escaped name in a coloured span
				option.innerHTML = result.display;
				return option;
			}));
			if (results.length && document.activeElement === input) {
				list.hidden = false;
				input.setAttribute('aria-expanded', 'true');
			} else {
				close();
			}
		};

		const search = (keyword) => {
			if (cache.has(keyword)) {
				show(cache.get(keyword));
				return;
			}
			// Letters added to a keyword that found nobody can't find anybody either
			const emptyPrefix = [...cache.keys()].some(key => keyword.startsWith(key) && !cache.get(key).length);
			if (emptyPrefix) {
				cache.set(keyword, []);
				show([]);
				return;
			}

			const url = new URL(input.dataset.url, document.baseURI);
			url.searchParams.set('username', keyword);
			const request = ++lastRequest;
			ajaxJson(url.href, {
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
			})
				.then((res) => {
					const results = Array.isArray(res?.results) ? res.results : [];
					cache.set(keyword, results);
					// An older answer that arrives late must not replace the newer list
					if (request === lastRequest && input.value.trim() === keyword) {
						show(results);
					}
				})
				// Live search is an extra: when it fails, the form still searches on submit
				.catch(() => {
					if (request === lastRequest) {
						show([]);
					}
				});
		};

		input.addEventListener('input', () => {
			clearTimeout(timer);
			const keyword = input.value.trim();
			if (keyword.length < minLength) {
				lastRequest++;
				// Emptied too, or the arrow keys would bring back names for the old text
				show([]);
				return;
			}
			timer = setTimeout(() => search(keyword), 350);
		});

		input.addEventListener('keydown', (event) => {
			if (event.isComposing || event.keyCode === 229) {
				return;
			}
			const items = options();
			const current = active();
			const open = !list.hidden;

			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				if (!items.length) {
					return;
				}
				event.preventDefault();
				if (!open) {
					list.hidden = false;
					input.setAttribute('aria-expanded', 'true');
				}
				const step = event.key === 'ArrowDown' ? 1 : -1;
				const index = current ? items.indexOf(current) + step : (step > 0 ? 0 : items.length - 1);
				highlight(items[(index + items.length) % items.length]);
			} else if (event.key === 'Enter' && open && current) {
				// The name goes in the field; the next Enter submits the form
				event.preventDefault();
				choose(current);
			} else if (event.key === 'Escape' && open) {
				// Escape here mustn't also close a dialog the form is in
				event.preventDefault();
				event.stopPropagation();
				close();
			}
		});

		// mousedown would move the focus out of the field and close the list before the click
		list.addEventListener('mousedown', event => event.preventDefault());
		list.addEventListener('click', (event) => {
			const option = event.target.closest('[role="option"]');
			if (option) {
				choose(option);
				input.focus();
			}
		});
		input.addEventListener('blur', close);
	});
});

/**
 * Textareas grow with their text, as core.js's phpbb.resizeTextArea() does in prosilver: the
 * message editor up to 500px, others up to 250px, and never past the window height less 200px.
 * They only grow, so a size the reader dragged stays unless the text needs more, and an emptied
 * field goes back to its template height (the quick reply's collapsed bar). Off on windows under
 * 500px tall and for textareas with the class no-auto-resize.
 */
(() => {
	const grow = (textarea) => {
		if (!(textarea instanceof HTMLTextAreaElement) || textarea.classList.contains('no-auto-resize')) {
			return;
		}
		if (!textarea.value) {
			textarea.style.height = '';
			return;
		}
		if (window.innerHeight < 500) {
			return;
		}

		const isEditor = textarea.hasAttribute('data-editor') || textarea.closest('#message-box');
		const limit = Math.min(isEditor ? 500 : 250, Math.max(window.innerHeight - 200, isEditor ? 200 : 75));
		const style = getComputedStyle(textarea);
		// scrollHeight leaves out the borders; the height includes them (border-box)
		const borders = parseFloat(style.borderTopWidth) + parseFloat(style.borderBottomWidth);
		const needed = textarea.scrollHeight + borders;
		const current = textarea.getBoundingClientRect().height;

		if (needed > current + 1 && current < limit) {
			textarea.style.height = Math.min(needed, limit) + 'px';
		}
	};

	document.addEventListener('input', event => grow(event.target));
	// Not for an empty field, whose size the reader may have dragged
	document.addEventListener('focusin', event => event.target.value && grow(event.target));
	document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('textarea').forEach(grow));
})();

document.addEventListener('DOMContentLoaded', () => {

	// Reveal a hidden post (ignored foe or soft-deleted) in place; without JavaScript the link
	// loads it with view=show. viewtopic: data-post-id="12" (#p12, strip #post_hidden12). Topic
	// review: data-reveal="pr12" (#pr12, strip #post_hidden_pr12), keeping a half-written reply.
	document.addEventListener('click', (event) => {
		const link = event.target.closest('a.display_post[data-post-id], a.display_post[data-reveal]');

		if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		const postId = link.dataset.reveal || ('p' + link.dataset.postId);
		const post = document.getElementById(postId);
		if (!post) {
			return;
		}

		event.preventDefault();
		const strip = document.getElementById(link.dataset.reveal ? 'post_hidden_' + postId : 'post_hidden' + link.dataset.postId);
		post.hidden = false;
		post.setAttribute('tabindex', '-1');
		// Focus first, remove the strip after: removing the focused link first made Orca move to
		// the post silently, so the focus event announced nothing
		post.focus({ preventScroll: true });
		post.scrollIntoView({ block: 'nearest', behavior: reducedMotionPref.matches ? 'auto' : 'smooth' });
		// A timer rather than requestAnimationFrame, which doesn't run in a hidden tab
		setTimeout(() => strip?.remove(), 50);
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// "View first unread post" arrived via view=unread: show the post's own URL instead, as
	// core.js does, so reloading or sharing keeps pointing at that post.
	const unreadAnchor = document.querySelector('#unread[data-url]');
	if (unreadAnchor && window.history.replaceState) {
		window.history.replaceState(null, document.title, unreadAnchor.dataset.url.replace(/&amp;/g, '&'));
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Floating back-to-top button, shown after half a screen of scrolling (at most 400px), and
	// inert while invisible.
	const backToTop = document.querySelector('[data-back-to-top]');

	if (backToTop) {
		let scrollQueued = false;
		const syncBackToTop = () => {
			scrollQueued = false;
			const show = window.scrollY > Math.min(400, window.innerHeight / 2);

			if (backToTop.dataset.visible !== String(show)) {
				backToTop.dataset.visible = String(show);
				backToTop.inert = !show;
			}
		};

		window.addEventListener('scroll', () => {
			if (!scrollQueued) {
				scrollQueued = true;
				window.requestAnimationFrame(syncBackToTop);
			}
		}, { passive: true });
		syncBackToTop();

		backToTop.addEventListener('click', (event) => {
			event.preventDefault();
			window.scrollTo({ top: 0, behavior: reducedMotionPref.matches ? 'auto' : 'smooth' });
			// Keyboard focus follows to the top too, instead of staying in the footer. preventScroll
			// keeps the smooth scroll; tabindex="-1" makes <main> focusable without a Tab stop.
			const main = document.getElementById('main-content');
			if (main) {
				if (!main.hasAttribute('tabindex')) {
					main.setAttribute('tabindex', '-1');
				}
				main.focus({ preventScroll: true });
			}
		});
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// Settings switched by a <select data-togglable-settings> (UCP avatar type), as core.js's
	// phpbb.toggleSelectSettings: only the selected option's block (data-toggle-setting) shows,
	// and the inputs of hidden blocks are disabled so they aren't submitted.
	document.querySelectorAll('select[data-togglable-settings]').forEach((select) => {
		const sync = () => {
			Array.from(select.options).forEach((option) => {
				const target = option.dataset.toggleSetting ? document.querySelector(option.dataset.toggleSetting) : null;

				if (target) {
					target.hidden = !option.selected;
					target.querySelectorAll('input').forEach((field) => {
						field.disabled = !option.selected;
					});
				}
			});
		};

		select.addEventListener('change', sync);
		sync();
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// Group colours on dark surfaces. A colour core writes inline (group colours, [color] BBCode)
	// that falls below 4.5:1 against slate-800 has its OKLCH lightness raised just enough, keeping
	// the hue. The light theme keeps the colour as set. .forum-mods and .core-coloured wrap core
	// fragments whose coloured links carry no class; PM compose's group options are matched
	// through #group_list.
	const groupColourSelector = '.username-coloured, .group-coloured, .forum-mods [style*="color"], .core-coloured [style*="color"], '
		+ '#group_list option[style*="color"], .content span[style^="color"], .signature span[style^="color"], '
		+ '.forum-rules span[style^="color"], .forum-desc span[style^="color"]';
	const groupColourTarget = 4.5;
	const darkSurface = [30, 41, 59];
	const toLinear = (v) => {
		const c = v / 255;
		return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
	};
	const fromLinear = (v) => {
		const c = Math.min(1, Math.max(0, v));
		return Math.round(255 * (c <= 0.0031308 ? 12.92 * c : (1.055 * (c ** (1 / 2.4))) - 0.055));
	};
	const luminance = (rgb) => {
		const [r, g, b] = rgb.map(toLinear);
		return (0.2126 * r) + (0.7152 * g) + (0.0722 * b);
	};
	const contrastRatio = (a, b) => {
		const [lighter, darker] = [luminance(a), luminance(b)].sort((x, y) => y - x);
		return (lighter + 0.05) / (darker + 0.05);
	};
	const toOklab = (rgb) => {
		const [r, g, b] = rgb.map(toLinear);
		const l = Math.cbrt((0.4122214708 * r) + (0.5363325363 * g) + (0.0514459929 * b));
		const m = Math.cbrt((0.2119034982 * r) + (0.6806995451 * g) + (0.1073969566 * b));
		const s = Math.cbrt((0.0883024619 * r) + (0.2817188376 * g) + (0.6299787005 * b));
		return [
			(0.2104542553 * l) + (0.7936177850 * m) - (0.0040720468 * s),
			(1.9779984951 * l) - (2.4285922050 * m) + (0.4505937099 * s),
			(0.0259040371 * l) + (0.7827717662 * m) - (0.8086757660 * s),
		];
	};
	const oklabToLinear = (L, a, b) => {
		const l = (L + (0.3963377774 * a) + (0.2158037573 * b)) ** 3;
		const m = (L - (0.1055613458 * a) - (0.0638541728 * b)) ** 3;
		const s = (L - (0.0894841775 * a) - (1.2914855480 * b)) ** 3;
		return [
			(4.0767416621 * l) - (3.3077115913 * m) + (0.2309699292 * s),
			(-1.2684380046 * l) + (2.6097574011 * m) - (0.3413193965 * s),
			(-0.0041960863 * l) - (0.7034186147 * m) + (1.7076147010 * s),
		];
	};
	// Raise OKLCH lightness in small steps, trimming chroma only where the colour would
	// leave the sRGB gamut, until the colour reaches the target contrast.
	const liftCache = new Map();
	const liftForDark = (rgb) => {
		const key = rgb.join(' ');
		if (!liftCache.has(key)) {
			liftCache.set(key, liftUncached(rgb));
		}
		return liftCache.get(key);
	};
	const liftUncached = (rgb) => {
		if (contrastRatio(rgb, darkSurface) >= groupColourTarget) {
			return rgb;
		}
		const [L0, a0, b0] = toOklab(rgb);
		const chroma = Math.hypot(a0, b0);
		const hue = Math.atan2(b0, a0);
		for (let L = L0; L <= 1; L += 0.005) {
			let c = chroma;
			let lin = oklabToLinear(L, c * Math.cos(hue), c * Math.sin(hue));
			while (c > 0 && lin.some(v => v < -1e-4 || v > 1 + 1e-4)) {
				c = Math.max(0, c - 0.002);
				lin = oklabToLinear(L, c * Math.cos(hue), c * Math.sin(hue));
			}
			const out = lin.map(fromLinear);
			if (contrastRatio(out, darkSurface) >= groupColourTarget) {
				return out;
			}
		}
		return [255, 255, 255];
	};
	const parseRgb = (value) => {
		const match = /rgba?\(([^)]+)\)/.exec(value || '');
		return match ? match[1].split(/[\s,/]+/).filter(Boolean).slice(0, 3).map(Number) : null;
	};
	// [color=darkblue] keeps the keyword in the style attribute, so el.style.color is
	// "darkblue" and parseRgb() finds nothing. The browser resolves it on a detached-from-view
	// probe; results are cached, since a page repeats the same few colours.
	const resolvedColours = new Map();
	const resolveColour = (value) => {
		const direct = parseRgb(value);
		if (direct || !value) {
			return direct;
		}
		if (!resolvedColours.has(value)) {
			const probe = document.createElement('span');
			probe.style.color = value;
			probe.hidden = true;
			document.body.append(probe);
			resolvedColours.set(value, probe.style.color ? parseRgb(getComputedStyle(probe).color) : null);
			probe.remove();
		}
		return resolvedColours.get(value);
	};
	const adjustGroupColour = (el, isDark) => {
		if (el.dataset.groupColour === undefined) {
			if (!el.style.color) {
				return;
			}
			el.dataset.groupColour = el.style.color;
		}
		const own = resolveColour(el.dataset.groupColour);
		el.style.color = (isDark && own) ? `rgb(${liftForDark(own).join(' ')})` : el.dataset.groupColour;
	};
	const adjustGroupColours = (root = document) => {
		const isDark = document.documentElement.classList.contains('dark');
		if (root.matches?.(groupColourSelector)) {
			adjustGroupColour(root, isDark);
		}
		root.querySelectorAll?.(groupColourSelector).forEach(el => adjustGroupColour(el, isDark));
	};
	adjustGroupColours();
	new MutationObserver(() => adjustGroupColours()).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
	new MutationObserver((mutations) => {
		mutations.forEach(mutation => mutation.addedNodes.forEach((node) => {
			if (node.nodeType === Node.ELEMENT_NODE) {
				adjustGroupColours(node);
			}
		}));
	}).observe(document.body, { childList: true, subtree: true });
});

/* =========================================================================================
 * Page scripts
 *
 * Each section runs only when its markup is on the page; values from Twig arrive as data-*
 * attributes. The one inline script is the dark-mode check in base.html.twig, which must run
 * before the first paint.
 * ========================================================================================= */

/**
 * Message editor globals (posting_editor.html), as editor.js has them: form_name and text_name
 * (the form and textarea the editor functions below write into) and bbtags (the BBCode pairs
 * indexed by the toolbar's data-bbcode numbers). Kept as globals because extensions read them.
 * Custom BBCodes carry core's BBCODE_NAME ("'[tag]', '[/tag]'") in data-bbcode-name.
 */
(() => {
	const textarea = document.querySelector('textarea[data-editor]');
	if (!textarea || !textarea.form) {
		return;
	}

	window.form_name = textarea.form.id;
	window.text_name = textarea.name;

	const bbtags = ['[b]', '[/b]', '[i]', '[/i]', '[u]', '[/u]', '[quote]', '[/quote]', '[code]', '[/code]',
		'[list]', '[/list]', '[list=]', '[/list]', '[img]', '[/img]', '[url]', '[/url]', '[size=]', '[/size]'];
	document.querySelectorAll('[data-bbcode][data-bbcode-name]').forEach((button) => {
		const id = Number(button.dataset.bbcode);
		const [open = '', close = ''] = [...button.dataset.bbcodeName.matchAll(/'([^']*)'/g)].map((match) => match[1]);
		bbtags[id] = open;
		bbtags[id + 1] = close;
	});
	window.bbtags = bbtags;
})();

/**
 * PM history on the compose page: addquote() (below) checks bbcodeEnabled, which core
 * sets per message box (S_BBCODE_ALLOWED). <div id="topicreview" data-bbcode-enabled="0|1">
 */
(() => {
	const review = document.querySelector('[data-bbcode-enabled]');
	if (review) {
		window.bbcodeEnabled = review.dataset.bbcodeEnabled === '1';
	}
})();

/**
 * Message editor functions, ported from assets/javascript/editor.js with the same global names and
 * signatures, as extensions call them: bbstyle(), bbfontstyle(), insert_text(), attachInline(),
 * addquote() and generateQuote(). Each is defined only if nothing else did. Text goes in through
 * execCommand('insertText') so it stays on the undo stack.
 */
(() => {
	const define = (name, fn) => {
		if (typeof window[name] !== 'function') {
			window[name] = fn;
		}
	};

	// The textarea named by form_name / text_name (set above), in this window or, for a page
	// in a popup (insert_text's third argument), in its opener
	const editorTextarea = (win = window) => {
		const form = win.document.forms[win.form_name];
		return form?.elements[win.text_name] || win.document.querySelector('textarea[data-editor]');
	};

	// Focusing the textarea raises the on-screen keyboard, which covers the smilies dialog the text
	// came from; on touch an unfocused textarea takes the text without it (no undo step)
	const keepsKeyboardDown = (textarea) => textarea.ownerDocument.activeElement !== textarea && window.matchMedia('(pointer: coarse)').matches;

	// Replace the selection with text, keeping the edit undoable
	const replaceSelection = (textarea, text) => {
		let done = false;
		textarea.focus({ preventScroll: true });
		try {
			done = textarea.ownerDocument.execCommand('insertText', false, text);
		} catch {
			done = false;
		}
		if (!done) {
			textarea.setRangeText(text, textarea.selectionStart, textarea.selectionEnd, 'end');
			textarea.dispatchEvent(new Event('input', { bubbles: true }));
		}
	};

	/**
	 * Insert text at the caret. Like editor.js, a selection is not replaced: the text goes in
	 * before it and the selection moves along. spaces pads the text with a space on each side.
	 */
	define('insert_text', (text, spaces, popup) => {
		const textarea = editorTextarea(popup && window.opener ? window.opener : window);
		if (!textarea) {
			return;
		}

		const insert = spaces ? ` ${text} ` : text;
		const { selectionStart: start, selectionEnd: end } = textarea;
		if (keepsKeyboardDown(textarea)) {
			// WebKit focuses a field whose text or selection a script sets, unless it is disabled
			const { disabled } = textarea;
			textarea.disabled = true;
			// Chrome's selection stays in the field after it lost the focus, and the new text would
			// send the caret to the start
			textarea.ownerDocument.getSelection()?.removeAllRanges();
			textarea.setRangeText(insert, start, start, 'end');
			textarea.setSelectionRange(start + insert.length, end + insert.length);
			textarea.disabled = disabled;
			textarea.dispatchEvent(new Event('input', { bubbles: true }));
		} else {
			textarea.setSelectionRange(start, start);
			replaceSelection(textarea, insert);
			textarea.setSelectionRange(start + insert.length, end + insert.length);
		}
		if (popup) {
			textarea.blur();
		}
	});

	/**
	 * Wrap the selection in a BBCode pair and keep the wrapped text selected; without a
	 * selection, insert the pair and put the caret between the tags.
	 */
	define('bbfontstyle', (open, close) => {
		const textarea = editorTextarea();
		if (!textarea) {
			return;
		}

		const { selectionStart: start, selectionEnd: end } = textarea;
		const selected = textarea.value.slice(start, end);
		replaceSelection(textarea, open + selected + close);
		textarea.setSelectionRange(start + open.length, start + open.length + selected.length);
		textarea.focus({ preventScroll: true });
	});

	// Toolbar button: the BBCode pair at bbtags[n], or a list item for -1
	define('bbstyle', (number) => {
		if (number !== -1) {
			window.bbfontstyle(window.bbtags[number], window.bbtags[number + 1]);
		} else {
			window.insert_text('[*]');
		}
	});

	define('attachInline', (index, filename) => {
		window.insert_text(`[attachment=${index}]${filename}[/attachment]`);
	});

	// An attribute value as-is when BBCode allows it, otherwise quoted with whichever of ' or "
	// needs less escaping
	const formatAttributeValue = (str) => {
		if (!/[ "'\\\]]/.test(str)) {
			return str;
		}
		const single = `'${str.replace(/[\\']/g, '\\$&')}'`;
		const double = `"${str.replace(/[\\"]/g, '\\$&')}"`;
		return single.length < double.length ? single : double;
	};

	/**
	 * A [quote] block: author as the default attribute, then post_id, user_id, time... On its
	 * own lines when it is long or spans several lines.
	 */
	define('generateQuote', (text, attributes = {}) => {
		const body = text.trim();
		const { author, ...rest } = attributes;
		let quote = '[quote';
		if (author) {
			quote += `=${formatAttributeValue(author)}`;
		}
		Object.entries(rest).forEach(([name, value]) => {
			quote += ` ${name}=${formatAttributeValue(String(value))}`;
		});
		quote += ']';
		const newline = (quote + body + '[/quote]').length > 80 || body.includes('\n') ? '\n' : '';
		return `${quote}${newline}${body}${newline}[/quote]`;
	});

	// Lines longer than 80 characters broken at the first space after column 80
	const splitLines = (text) => text.split('\n').flatMap((line) => {
		const out = [];
		let rest = line;
		let at = rest.length > 80 ? rest.indexOf(' ', 80) : -1;
		while (at !== -1) {
			out.push(rest.slice(0, at));
			rest = rest.slice(at);
			at = rest.indexOf(' ', 80);
		}
		out.push(rest);
		return out;
	});

	/**
	 * Quote button (topic review, PM history): the text selected on the page if there is any,
	 * otherwise the whole message from the hidden <div id="message_{id}"> holding core's
	 * DECODED_MESSAGE. Without BBCode, a "name wrote:" line and "> " prefixed lines.
	 */
	define('addquote', (postId, username, wrote = 'wrote', attributes = {}) => {
		let text = window.getSelection()?.toString() || '';
		if (!text) {
			const source = document.getElementById(`message_${postId}`);
			if (!source) {
				return;
			}
			// Line breaks first, then decode the entities without parsing any markup
			const decoder = document.createElement('textarea');
			decoder.innerHTML = source.innerHTML.replace(/<br\s*\/?>/gi, '\n');
			text = decoder.value.replace(/ /g, ' ');
		}
		if (!text) {
			return;
		}

		if (window.bbcodeEnabled !== false) {
			window.insert_text(window.generateQuote(text, { ...attributes, author: username }));
		} else {
			window.insert_text(`${username} ${wrote}:\n${splitLines(text).map((line) => `> ${line}\n`).join('')}`);
		}
	});
})();

/**
 * Web push options for assets/javascript/webpush.js, which reads the global
 * phpbbWebpushOptions when the DOM is ready. ucp_notifications_webpush.html puts them in
 * <meta name="phpbb-webpush-options" content="{json}"> in <head>; webpush.js is output
 * after theme.js (definition.SCRIPTS in footer.html), so the global exists in time.
 */
(() => {
	const meta = document.querySelector('meta[name="phpbb-webpush-options"]');
	if (meta && typeof window.phpbbWebpushOptions === 'undefined') {
		try {
			window.phpbbWebpushOptions = JSON.parse(meta.content);
		} catch (error) {
			console.error('Invalid web push options', error);
		}
	}
})();

/**
 * Font Awesome from the CDN, with the bundled copy as fallback (S_ALLOW_CDN). The <link
 * id="font-awesome" data-fallback="…/font-awesome.min.css"> in base.html.twig names it.
 */
(() => {
	const cdn = document.getElementById('font-awesome');
	if (!cdn || !cdn.dataset.fallback) {
		return;
	}

	const probe = document.createElement('span');
	probe.className = 'fa';
	probe.style.display = 'none';
	document.body.appendChild(probe);
	if (getComputedStyle(probe).fontFamily !== '"Font Awesome 6 Free"') {
		const link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = cdn.dataset.fallback;
		cdn.after(link);
		cdn.remove();
	}
	probe.remove();
})();

/**
 * Cookie notice (S_COOKIE_NOTICE). The texts sit on the cookieconsent <script> tag in
 * footer.html as data-message / data-dismiss / data-link / data-href; the colours come from
 * the brand ramp, so the banner follows --brand-* like the rest of the style.
 */
(() => {
	const config = document.querySelector('script[data-cookie-consent]');
	if (!config || typeof window.cookieconsent !== 'object') {
		return;
	}

	window.addEventListener('load', () => {
		const rootStyle = getComputedStyle(document.documentElement);
		// cookieconsent derives its hover and focus shades by parsing the colour as hex, so an
		// hsl() value left those invalid. The browser resolves the brand step to rgb() here,
		// which is then written out as #rrggbb.
		const probe = document.createElement('span');
		document.body.append(probe);
		const brand = (step) => {
			probe.style.color = `hsl(${rootStyle.getPropertyValue(`--brand-${step}`).trim()})`;
			const rgb = getComputedStyle(probe).color.match(/\d+/g) || [0, 0, 0];
			return '#' + rgb.slice(0, 3).map(v => Number(v).toString(16).padStart(2, '0')).join('');
		};

		window.cookieconsent.initialise({
			palette: {
				popup: { background: brand(800) },
				button: { background: brand(100), text: brand(900) },
			},
			theme: 'classic',
			content: {
				message: config.dataset.message,
				dismiss: config.dataset.dismiss,
				link: config.dataset.link,
				href: config.dataset.href,
			},
		});
		probe.remove();
	});
})();

/**
 * UCP / MCP side menu (<details id="cp-nav" open>). Open in the markup so it works without
 * JavaScript; collapsed on phones, and forced open again when the window grows to md. The
 * head script in base.html.twig adds .js-nav-pending, which main.css uses to hide the menu's
 * contents on phones until this has run, so phones never see it flash open.
 */
(() => {
	const nav = document.getElementById('cp-nav');
	const wide = window.matchMedia('(min-width: 768px)');
	if (nav && !wide.matches) {
		nav.open = false;
	}
	// First, before anything below can throw (base.html.twig also drops it on load)
	document.documentElement.classList.remove('js-nav-pending');
	if (nav) {
		wide.addEventListener?.('change', (event) => {
			if (event.matches) {
				nav.open = true;
			}
		});
	}
})();

/**
 * Language switch on registration: the Go button beside the language select
 * (data-lang-switch-go) stores the choice in the language cookie and sets change_lang, so core
 * reloads the form in that language. Nothing happens on change, as that would change context
 * without warning (WCAG 3.2.2). Without JavaScript Go still works, only without the cookie.
 */
document.addEventListener('submit', (event) => {
	const form = event.target;
	if (!form.dataset?.langSwitch || !event.submitter?.matches('[data-lang-switch-go]')) {
		return;
	}

	const select = document.getElementById(form.dataset.langSelect);
	if (!select) {
		return;
	}
	document.cookie = `${form.dataset.langSwitch}=${select.value}; path=${form.dataset.langSwitchPath}`;
	if (form.elements.change_lang) {
		form.elements.change_lang.value = select.value;
	}
});

/**
 * Date format (ucp_prefs_personal.html): core preselects the saved preset, or the last option
 * ("custom") when the saved format isn't one. Only the text field is submitted, so it is
 * visible without JavaScript; here it is shown only for "custom", and picking a preset copies
 * it into the field. <select id="dateoptions" data-default-format="{A_DEFAULT_DATEFORMAT}">;
 * the A_ value is addslashes()ed for JavaScript strings, so it is unescaped here.
 */
(() => {
	const select = document.getElementById('dateoptions');
	const custom = document.getElementById('custom_date');
	const field = document.getElementById('dateformat');
	if (!select || !custom || !field) {
		return;
	}

	const fallback = (select.dataset.defaultFormat || '').replace(/\\(.)/g, '$1');
	const sync = (fromUser) => {
		const isCustom = select.value === 'custom';
		custom.hidden = !isCustom;
		if (fromUser) {
			field.value = isCustom ? fallback : select.value;
		}
	};
	select.addEventListener('change', () => sync(true));
	sync(false);
})();

/**
 * Tabs (MCP topic view, posting page options): <div data-tabs data-active="panel-id"
 * data-tab-on="classes" data-tab-off="classes" [data-tab-field="show_panel"]> holds tabs marked
 * data-tab="panel-id" (buttons, or links that work as jump links without JavaScript), or
 * prosilver's data-subpanel from extensions. A tab only switches the visible panel; it must not
 * preselect an MCP action. data-tab-field receives the active panel id, so the page comes back
 * on the same tab after a submit. Arrow keys (flipped in RTL), Home and End, as WAI-ARIA tabs.
 * data-mcp-tabs still works as the root.
 */
document.querySelectorAll('[data-tabs], [data-mcp-tabs]').forEach((root) => {
	const tabs = [...root.querySelectorAll('[data-tab], [data-subpanel]')];
	const panelId = (tab) => tab.dataset.tab || tab.dataset.subpanel;
	const panelOf = (tab) => document.getElementById(panelId(tab));
	if (!tabs.length) {
		return;
	}

	const on = (root.dataset.tabOn || '').split(' ').filter(Boolean);
	const off = (root.dataset.tabOff || '').split(' ').filter(Boolean);
	const field = root.dataset.tabField ? root.closest('form')?.elements[root.dataset.tabField] : null;

	// Links become tabs: give them and their panels the roles buttons already carry in markup
	const list = tabs[0].parentElement;
	list.setAttribute('role', 'tablist');
	tabs.forEach((tab) => {
		tab.setAttribute('role', 'tab');
		if (!tab.id) {
			tab.id = `${panelId(tab)}-tab`;
		}
		tab.setAttribute('aria-controls', panelId(tab));
		const panel = panelOf(tab);
		if (panel) {
			panel.setAttribute('role', 'tabpanel');
			panel.setAttribute('aria-labelledby', tab.id);
		}
	});

	const show = (id) => {
		const current = tabs.find((tab) => panelId(tab) === id && panelOf(tab)) || tabs[0];
		tabs.forEach((tab) => {
			const active = tab === current;
			tab.setAttribute('aria-selected', active ? 'true' : 'false');
			tab.tabIndex = active ? 0 : -1;
			on.forEach((name) => tab.classList.toggle(name, active));
			off.forEach((name) => tab.classList.toggle(name, !active));
			const panel = panelOf(tab);
			if (panel) {
				panel.hidden = !active;
			}
		});
		if (field) {
			field.value = panelId(current);
		}
	};

	tabs.forEach((tab) => tab.addEventListener('click', (event) => {
		event.preventDefault();
		show(panelId(tab));
	}));
	list.addEventListener('keydown', (event) => {
		const i = tabs.indexOf(document.activeElement);
		if (i < 0 || event.altKey || event.ctrlKey || event.metaKey) {
			return;
		}
		// The posting tabs are links, which Space would scroll past: activate like a button
		if (event.key === ' ') {
			event.preventDefault();
			show(panelId(tabs[i]));
			return;
		}
		const rtl = getComputedStyle(root).direction === 'rtl';
		const to = {
			ArrowRight: rtl ? i - 1 : i + 1,
			ArrowLeft: rtl ? i + 1 : i - 1,
			Home: 0,
			End: tabs.length - 1,
		}[event.key];
		if (to === undefined) {
			return;
		}
		event.preventDefault();
		const next = tabs[(to + tabs.length) % tabs.length];
		show(panelId(next));
		next.focus();
	});

	// A field with an invalid value inside a hidden panel (a poll length of 1000 on the Poll tab)
	// cannot take the browser's validation bubble, and Chrome then refuses to submit with only
	// a console message. Show its panel first; the browser focuses the field right after.
	root.closest('form')?.addEventListener('invalid', (event) => {
		const panel = event.target.closest?.('[role="tabpanel"]');
		const tab = panel?.hidden ? tabs.find((candidate) => panelOf(candidate) === panel) : null;
		if (tab) {
			show(panelId(tab));
		}
	}, true);

	// Open a tab from script (the attachment uploader, when files are dropped on the message box)
	root.addEventListener('tabs:show', (event) => show(event.detail));
	show(root.dataset.active);
});

/**
 * Height-limited scroll boxes (data-scroll-focus) keep tabindex="0" only while their content
 * scrolls, so a short one isn't an empty Tab stop. Without JavaScript they stay focusable.
 */
(() => {
	const boxes = document.querySelectorAll('[data-scroll-focus]');
	const update = (box) => {
		if (box.scrollHeight > box.clientHeight + 2 || box.scrollWidth > box.clientWidth + 2) {
			box.setAttribute('tabindex', '0');
		} else if (document.activeElement !== box) {
			box.removeAttribute('tabindex');
		}
	};
	boxes.forEach((box) => {
		update(box);
		if (typeof ResizeObserver === 'function') {
			const observer = new ResizeObserver(() => update(box));
			observer.observe(box);
			[...box.children].forEach((child) => observer.observe(child));
		}
		box.addEventListener('load', () => update(box), true);
	});
	window.addEventListener('load', () => boxes.forEach(update));
})();

/**
 * Expand / collapse for height-limited post bodies: <button data-expand-target="id" class="hidden">
 * shows only while the box overflows. Its name stays "Expand view"; aria-expanded gives the state.
 */
(() => {
	document.querySelectorAll('[data-expand-target]').forEach((button) => {
		const box = document.getElementById(button.dataset.expandTarget);
		if (!box) {
			return;
		}

		const check = () => {
			if (!box.classList.contains('!max-h-none')) {
				button.classList.toggle('hidden', box.scrollHeight <= box.clientHeight + 2);
			}
		};
		if (typeof ResizeObserver === 'function') {
			const observer = new ResizeObserver(check);
			observer.observe(box);
			[...box.children].forEach((child) => observer.observe(child));
		}
		box.addEventListener('load', check, true);
		window.addEventListener('load', check);
		check();

		button.addEventListener('click', () => {
			const open = box.classList.toggle('!max-h-none');
			button.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	});
})();

/**
 * MCP ban (mcp_ban.html). "Until -> " (value -1) reveals the date field, which only accepts
 * future dates; the unban list shows the length and reasons of the first selected entry
 * (<option data-length data-reason data-give-reason>).
 */
(() => {
	const length = document.getElementById('banlength');
	const other = document.getElementById('banlengthother');
	if (length && other) {
		const sync = () => {
			const show = length.value === '-1';
			other.classList.toggle('hidden', !show);
			other.classList.toggle('inline-flex', show);
		};
		length.addEventListener('change', sync);
		const date = document.getElementById('banlengthother_input');
		if (date) {
			const now = new Date();
			date.min = new Date(now.getTime() - (now.getTimezoneOffset() * 60000)).toISOString().slice(0, 10);
		}
		sync();
	}

	const unban = document.getElementById('unban');
	if (unban) {
		const fields = {
			length: document.getElementById('unbanlength'),
			reason: document.getElementById('unbanreason'),
			giveReason: document.getElementById('unbangivereason'),
		};
		const details = document.getElementById('unban-details');
		unban.addEventListener('change', () => {
			const option = unban.selectedIndex > -1 ? unban.options[unban.selectedIndex] : null;
			Object.keys(fields).forEach((key) => {
				if (fields[key]) {
					fields[key].textContent = (option && option.dataset[key]) || '–';
				}
			});
			// One announcement for the three values together: a live region on the list itself
			// reads each <dd> as it changes, without its label. Separators come from the board's
			// language (data-l-colon, data-l-separator).
			if (details) {
				const colon = details.dataset.lColon || ':';
				const separator = details.dataset.lSeparator || ',';
				announce([...details.querySelectorAll('dt')].map((dt) => dt.textContent + colon + ' ' + dt.nextElementSibling.textContent).join(separator.trim() + ' '));
			}
		});
	}
})();

/**
 * Pages shown inside a dialog's iframe (member search, more smilies) or, without JavaScript
 * on the opener, in a tab opened from it: helpers shared by the two sections below.
 */
const framedPage = (() => {
	const framed = window.parent !== window;
	return {
		framed,
		host: framed ? window.parent : window.opener,
		// The base template's "Skip to content" link would be the first Tab stop in the dialog
		dropSkipLink: () => document.querySelector('a[href="#main-content"]')?.remove(),
		// Escape inside an iframe never reaches the parent's dialog
		forwardEscape: (eventName) => document.addEventListener('keydown', (event) => {
			// Not while an IME is composing: there Escape cancels the candidate, not the dialog. Nor
			// when it closed something in the page, such as the page jump
			if (event.key === 'Escape' && !event.defaultPrevented && !event.isComposing && event.keyCode !== 229) {
				window.parent.dispatchEvent(new window.parent.CustomEvent(eventName));
			}
		}),
	};
})();

/**
 * Member search page in the "Find a member" dialog (memberlist_body.html, S_IN_SEARCH_POPUP),
 * the counterpart of prosilver's insert_marked_users() / insert_single_user(). The chosen names
 * go into the host page's field named by <form id="results" data-form-name data-field-name>;
 * a textarea collects one name per line, an input takes the last one.
 */
(() => {
	const results = document.querySelector('form#results[data-form-name]');
	if (!results) {
		return;
	}

	const { framed, host } = framedPage;
	const field = () => {
		const form = host && host.document.forms[results.dataset.formName];
		return form ? form.elements[results.dataset.fieldName] : null;
	};
	const insert = (target, value) => {
		if (target) {
			target.value = (target.value.length && target.type === 'textarea') ? `${target.value}\n${value}` : value;
		}
	};
	const done = () => {
		if (framed) {
			window.parent.dispatchEvent(new window.parent.CustomEvent('phpbb:member-search-done', {
				detail: { form: results.dataset.formName, field: results.dataset.fieldName },
			}));
		} else {
			window.close();
		}
	};

	if (framed) {
		framedPage.dropSkipLink();
		framedPage.forwardEscape('phpbb:member-search-done');
	}

	// "Select" next to one member
	document.addEventListener('click', (event) => {
		const button = event.target.closest('[data-insert-user]');
		if (button) {
			event.preventDefault();
			insert(field(), button.dataset.insertUser);
			done();
		}
	});

	// "Select marked": every ticked name, instead of submitting the form
	results.addEventListener('submit', (event) => {
		event.preventDefault();
		const target = field();
		results.querySelectorAll('input[name="user"]:checked').forEach((box) => insert(target, box.value));
		done();
	});
})();

/**
 * More smilies (posting_smilies.html), in the posting page's modeless smilies dialog or a tab.
 * A smiley goes into the host page's textarea through its own insert_text() (theme.js); the
 * dialog stays open for more.
 */
(() => {
	if (!document.querySelector('[data-smilies]')) {
		return;
	}

	const { framed, host } = framedPage;
	const close = () => {
		if (framed) {
			window.parent.dispatchEvent(new window.parent.CustomEvent('phpbb:frame-dialog-close'));
		} else {
			window.close();
		}
	};

	if (framed) {
		framedPage.dropSkipLink();
		framedPage.forwardEscape('phpbb:frame-dialog-close');
	} else {
		// Only the tab needs its own close button; the dialog has one
		document.querySelector('[data-smilies-footer]').hidden = false;
		document.querySelector('[data-smilies-close-wrap]').hidden = false;
	}

	document.addEventListener('click', (event) => {
		const smiley = event.target.closest('[data-smiley]');
		if (smiley) {
			event.preventDefault();
			if (host && typeof host.insert_text === 'function') {
				host.insert_text(smiley.dataset.smiley, true);
				// insert_text() focuses the host's textarea, which in the modeless dialog would
				// pull keyboard users out of the smilies: hand focus back (keyboard only; detail
				// is 0 for Enter and the click count otherwise)
				if (framed && event.detail === 0) {
					window.focus();
					smiley.focus({ preventScroll: true });
				}
			}
		} else if (event.target.closest('[data-smilies-close]')) {
			close();
		}
	});
})();

/**
 * Page jump (pagination.html), as prosilver's pageJump(): Go, or Enter in the field, loads that
 * page. Enter is always caught, as the pager can sit inside a form. Opening the panel moves focus
 * into the field.
 */
(() => {
	/** The message element under the field (pagination.html), or null in a child style without it */
	const errorFor = (box) => box.parentElement.querySelector('[data-page-jump-error]');

	const clearError = (box) => {
		const input = box.querySelector('input');
		const error = errorFor(box);
		input.removeAttribute('aria-invalid');
		input.removeAttribute('aria-describedby');
		if (error) {
			error.hidden = true;
			error.textContent = '';
		}
	};

	/**
	 * Say what is wanted, with the valid range (core's JUMP_PAGE text from data-l-hint), and mark
	 * the field invalid.
	 */
	const showError = (box, total) => {
		const input = box.querySelector('input');
		const error = errorFor(box);
		const hint = box.dataset.lHint;
		const inputHadFocus = document.activeElement === input;

		if (error && hint) {
			const range = Number.isFinite(total) ? `(1–${total})` : '';
			const message = range ? `${hint} ${range}` : hint;
			// The range is its own left-to-right, no-wrap unit: a line may break after the en dash otherwise
			// ("(1–" / "7)"), and in a right-to-left page the order needs fixing as well
			error.replaceChildren(document.createTextNode(range ? `${hint} ` : hint));
			if (range) {
				const rangeEl = document.createElement('span');
				rangeEl.dir = 'ltr';
				rangeEl.className = 'whitespace-nowrap';
				rangeEl.textContent = range;
				error.append(rangeEl);
			}
			error.hidden = false;
			input.setAttribute('aria-invalid', 'true');
			input.setAttribute('aria-describedby', error.id);
			// Focus coming back from the Go button makes a screen reader read the description; with focus
			// already in the field (Enter) nothing re-reads it, so say it
			if (inputHadFocus) {
				announce(message);
			}
		}

		input.focus();
		input.select();
	};

	const jump = (box) => {
		const input = box.querySelector('input');
		const page = Number(input.value);
		const total = Number(box.dataset.totalPages) || Infinity;

		if (input.value.trim() === '' || !Number.isInteger(page) || page < 1 || page > total) {
			showError(box, total);
			return;
		}

		const base = box.dataset.baseUrl.replace(/&amp;/g, '&');
		const start = (page - 1) * Number(box.dataset.perPage);
		window.location.href = `${base}${base.includes('?') ? '&' : '?'}${box.dataset.startName}=${start}`;
	};

	document.addEventListener('click', (event) => {
		const go = event.target.closest?.('[data-page-jump-go]');
		if (go) {
			jump(go.closest('[data-page-jump]'));
		}
	});

	// Typing a new number withdraws the message about the old one
	document.addEventListener('input', (event) => {
		const box = event.target.closest?.('[data-page-jump]');
		if (box) {
			clearError(box);
		}
	});

	// Focus the field once the panel has opened. The dropdown's own click handler stops
	// propagation, so this listens in the capture phase and waits a tick for it to run.
	document.addEventListener('click', (event) => {
		const trigger = event.target.closest?.('.page-jump [data-dropdown-button]');
		if (trigger) {
			setTimeout(() => {
				if (trigger.getAttribute('aria-expanded') === 'true') {
					trigger.closest('.page-jump').querySelector('[data-page-jump] input')?.focus();
				}
			}, 0);
		}
	}, true);

	document.addEventListener('keydown', (event) => {
		if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) {
			return;
		}
		const box = event.target.closest?.('[data-page-jump]');
		if (box) {
			event.preventDefault();
			jump(box);
		}
	});
})();

/**
 * Stand-ins for the :has() states of templates, in engines without :has() (before Chrome 105,
 * Firefox 121, Safari 15.4). Each state has a data attribute next to its has-[…] utility:
 * data-has-checked (a label, card or row that holds a checked box), data-has-focus (a poll
 * option that holds the focused control) and data-filled on the quick-reply card. Where :has()
 * works this does nothing.
 */
(() => {
	if (CSS.supports('selector(:has(*))')) {
		return;
	}

	const hosts = [...document.querySelectorAll('[class*="has-[:checked]"], [class*="has-[.c-check:checked]"], [class*="has-[:focus-visible]"]')];
	const quickReply = document.querySelector('[data-qr-group]');
	if (!hosts.length && !quickReply) {
		return;
	}

	const sync = () => {
		const active = document.activeElement;
		hosts.forEach((host) => {
			const checked = host.className.includes('has-[.c-check:checked]') ? '.c-check:checked' : ':checked';
			host.toggleAttribute('data-has-checked', host.querySelector(checked) !== null);
			host.toggleAttribute('data-has-focus', host !== active && host.contains(active) && active.matches(':focus-visible'));
		});
		if (quickReply) {
			const textarea = quickReply.querySelector('textarea');
			quickReply.toggleAttribute('data-filled', !!textarea && textarea.value !== '');
		}
	};

	['change', 'input', 'focusin', 'focusout'].forEach((type) => document.addEventListener(type, () => {
		// focusout fires before the next control has focus
		setTimeout(sync, 0);
	}));
	window.addEventListener('pageshow', sync);
	sync();
})();

/**
 * Profile fields: core prints their inputs as ready-made HTML, so the template can't add
 * attributes. Notes marked data-describes="field id" describe the input (an error box also marks
 * it invalid), and a <label data-required for> marks it required.
 */
(() => {
	document.querySelectorAll('[data-describes][id]').forEach((note) => {
		const field = document.getElementById(note.dataset.describes);
		if (!field) {
			return;
		}

		field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), note.id].filter(Boolean).join(' '));
		if (note.classList.contains('c-error-box')) {
			field.setAttribute('aria-invalid', 'true');
		}
	});

	document.querySelectorAll('label[data-required][for]').forEach((label) => {
		document.getElementById(label.htmlFor)?.setAttribute('aria-required', 'true');
	});
})();
