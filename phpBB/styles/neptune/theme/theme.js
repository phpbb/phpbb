/**
 * phpBB Neptune Theme JS
 * Pure vanilla ES6 JavaScript. Framework and library free.
 * Handles: Dark Theme Toggle, Menu Dropdowns, Accessible Keyboard navigations, Hamburger toggling,
 * web push subscribing, and the minimal phpbb helpers required by core scripts.
 */

/**
 * Select the contents of a [code] block.
 *
 * Core renders the block's "Select all" link as <a href="#" onclick="selectCode(this); return
 * false;">. prosilver defines selectCode() in forum_fn.js, which this style doesn't load; without
 * it the click threw, "return false" never ran, and href="#" jumped to the top of the page.
 * Defined only if nothing else did.
 *
 * @param {HTMLElement} link The "Select all" link inside .codebox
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
 * BBCode output (bbcode.html). Neptune's templates carry data-* hooks instead of prosilver's
 * inline onclick handlers:
 *
 * - <button data-select-code hidden> in a .codebox header selects the block's code. It ships
 *   hidden because it does nothing without this script.
 * - <a data-quoted-post href="viewtopic.php?p=12#p12"> in a quote's <cite> jumps within the page
 *   when the quoted post is on it (prosilver: onclick="if(document.getElementById(hash.substr(1)))
 *   href=hash"), and otherwise follows the link to the post's own page.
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
 * Check or uncheck every enabled checkbox in a form whose name starts with a prefix.
 *
 * The "Mark all" / "Unmark all" links in UCP lists and the memberlist call this as
 * marklist('ucp', 'attachment', true). prosilver defines it in forum_fn.js with jQuery;
 * this style loads neither, so it is provided natively here -- unless something else
 * already defined it.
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
 * Declarative replacements for prosilver's inline event handlers.
 *
 * Neptune templates carry no on*="…" attributes: they mark elements with data-* attributes
 * and the delegated listeners below do the work, so a template never calls a function that
 * the page might not load (the dead popup() / find_username() calls of the 10-11 audit).
 *
 * - <button type="button" data-marklist="ucp" data-marklist-name="t f" data-marklist-state="1">
 *   checks (state 1) or unchecks (state 0) the boxes of form #ucp whose names start with one
 *   of the space-separated prefixes; an empty name means every box ("Mark all / Unmark all").
 *
 * There is deliberately no submit-on-change hook: a control that reloads the page as soon as
 * it is toggled changes context without warning (WCAG 3.2.2). Give it a Go button instead,
 * as the MCP queue and reports do for "Only this topic".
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

/** How long an AJAX action may take before it is aborted (prosilver's core.js also uses 60s) */
const AJAX_TIMEOUT = 60000;

/**
 * Short spoken announcements (loading, web push subscribed) through one persistent polite
 * status region. It is created empty when the page loads and the text is written a moment
 * later, so screen readers notice the change; a region created with its text already inside
 * is often not read (thirteenth audit).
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
 * Breadcrumb aria-current. header.html marks the last crumb itself on index and viewforum; on
 * other pages whose trail ends at the page you are on (the member list, the UCP front page,
 * extension pages) the last crumb is marked here when its URL is this page's URL, ignoring
 * sid, style and the hash. Trails that end at a parent (a topic's forum) stay unmarked.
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
 * A server-rendered error box (.c-error-box, role="alert"): a failed submit reloads the page with
 * the box already in it, and role="alert" on content present at load is not reliably announced.
 * The first one is focused once (tabindex="-1" is set here), so a screen reader reads it and a
 * keyboard user starts there, and the browser scrolls it into view. Only when nothing else has
 * focus: a field with autofocus (the login form) keeps it and points at the box with
 * aria-describedby instead. A box marked data-no-focus (a notice shown on every visit) is skipped,
 * and so is one that isn't rendered (a closed panel: focus() would do nothing) or a page opened
 * on a #fragment that exists (a deep link such as #p123: focusing the box would scroll away from
 * the post the link points at).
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
 * control that has it: focus would fall to <body>. Focus moves to the first available fallback
 * and returns to the control once it is usable again, if the user hasn't moved on. A fallback
 * that isn't focusable by itself gets tabindex="-1". Neptune's own busy states use aria-disabled
 * instead (attachments.js, avatars.js), so this is only for markup Neptune doesn't drive.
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
 * Message editor bindings (posting_editor.html, the topic review in posting_topic_review.html and the
 * PM history on the compose page). They call the editor functions further down ("Message
 * editor functions", ported from editor.js).
 *
 * - [data-bbcode="0"]          toolbar button: bbstyle(0)
 * - [data-bbcode-size="85"]    font size disclosure: see the font colour section below
 * - [data-insert-smiley=":)"]  smiley box: insert_text(':)', true)
 * - [data-quote="12"]          quote button: addquote(12, data-quote-author, data-quote-wrote,
 *                              { post_id (if data-quote-post-id), time, user_id })
 *
 * editor.js's storeCaret() and initInsertions() only mattered in Internet Explorer, so the
 * port leaves them out and the textarea needs no handlers for them.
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
 * Font size and font colour disclosures (posting_editor.html). A size button
 * [data-bbcode-size="85"] wraps the selection in [size=85]; a swatch [data-bbcode-colour="#hex"]
 * or the custom <input type="color" data-bbcode-colour-custom> wraps it in [color=#hex].
 * The panel then closes and bbfontstyle() puts focus back in the message. The custom picker
 * inserts on "change" (the native picker closing), not on "input", which fires on every drag
 * step. Font size used to be a <select> acting on "change", which on Windows fires for every
 * arrow key on a closed select (thirteenth audit, P2-2).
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
 * Unread notifications (notification_dropdown.html, ucp_notifications.html), the counterpart
 * of prosilver's phpbb.markNotifications() in core.js, which Neptune doesn't load.
 *
 * - <a href="U_MARK_READ" data-real-url="URL">: an unread item. Without JS the link goes
 *   through core's mark-read route, which redirects to URL. With JS the item is marked read in
 *   the background (a keepalive request, so it survives the page unloading) and the link is
 *   pointed at URL before the browser follows it. That also covers middle-click and
 *   Ctrl/Cmd-click, and it avoids core's redirect, which sends URL's "&amp;" into the
 *   Location header unescaped (mcp.php?r=3&amp;i=pm_reports… loses i and mode).
 * - <a class="mark_read" data-ajax="notification.mark_read">: the dot marks the item read
 *   in place instead of navigating (U_MARK_READ would redirect to URL).
 *
 * Either way the dropdown row loses its unread styling (tint, dot, and the title and reference
 * ink, swapped from data-ink-unread to data-ink-read), and the bell's badge and the "(n)" in
 * the page title count down.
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
	markNotificationRead(markUrl).catch(() => {});
	showNotificationRead(link.closest('[data-notification-unread]'));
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
 * Attachments panel (posting_attach_body.html).
 *
 * <button type="button" class="hidden" data-attach-inline="0" data-attach-filename="a.png">
 * "Place inline": attachInline(0, 'a.png') inserts [attachment=0]a.png[/attachment]. It ships
 * hidden because it does nothing without this file; uploading and deleting are plain submits.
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
 * Submit a form as if `submitter` had been pressed, so the button's name/value reach core.
 *
 * Uses form.requestSubmit(submitter) where the browser has it. Safari only gained it in 16,
 * and the browserslist still covers Safari / iOS 15.4, where calling it threw and left
 * the form stuck. There the button's name/value travel in a hidden field and the form goes
 * through HTMLFormElement.prototype.submit (not shadowed by a control named "submit"). That
 * path fires no submit event, so handlers that held the first submit back aren't re-entered.
 * Used by the confirm dialog, the reCAPTCHA handler, the avatar cropper (avatars.js) and the
 * held upload submit (attachments.js).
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
 * Confirm before submitting.
 *
 * <button type="submit" name="action[del_all]" value="…" data-confirm="Are you sure…?"
 *         [data-confirm-title="…"]>
 * opens the confirm dialog (<template id="phpbb_confirm"> in footer.html) instead of
 * submitting. Its confirm button carries the pressed button's own label, and only "confirm"
 * submits the form, with that button as the submitter so its name/value reach the server.
 * Cancel, Escape and a backdrop click do nothing. For destructive actions that core runs
 * without a confirm_box() of its own (MCP » User notes » Delete all); actions that already
 * get core's confirm page must not add a second one.
 *
 * Listening for 'submit' rather than 'click' also catches Enter in a field when this button
 * is the form's default. Without JavaScript the button submits directly, as in prosilver.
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
 * Enter in a form field, handled once for every form (the posting page, PM compose, the UCP,
 * MCP and confirm pages).
 *
 * The browser answers Enter in a field by clicking the form's *first* submit button, and it does
 * so in checkbox, radio, range, number and date fields as well as in text fields: a friend's
 * "Add" in the UCP sidebar, "Save draft" when posting, "Delete rule" in the PM rule wizard, the
 * avatar form uploaded uncropped from the cropper's zoom slider. So:
 *  - a one-line field that names its own button with data-enter-click="selector" (the PM
 *    recipient field: "Add") clicks that one, in any form;
 *  - a one-line field marked data-enter-none swallows plain Enter, where no button of the form
 *    belongs to it (the MCP merge topic ID: the form's Submit applies the action chosen in a
 *    select further down, which may be Delete);
 *  - a form with a .default-submit-action button (the posting forms; prosilver submits with
 *    Ctrl/Cmd+Enter from editor.js, which this style does not load) submits on Ctrl/Cmd+Enter
 *    only, and plain Enter in any of its fields is swallowed;
 *  - in other forms with more than one submit button, plain Enter is swallowed in the controls
 *    where Enter has no typing meaning (checkbox, radio, range), because there the first button
 *    is only an accident of source order. A form whose first button is meant as the default
 *    leaves it alone: the confirm page puts a hidden copy of "Yes" first (data-default-submit) for
 *    exactly that.
 * Text fields in other forms keep the browser's behaviour (a login or search form submits), and
 * Enter on a button, a textarea or a file field is never touched.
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

	// A one-line field that names its own button (data-enter-click="selector") clicks that one
	// on Enter, in any form (MCP user notes: the keyword search's "Search", not "Submit")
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
 * Buttons that must not take focus from a field on a mouse press (data-keep-focus on their
 * container). The quick-reply button row only shows while the form has focus
 * (group-focus-within), and Safari doesn't focus a button on press: the textarea blurred, the
 * row collapsed and "Full editor" vanished before the click landed. Cancelling mousedown keeps
 * the focus where it is; the click still fires, and keyboard focus is untouched. A touch tap
 * sends the same mousedown afterwards.
 */
document.addEventListener('mousedown', (event) => {
	if (event.target.closest?.('[data-keep-focus]')) {
		event.preventDefault();
	}
});

/**
 * reCAPTCHA v2 (invisible) and v3 (captcha_recaptcha.html, captcha_recaptcha_v3.html).
 * A port of phpbb.recaptcha in core.js, which this style does not load. The first submit runs
 * the check instead of submitting; once Google answers, the form is submitted again with the
 * same button, which then goes through. v2 calls window.phpbbRecaptchaOnLoad when its script
 * has loaded and phpbbRecaptchaOnSubmit with the result; v3 is bound straight away and asks
 * for a token on submit.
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
 * Code editing in the message textarea (posting_editor.html, textarea[data-editor]): while the
 * caret is inside [code]…[/code], Tab inserts a tab character and Enter keeps the indentation
 * of the line above. Outside a code block both keys behave normally, and Shift+Tab always
 * moves focus, so the textarea is never a keyboard trap.
 *
 * The native counterpart of phpbb.applyCodeEditor() / phpbb.inBBCodeTag() in core.js, which
 * prosilver runs from editor.js's jQuery ready handler. This style loads neither jQuery nor
 * core.js. Unlike core, modified Enter is left alone so Ctrl/Cmd+Enter still submits (posting
 * keys, above); the listener sits on the textarea, so it runs before that document handler.
 * Inserts go through execCommand to stay on the browser's undo stack.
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
 * "Find a member" in a dialog instead of a popup window (PM recipients).
 *
 * <a data-member-search href="memberlist.php?mode=searchuser&form=…&field=…"> loads the
 * search into the iframe of <dialog id="member-search-dialog"> (member_search_dialog.html).
 * Without JavaScript, or with a modifier key, the link opens the page as usual. The search
 * page (memberlist_body.html, S_IN_SEARCH_POPUP) writes the chosen names into this page's
 * field and then fires 'phpbb:member-search-done' on this window.
 *
 * Where <dialog> is missing (before Firefox 98) the page opens in a popup window, as in
 * prosilver, rather than in a tab; if the browser blocks the popup the link opens as usual.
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
 * <a data-frame-dialog="smilies-dialog" href="…"> loads its href into the iframe of the
 * <dialog data-frame-dialog-host> it names. Without JavaScript, or with a modifier key, the
 * link opens the page in a new tab as usual (target="_blank" rel="opener"); where <dialog> is
 * missing (before Firefox 98) it opens in a popup window, as in prosilver. The iframe keeps
 * its page between openings. The framed page closes the dialog by firing
 * 'phpbb:frame-dialog-close' on this window (Escape inside an iframe never reaches the
 * dialog); [data-dialog-close] buttons close it too.
 *
 * By default the dialog is modal (backdrop, rest of the page inert, a backdrop click closes).
 * With data-modeless it opens like prosilver's popup window instead: no backdrop, and the page
 * behind stays visible and usable, so the smilies can be watched landing in the textarea.
 * With data-draggable as well, its [data-drag-handle] moves it on devices with a fine pointer
 * (mouse or trackpad) and a viewport of at least 768px; the position is kept until reload.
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
 * Native colour picker beside a hex field (Manage groups » group colour).
 *
 * <input type="color" data-colour-for="group_colour"> opens the browser's own picker and is
 * kept in step with the text field it names, which holds the hex without "#" (core's format)
 * and may be empty ("user default"). A colour input can't be empty, so while the field is
 * blank the picker carries data-empty and main.css draws it as an empty tile instead of
 * black. Replaces prosilver's jQuery web-safe palette (core.js phpbb.registerPalette()).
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
 * Minimal phpbb global.
 *
 * Core scripts loaded via INCLUDEJS -- webpush.js in particular -- expect a global
 * `phpbb` object offering alert(), closeDarkenWrapper(), loadingIndicator() and alertTime. prosilver gets
 * those from assets/javascript/core.js, which requires jQuery. This style is library
 * free, so only the handful of helpers that are actually needed are implemented
 * natively here. Each one is defined only if it does not exist yet, so additionally
 * loading core.js keeps working.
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
		 * Display a modal alert box, like prosilver's phpbb.alert() in core.js.
		 *
		 * Only one alert is shown at a time; a new one replaces the current one. It closes on
		 * the close button, a click on the backdrop, Enter or Escape. The markup is the
		 * #phpbb_alert template in footer.html: a <dialog> opened with showModal(), so the rest
		 * of the page is inert and Tab stays inside the box.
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
		 * Close the current alert after a delay, like prosilver's phpbb.closeDarkenWrapper().
		 * A bar along the bottom of the box runs down over the delay.
		 *
		 * The time limit can be stopped (WCAG 2.2.1): while the pointer is over the box the clock waits,
		 * and starts again from the full delay when the pointer leaves; and once the reader engages with
		 * the alert (a tap or click in it, a key press, focus moving to its close button or a link) it
		 * stays open until they close it. The box's own focus from opening doesn't count: it was set
		 * before this runs, and the listeners below only hear what happens afterwards.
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

			// Safety net for any caller that never fades the indicator out (a request that hangs
			// rather than fails, or an extension calling phpbb.loadingIndicator() itself): after
			// the AJAX timeout plus a margin the scrim goes and "Request timed out." is shown, as
			// prosilver's core.js does. Neptune's own requests abort first (ajaxJson() below), so
			// this only fires for others (thirteenth audit, P2-4).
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
					// "Loading…" stayed in the status region after the request, where a screen reader
					// user browsing to it later still found it (fifteenth audit P3)
					unannounce(indicator.loadingText);
					fadeOutAndRemove(indicator, duration || phpbb.alertTime);
				},
			};
		};
	}
})();

/**
 * Neptune's AJAX actions (mark forums / topics read, poll voting) fetch through ajaxJson(),
 * which aborts the request after AJAX_TIMEOUT. A request that hangs never rejects, so without
 * this the full-screen loading scrim stayed up for good. A timeout is reported with core's
 * TIMEOUT_PROCESSING_REQ ("Request timed out."); other failures keep each action's plain
 * fallback (follow the link, submit the form). AbortSignal.timeout() is not used: Safari only
 * has it from 16.0, and the browserslist still includes Safari 15.4.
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
 * Keep an open panel marked data-dropdown-clamp inside the viewport horizontally.
 * Below lg the toolbars stack and start-align their buttons, so a panel pinned to its
 * button's end edge (topic tools, quick-mod, sort options) can run off the start edge of
 * a phone screen, where nothing can scroll to it. The panel is shifted with an inline
 * transform, so it stays attached to its button vertically and scrolls with it.
 * getBoundingClientRect is physical (left/right), so the same arithmetic covers RTL.
 * Any previous shift is cleared first, so a closed or wide-layout panel sits where the
 * template puts it.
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

	// 1. Colour scheme switch, cycling light -> dark -> auto
	// An explicit choice is stored as 'light' or 'dark'; auto removes the entry, so the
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

	// 2. Generic dropdown controller
	// Registers a trigger/panel pair: toggling, click-outside dismissal, Escape to
	// close, closing when keyboard focus leaves the panel, and closing any sibling dropdown
	// so only one panel is ever open.
	// These are disclosures, not ARIA menus (marc, 2026-10-16; DESIGN.md "Popups"): the
	// trigger carries aria-expanded and aria-controls, the panel is a plain list of links or
	// buttons in normal Tab order. No role="menu"/"menuitem" and no aria-haspopup, which would
	// promise arrow-key navigation these panels don't have.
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

	// Declarative registration, so a template can add a dropdown without editing this file:
	// mark the wrapper with data-dropdown and its two parts with data-dropdown-button
	// and data-dropdown-menu. Everything else (click-outside, Escape, one-open-at-a-time)
	// is shared with the dropdowns registered by id above. Adding data-dropdown-clamp to the
	// panel keeps it on screen below lg (clampDropdown).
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

	// Sort menu trigger (display_options.html): with a "Display topics from previous" filter
	// set, the dot on the button is the only sign of it. Add the chosen period to the name,
	// e.g. "Sort options, 7 days", from the menu's own select (core's sort-days field is "st").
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

	// Current sort column of a sortable table (memberlist_body.html, ucp_attachments.html).
	// Core flips sd only on the current column's link, so the template can't tell which column
	// is current. The sort is read, in order, from:
	// 1. the server-rendered sk/sd selects: the member search form and the UCP Display options
	//    POST their sort, which core reads before the URL, so the URL has no sk after a search.
	//    option[selected] is the markup's selection, not a value the browser restored;
	// 2. the URL (header links and pagination carry sk/sd);
	// 3. the page's default on the table's data-sort-default="key dir".
	// The header link gets data-sort-current and a .c-sort-chevron span (main.css draws the cue)
	// and its <th> aria-sort.
	// An unknown sk (core falls back to its default) marks nothing.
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
				// aria-sort names the whole column, so it is set only for the column's own (last)
				// link. A secondary link sharing the cell (the member list's Rank, beside Username)
				// is marked aria-current instead; aria-sort there said the names were sorted.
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

	// 4. Mobile Hamburger Menu Toggler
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

		// Part of the dropdown set (section 2), so the same contract holds: one panel open at
		// a time (the notifications panel no longer opens over it), a click outside closes it,
		// and so does Tab leaving it. Button and panel aren't in one wrapper (the panel sits
		// below the header bar), so the entry says what counts as inside.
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

	// 5. Web push subscribe bar in the notifications dropdown
	// webpush.js only toggles the `hidden` class on the subscribe/unsubscribe buttons.
	// The dropdown should merely offer subscribing, so the entire bar is hidden as soon
	// as the subscribe button is, i.e. once the user is subscribed. Unsubscribing stays
	// available in the UCP notification settings.
	const webpushBar = document.querySelector('.webpush-subscribe');
	const subscribeButton = document.getElementById('subscribe_webpush');

	if (webpushBar && subscribeButton) {
		const syncWebpushBar = () => {
			const subscribed = subscribeButton.classList.contains('hidden');
			const hadFocus = webpushBar.contains(document.activeElement);
			webpushBar.classList.toggle('hidden', subscribed);
			// Subscribing hides the bar under the keyboard user's focus: put focus back on the bell
			// and say it worked (the unsubscribe switch's name is core's "Subscribed").
			if (subscribed && hadFocus) {
				document.querySelector('[aria-controls="notification-menu"]')?.focus();
				announce(document.getElementById('unsubscribe_webpush')?.getAttribute('aria-label') || '');
			}
		};

		new MutationObserver(syncWebpushBar).observe(subscribeButton, {
			attributes: true,
			attributeFilter: ['class'],
		});

		syncWebpushBar();
	}

	// UCP notification settings: webpush.js swaps `hidden` between the Subscribe and Unsubscribe
	// buttons once the request finishes, which hides the button the keyboard user just pressed,
	// and focus falls to <body>. Move focus to the button now shown and announce the new state.
	const ucpWebpush = document.querySelector('.c-webpush');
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
			if (active === pressed || active === document.body || !active) {
				const shown = pressed === subscribeButton ? unsubscribeButton : subscribeButton;
				shown.focus();
				// After subscribing, say so ("Subscribed" chip). After unsubscribing, focus landing on
				// "Subscribe" already says it, and core has no "unsubscribed" string to add; announcing
				// the button's name as well only repeated it (fifteenth audit P3).
				if (shown === unsubscribeButton) {
					announce(ucpWebpush.querySelector('.c-webpush-on')?.textContent.trim() || '');
				}
			}
			pressed = null;
		};

		// The "Subscribed" chip shows while the Unsubscribe button does. main.css does that with
		// :has(); this class does the same where :has() is missing (before Chrome 105, Firefox 121).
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

		// The test button is disabled while it sends and during its cooldown, and the "Subscribe
		// again" button hides itself once that worked (webpush.js). Park focus on the next useful
		// control, or the fieldset, until the button is back.
		const testButton = document.getElementById('test_webpush');
		keepFocus(testButton, [ucpWebpush]);
		keepFocus(document.getElementById('resubscribe_webpush'), [testButton, ucpWebpush]);
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// 7. Site hero band -> utility bar hand-off
	// The band carries the board identity; the bar repeats it only once the band has
	// scrolled out of view. One class on <body> drives it so the animation stays in CSS.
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

	// 8. Mark forums read without leaving the page
	// prosilver does this through jQuery and ajax.js (data-ajax="mark_forums_read"). This
	// style is library free, so the request and the read-state update are done natively.
	// Without JavaScript the link still works as a plain link to index.php.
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

	// 9. Mark topics read without leaving the page (viewforum)
	// prosilver does this through jQuery and ajax.js (data-ajax="mark_topics_read"). The topic
	// rows carry their read state in the markup (data-read-class, data-read-title and
	// data-read-href, see viewforum_body.html), so no styling is duplicated here.
	// Without JavaScript the link still works as a plain link to viewforum.php.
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

	// 10. Poll voting without leaving the page (viewtopic)
	// prosilver does this through jQuery and ajax.js (data-ajax="vote_poll"). The poll markup
	// carries its state in data attributes (data-results on the form, data-voted and data-most
	// on each option row, see viewtopic_body.html), so the styling stays in the template and
	// only the attributes, widths and numbers are updated here. Without JavaScript, or on any
	// unexpected response, the form is submitted normally.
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

document.addEventListener('DOMContentLoaded', () => {

	// 11. Reveal a hidden post (ignored foe or soft-deleted) in place
	// Without JavaScript the link loads the post with view=show instead.
	// viewtopic: <a class="display_post" data-post-id="12">, post #p12, strip #post_hidden12.
	// Topic/post review (posting_topic_review.html): <a class="display_post" data-reveal="pr12">,
	// post #pr12, strip #post_hidden_pr12. There it keeps a half-written reply on the page.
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
		// Focus first, remove the strip after: removing the focused link first made Orca move
		// its locus to the post silently, so the real focus event that followed announced
		// nothing (Orca + Firefox, 2026-10-15). Now the post's name (its aria-label) is read.
		post.focus({ preventScroll: true });
		post.scrollIntoView({ block: 'nearest', behavior: reducedMotionPref.matches ? 'auto' : 'smooth' });
		// A timer rather than requestAnimationFrame, which doesn't run in a hidden tab
		setTimeout(() => strip?.remove(), 50);
	});
});

document.addEventListener('DOMContentLoaded', () => {

	// 12. "View first unread post" arrived via view=unread: show the post's own URL instead,
	// as prosilver's core.js does, so reloading or sharing keeps pointing at that post.
	const unreadAnchor = document.querySelector('#unread[data-url]');
	if (unreadAnchor && window.history.replaceState) {
		window.history.replaceState(null, document.title, unreadAnchor.dataset.url.replace(/&amp;/g, '&'));
	}
});

document.addEventListener('DOMContentLoaded', () => {

	// 13. Floating back-to-top button (back_to_top.html: viewtopic, PM view, posting and PM compose, search results, help pages)
	// Shown once the reader has scrolled half a screen, at most 400px: about when the header and
	// the page title have gone. A full screen (the first version) felt late on tall windows.
	// Inert while invisible so it is never focused or announced when it can't be seen.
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

	// 11. Settings switched by a <select data-togglable-settings> (UCP avatar type)
	// prosilver does this in core.js (phpbb.toggleSelectSettings). Each <option> names the block
	// it belongs to in data-toggle-setting; only the selected option's block is shown, and the
	// inputs of the hidden blocks are disabled so they are not submitted. Without JavaScript
	// every block stays visible, each with its own <noscript> heading.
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

	// 14. Group colours on dark surfaces
	// Usernames and group names carry the admin's group colour inline (core writes
	// style="color: #AA0000"). On the dark theme a colour picked for a white page can be
	// unreadable, so any that falls below 4.5:1 against slate-800 (the lightest dark surface
	// names sit on) has its OKLCH lightness raised just far enough to reach it. Hue and
	// saturation are kept, so a red stays red instead of turning pink. Names inserted later
	// by script are adjusted as they arrive. The light theme keeps the admin's colour untouched.
	// .forum-mods wraps core's forum-moderator list, whose group links carry an inline colour
	// but no class (functions_display.php get_forum_moderators()). .core-coloured is the same
	// hook for any other core fragment like that, such as PM group recipients
	// (functions_privmsgs.php get_recipient_strings(), printed in the PM folder, the MCP front
	// page and MCP PM reports). PM compose's group list is a run of <option style="color: …">
	// from ucp_pm_compose.php that no wrapper can reach, so #group_list is matched directly;
	// main.css fills its selected options with brand-600 and white text (!important); the group
	// colour returns on deselect.
	// [color] BBCode text in posts, PMs, previews, signatures, forum rules and forum descriptions
	// (.forum-rules, .forum-desc) gets the same treatment
	// (bbcode.html renders it as <span style="color: …">); the editor's swatches are picked
	// for the light theme, and a poster's dark red would vanish on slate in dark mode.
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
 * Behaviour that used to live in <script> blocks inside templates. Each section runs only
 * when its markup is on the page; values that came from Twig arrive as data-* attributes.
 * The one inline script left is the dark-mode check in base.html.twig, which must run in
 * <head> before the first paint.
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
 * Message editor functions, ported from assets/javascript/editor.js, which this style doesn't
 * load. Same global names and signatures, because extensions (and core.js's colour palette)
 * call them: bbstyle(), bbfontstyle(), insert_text(), attachInline(), addquote() and
 * generateQuote(). Each is defined only if nothing else has defined it already.
 *
 * Differences from editor.js: no Internet Explorer branches (storeCaret, initInsertions,
 * document.selection); text goes in through execCommand('insertText') so it stays on the
 * browser's undo stack (setRangeText as fallback); the quoted message's HTML entities are all
 * decoded, not only &lt; &gt; &amp; &nbsp;.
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

	// Replace the selection with text, keeping the edit undoable
	const replaceSelection = (textarea, text, keepKeyboardDown = false) => {
		let done = false;
		// Focusing the textarea raises the on-screen keyboard, which covers the smilies dialog the
		// text came from; on touch an unfocused textarea takes the text without it (no undo step)
		if (!(keepKeyboardDown && textarea.ownerDocument.activeElement !== textarea && window.matchMedia('(pointer: coarse)').matches)) {
			textarea.focus({ preventScroll: true });
			try {
				done = textarea.ownerDocument.execCommand('insertText', false, text);
			} catch {
				done = false;
			}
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
		textarea.setSelectionRange(start, start);
		replaceSelection(textarea, insert, true);
		textarea.setSelectionRange(start + insert.length, end + insert.length);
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
 * Language switch on registration (ucp_agreement.html, ucp_register.html): the Go button beside
 * the language select (<button data-lang-switch-go>) stores the choice in the language cookie and
 * sets change_lang, so core reloads the form in that language and ignores the rest of the
 * submission. <form data-lang-switch="{cookie name}_lang" data-lang-switch-path="/"
 * data-lang-select="{select id}">. Nothing happens on change: reloading as soon as a select
 * changes is a change of context without warning (WCAG 3.2.2, full audit 2026-10-15 P1 10).
 * Without JavaScript Go still works: core switches when the posted lang differs from the board
 * default (ucp_register.php), only without the cookie.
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
 * Tabs: the MCP topic view (display options / split / merge, mcp_topic.html) and the posting
 * page's Options / Attachments / Poll (posting_body.html).
 *
 * <div data-tabs data-active="panel-id" data-tab-on="classes" data-tab-off="classes"
 *      [data-tab-field="show_panel"]> holds tabs marked data-tab="panel-id" (buttons, or links
 * to #panel-id that work as jump links without JavaScript), or prosilver's
 * data-subpanel="panel-id" from extensions. A tab only switches which panel is visible: no
 * scrolling, and in the MCP it must not preselect an action, or "Go" in the display panel would
 * also submit a split/merge. data-tab-field names a form field that receives the active panel
 * id, so the page comes back on the same tab after a submit (posting.php's show_panel).
 * Roving tabindex with arrow keys (flipped for right-to-left), Home and End, as WAI-ARIA tabs.
 * The old data-mcp-tabs root still works.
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
 * Height-limited scroll boxes (data-scroll-focus: MCP post details, the warn page's post) carry
 * tabindex="0" so keyboard users can scroll them, which is right only while they overflow. A
 * short post made an empty Tab stop (fifteenth audit P3), so the box keeps its tabindex only
 * while its content scrolls; without JavaScript it always stays focusable.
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
 * Expand / collapse for height-limited post bodies (mcp_post.html #post_details,
 * posting_topic_review.html #topicreview): <button data-expand-target="id" class="hidden">. The
 * button shows only while the box overflows, re-checked as images load and the box or its
 * contents change size. Its name stays "Expand view": aria-expanded says which state it is in,
 * and a name that also flipped to "Collapse view" read as "Collapse view, expanded".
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
			// Not while an IME is composing: there Escape cancels the candidate, not the dialog
			if (event.key === 'Escape' && !event.isComposing && event.keyCode !== 229) {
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
 * Page jump (pagination.html): the "Jump to page" panel holds a number field and a Go button
 * inside <div data-page-jump data-per-page data-base-url data-start-name data-total-pages>.
 * Go, or Enter in the field, loads that page; prosilver's pageJump() did the same with jQuery.
 * Enter is always caught (and skipped while an IME is composing), because the pager can sit
 * inside a form (the PM folder view), which Enter would otherwise submit. Opening the panel
 * moves focus into the field.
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
	 * An empty or out-of-range number used to just refocus the field and say nothing. Now it says what
	 * is wanted, with the valid range, in the board's language (core's JUMP_PAGE instruction, from
	 * data-l-hint), and marks the field invalid.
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
 * Profile fields: describe an input by the text and error next to it, and mark it required.
 * Core prints a profile field's input as a ready-made HTML string ({{ profile_fields.FIELD }}), so
 * the template cannot put attributes on it. The template marks the explain text and the error box
 * with data-describes="field id" (and an id of their own), and the <label for> of a required field
 * with data-required; an error box also marks the input invalid. A child style that leaves the
 * markers out loses only these attributes.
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
