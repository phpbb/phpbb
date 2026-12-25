/**
 * Emoji picker for the message editor (posting_editor.html): a toolbar button opens a native
 * popover="auto", under the button from sm up and a bottom sheet below. The emoji list is loaded
 * on first use from theme/<language>/emoji.json (so a language pack ships its own file), falling
 * back to theme/en/emoji.json.
 *
 * Data file rows: [emoji, label, keywords "a|b|c", group index, skins?]
 * skins is 1 when each tone is the emoji (without U+FE0F) followed by the modifier,
 * otherwise an array of the five toned sequences.
 *
 * Recently used emoji and the chosen skin tone are kept in localStorage.
 */
(() => {
	'use strict';

	const picker = document.getElementById('emoji-picker');
	const button = document.getElementById('emoji-button');

	if (!picker || !button || !('popover' in HTMLElement.prototype)) {
		return;
	}

	const search = picker.querySelector('.c-emoji-search');
	const scroller = picker.querySelector('.c-emoji-scroll');
	const foot = picker.querySelector('.c-emoji-foot');
	const status = picker.querySelector('[data-emoji-status]');
	let statusTimer = null;
	const toneButton = picker.querySelector('.c-emoji-tone');
	const catButtons = [...picker.querySelectorAll('.c-emoji-cats [data-group]')];
	const phone = window.matchMedia('(max-width: 639px)');
	const coarse = window.matchMedia('(pointer: coarse)');

	const TONES = ['', '\u{1F3FB}', '\u{1F3FC}', '\u{1F3FD}', '\u{1F3FE}', '\u{1F3FF}'];
	const TONE_HAND = '\u{1F44B}';
	const STORE_KEY = 'phpbb_emoji';
	const MAX_RECENT = 24;
	const MAX_RESULTS = 240;

	const labels = {};
	catButtons.forEach(b => {
		labels[b.dataset.group] = b.getAttribute('aria-label');
	});

	let emoji = null;
	let byChar = new Map();
	let loading = null;
	let rendered = false;

	const stored = (() => {
		try {
			return JSON.parse(localStorage.getItem(STORE_KEY)) || {};
		} catch {
			return {};
		}
	})();
	let tone = Number.isInteger(stored.tone) && stored.tone >= 0 && stored.tone < TONES.length ? stored.tone : 0;
	let recent = Array.isArray(stored.recent) ? stored.recent.filter(c => typeof c === 'string').slice(0, MAX_RECENT) : [];

	const save = () => {
		try {
			localStorage.setItem(STORE_KEY, JSON.stringify({ tone, recent }));
		} catch {
			// Private mode or storage disabled: the picker still works, it just forgets.
		}
	};

	// The language of the emoji names when it differs from the page's (the English fallback file),
	// so screen readers use the right voice (WCAG 3.1.2). Empty when they match.
	let nameLang = '';

	const escapeHtml = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#39;' }[c]));

	// Show the button only now that the picker can work.
	button.classList.remove('hidden');
	button.classList.add('flex');

	/**
	 * Load the data file for the board language, falling back to English.
	 */
	const load = () => {
		if (loading) {
			return loading;
		}

		const base = picker.dataset.src;
		const version = picker.dataset.version ? '?assets_version=' + encodeURIComponent(picker.dataset.version) : '';
		const dir = picker.dataset.langDir || 'en';
		const files = dir === 'en' ? ['en'] : [dir, 'en'];

		// Aborted after 60s like the style's other requests, so a hanging request shows the error
		const timeout = new AbortController();
		const timer = setTimeout(() => timeout.abort(), 60000);

		const tryFile = i => fetch(base + files[i] + '/emoji.json' + version, { signal: timeout.signal })
			.then(r => {
				if (!r.ok) {
					throw new Error(r.status);
				}
				nameLang = files[i] === 'en' && !/^en([_-]|$)/i.test(dir) ? 'en' : '';
				return r.json();
			})
			.catch(err => {
				if (i + 1 < files.length && !timeout.signal.aborted) {
					return tryFile(i + 1);
				}
				throw err;
			});

		loading = tryFile(0).then(data => {
			clearTimeout(timer);
			emoji = data.emoji.map(([ch, label, kw, g, skins]) => ({
				ch,
				label,
				group: data.groups[g],
				search: (label + '|' + kw).toLowerCase(),
				skins: skins || null,
			}));
			byChar = new Map(emoji.map(e => [e.ch, e]));
			recent = recent.filter(c => byChar.has(c));
		}).catch(() => {
			clearTimeout(timer);
			loading = null;
			scroller.innerHTML = '<p class="c-emoji-empty">' + escapeHtml(picker.dataset.lError) + '</p>';
			// The message is drawn in the grid; the status region makes screen readers hear it too
			// Emptied first, so the same message is read again on a second failure
			if (status) {
				clearTimeout(statusTimer);
				status.textContent = '';
				statusTimer = setTimeout(() => {
					status.textContent = picker.dataset.lError || '';
				}, 150);
			}
			throw new Error('emoji data');
		});

		return loading;
	};

	const variant = e => {
		if (!tone || !e.skins) {
			return e.ch;
		}
		return e.skins === 1 ? e.ch.replace(/️/g, '') + TONES[tone] : e.skins[tone - 1];
	};

	// The grid is one Tab stop (roving tabindex): every emoji is tabindex -1 except the one
	// last focused, and the arrow keys below move between them.
	const cell = e => '<button type="button" class="c-emoji" tabindex="-1" data-ch="' + escapeHtml(e.ch) + '" aria-label="' + escapeHtml(e.label) + '"' + (nameLang ? ' lang="' + nameLang + '"' : '') + '>' + variant(e) + '</button>';

	const section = (id, label, list) => '<section class="c-emoji-section" data-group="' + id + '">'
		+ '<h3 class="c-emoji-heading" id="emoji-h-' + id + '">' + escapeHtml(label) + '</h3>'
		+ '<div class="c-emoji-grid" role="group" aria-labelledby="emoji-h-' + id + '">' + list.map(cell).join('') + '</div>'
		+ '</section>';

	const setRover = (btn) => {
		scroller.querySelectorAll('.c-emoji[tabindex="0"]').forEach(b => b.setAttribute('tabindex', '-1'));
		btn.setAttribute('tabindex', '0');
	};
	const resetRover = () => {
		const first = scroller.querySelector('.c-emoji');
		if (first && !scroller.querySelector('.c-emoji[tabindex="0"]')) {
			first.setAttribute('tabindex', '0');
		}
	};

	const recentList = () => recent.map(c => byChar.get(c)).filter(Boolean);

	/**
	 * Render either the category view or the search results.
	 */
	const render = () => {
		if (!emoji) {
			return;
		}

		const query = search.value.trim().toLowerCase();
		let html = '';

		if (query) {
			const words = query.split(/\s+/);
			const hits = [];

			for (const e of emoji) {
				if (!words.every(w => e.search.includes(w))) {
					continue;
				}
				const label = e.search.slice(0, e.search.indexOf('|'));
				const score = label.startsWith(query) ? 0 : (' ' + label).includes(' ' + words[0]) ? 1 : ('|' + e.search).includes('|' + words[0]) ? 2 : 3;
				hits.push([score, e]);
			}

			hits.sort((a, b) => a[0] - b[0]);
			const list = hits.slice(0, MAX_RESULTS).map(h => h[1]);

			html = list.length
				? section('results', picker.dataset.lResults, list)
				: '<p class="c-emoji-empty">' + escapeHtml(picker.dataset.lNoResults) + '</p>';
			picker.classList.add('is-searching');
			showInfo(list[0] || null);
			announceResults(list.length);
		} else {
			const r = recentList();

			if (r.length) {
				html += section('recent', labels.recent, r);
			}

			const groups = {};
			emoji.forEach(e => (groups[e.group] = groups[e.group] || []).push(e));
			catButtons.forEach(b => {
				const id = b.dataset.group;
				if (id !== 'recent' && groups[id]) {
					html += section(id, labels[id] || id, groups[id]);
				}
			});

			picker.classList.remove('is-searching');
			showInfo(null);
			announceResults(null);
		}

		scroller.innerHTML = html;
		resetRover();
		scroller.scrollTop = 0;
		rendered = true;
		catButtons.find(b => b.dataset.group === 'recent').hidden = !recent.length;
		markCategory();
	};

	/**
	 * Refresh only the recently used row, so the scroll position stays put after a pick.
	 */
	const renderRecent = () => {
		if (search.value.trim()) {
			return;
		}

		const existing = scroller.querySelector('.c-emoji-section[data-group="recent"]');
		const r = recentList();

		if (existing) {
			const before = existing.offsetHeight;
			existing.querySelector('.c-emoji-grid').innerHTML = r.map(cell).join('');
			resetRover();
			// Keep what is under the pointer in place when the recent row grows.
			if (scroller.scrollTop > 0) {
				scroller.scrollTop += existing.offsetHeight - before;
			}
		} else if (r.length) {
			const st = scroller.scrollTop;
			render();
			scroller.scrollTop = st + (scroller.querySelector('.c-emoji-section')?.offsetHeight || 0);
		}
	};

	/**
	 * Search status for screen readers, once typing pauses: "Search results: 12" or "No emoji
	 * found.". Cleared when the search is emptied. The visual foot is aria-hidden.
	 */
	const announceResults = count => {
		clearTimeout(statusTimer);
		if (!status) {
			return;
		}
		if (count === null) {
			status.textContent = '';
			return;
		}
		// Emptied first: a count that stays the same ("Search results: 12" for "ha", then for "hat")
		// would otherwise not change the region and nothing would be read
		status.textContent = '';
		statusTimer = setTimeout(() => {
			// "Search results: 12", with the board language's colon (no hard-coded brackets)
			status.textContent = count ? picker.dataset.lResults + (picker.dataset.lColon || ':') + ' ' + count : picker.dataset.lNoResults;
		}, 600);
	};

	const showInfo = e => {
		foot.innerHTML = e
			? '<span class="c-emoji-foot-glyph" aria-hidden="true">' + variant(e) + '</span><span class="truncate">' + escapeHtml(e.label) + '</span>'
			: '';
	};

	const markCategory = () => {
		// Not laid out (render() runs from beforetoggle, while the popover is still display:none):
		// every offsetTop is 0, which would make the last section current. The toggle handler marks it.
		if (!scroller.clientHeight) {
			return;
		}
		const sections = scroller.querySelectorAll('.c-emoji-section[data-group]');
		const top = scroller.scrollTop + 8;
		let current = sections[0]?.dataset.group;

		sections.forEach(s => {
			if (s.offsetTop - scroller.offsetTop <= top) {
				current = s.dataset.group;
			}
		});
		// Scrolled to the end: the last section is current even if its heading never reached the top.
		if (sections.length && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 2 && scroller.scrollTop > 0) {
			current = sections[sections.length - 1].dataset.group;
		}
		// Write only what changed: the scroll handler runs every frame while scrolling.
		catButtons.forEach(b => {
			const state = b.dataset.group === current ? 'true' : 'false';
			if (b.getAttribute('aria-current') !== state) {
				b.setAttribute('aria-current', state);
			}
		});
	};

	// At most once per frame: scroll events can fire several times per frame, and each
	// markCategory() reads every section's offsetTop.
	let categoryFrame = 0;
	const onScrollCategory = () => {
		if (!categoryFrame) {
			categoryFrame = requestAnimationFrame(() => {
				categoryFrame = 0;
				markCategory();
			});
		}
	};

	/**
	 * Insert at the caret of the editor textarea. execCommand keeps the insert on the
	 * browser's undo stack; setRangeText is the fallback.
	 */
	const textarea = () => {
		const form = document.forms[window.form_name || 'postform'];
		return (form && form.elements[window.text_name || 'message']) || picker.closest('form')?.querySelector('textarea') || document.querySelector('textarea[name="message"], textarea[name="signature"]');
	};

	const insert = text => {
		const ta = textarea();
		if (!ta) {
			return;
		}

		let done = false;
		// The picker stays open on a tablet: focusing the textarea would raise the on-screen
		// keyboard for a moment on every pick, so on touch the text goes in without focus
		if (!(coarse.matches && document.activeElement !== ta)) {
			ta.focus({ preventScroll: true });
			try {
				done = document.execCommand('insertText', false, text);
			} catch {
				done = false;
			}
		}
		if (!done) {
			// WebKit focuses a field when its selection is set, unless the field is disabled
			const { disabled } = ta;
			ta.disabled = disabled || document.activeElement !== ta;
			if (document.activeElement !== ta) {
				// Chrome's selection stays in the field after it lost the focus, and the new text
				// would send the caret to the start
				document.getSelection()?.removeAllRanges();
			}
			ta.setRangeText(text, ta.selectionStart, ta.selectionEnd, 'end');
			ta.disabled = disabled;
			ta.dispatchEvent(new Event('input', { bubbles: true }));
		}
	};

	const pick = btn => {
		const e = byChar.get(btn.dataset.ch);
		if (!e) {
			return;
		}

		insert(variant(e));
		recent = [e.ch, ...recent.filter(c => c !== e.ch)].slice(0, MAX_RECENT);
		save();

		// On a phone the sheet covers the text, so close it. Elsewhere it stays open for
		// the next pick and focus comes back to the picker.
		if (phone.matches) {
			picker.hidePopover();
			return;
		}

		// The first pick builds the Recent row at the top and re-renders everything, so the button
		// is gone: focus goes back to the same emoji in the section it was picked from, not to its
		// new copy in Recent (that would also move the keyboard user to the top of the grid)
		const fromRecent = !!btn.closest('.c-emoji-section[data-group="recent"]');
		renderRecent();
		catButtons.find(b => b.dataset.group === 'recent').hidden = !recent.length;
		const again = scroller.querySelector((fromRecent ? '' : '.c-emoji-section:not([data-group="recent"]) ') + '.c-emoji[data-ch="' + CSS.escape(e.ch) + '"]');
		(btn.isConnected ? btn : again || search).focus({ preventScroll: true });
	};

	/**
	 * Place the popover under the toolbar button, aligned to its end edge, or above it
	 * when there is no room below. Below sm the CSS bottom sheet takes over.
	 */
	const position = () => {
		scroller.style.height = '';

		if (phone.matches) {
			picker.style.top = '';
			picker.style.left = '';
			return;
		}

		const r = button.getBoundingClientRect();
		const w = picker.offsetWidth;
		let h = picker.offsetHeight;
		const rtl = getComputedStyle(button).direction === 'rtl';
		const gap = 6;
		const margin = 8;
		const below = window.innerHeight - r.bottom - gap - margin;
		const above = r.top - gap - margin;
		let placeAbove = false;

		if (h > below) {
			if (h <= above) {
				placeAbove = true;
			} else {
				// Fits on neither side: take the roomier one and shorten the emoji list.
				placeAbove = above > below;
				const room = placeAbove ? above : below;
				scroller.style.height = Math.max(160, scroller.clientHeight - (h - room)) + 'px';
				h = picker.offsetHeight;
			}
		}

		const top = placeAbove ? r.top - gap - h : r.bottom + gap;
		let left = rtl ? r.left : r.right - w;
		left = Math.max(margin, Math.min(left, window.innerWidth - w - margin));

		picker.style.top = Math.max(margin, top) + 'px';
		picker.style.left = left + 'px';
	};

	let frame = 0;
	const reposition = ev => {
		// The emoji list scrolling inside the picker is not a reason to move it.
		if (ev && ev.type === 'scroll' && picker.contains(ev.target)) {
			return;
		}
		cancelAnimationFrame(frame);
		frame = requestAnimationFrame(position);
	};

	const updateToneButton = () => {
		toneButton.textContent = TONE_HAND + TONES[tone];
	};

	// Events

	button.addEventListener('pointerenter', () => load().catch(() => {}), { once: true });
	button.addEventListener('focus', () => load().catch(() => {}), { once: true });

	picker.addEventListener('beforetoggle', ev => {
		if (ev.newState !== 'open') {
			return;
		}
		if (!rendered) {
			load().then(() => {
				render();
				position();
			}).catch(() => {});
		}
	});

	picker.addEventListener('toggle', ev => {
		const open = ev.newState === 'open';
		button.setAttribute('aria-expanded', open ? 'true' : 'false');

		if (open) {
			position();
			markCategory();
			window.addEventListener('resize', reposition);
			window.addEventListener('scroll', reposition, true);
			// On touch screens focusing the search would open the keyboard over the sheet.
			if (coarse.matches) {
				picker.focus({ preventScroll: true });
			} else {
				search.focus({ preventScroll: true });
			}
		} else {
			clearDrag();
			window.removeEventListener('resize', reposition);
			window.removeEventListener('scroll', reposition, true);
			if (search.value) {
				search.value = '';
				render();
			}
			if (picker.contains(document.activeElement) || document.activeElement === document.body) {
				button.focus({ preventScroll: true });
			}
		}
	});

	search.addEventListener('input', render);

	search.addEventListener('keydown', ev => {
		// While an IME is composing (Japanese, Chinese, Korean…), Enter confirms the candidate
		// and the arrows move through the candidate list: neither is meant for the picker.
		// keyCode 229 covers Safari, which fires the confirming keydown after compositionend.
		if (ev.isComposing || ev.keyCode === 229) {
			return;
		}
		const first = scroller.querySelector('.c-emoji');
		if (ev.key === 'ArrowDown' && first) {
			ev.preventDefault();
			first.focus();
		} else if (ev.key === 'Escape' && picker.matches(':popover-open')) {
			// WebKit keeps Escape in a text field to itself, so the popover would stay open
			ev.preventDefault();
			picker.hidePopover();
		} else if (ev.key === 'Enter') {
			ev.preventDefault();
			if (first) {
				pick(first);
			}
		}
	});

	scroller.addEventListener('click', ev => {
		const btn = ev.target.closest('.c-emoji');
		if (btn) {
			pick(btn);
		}
	});

	const infoFrom = ev => {
		const btn = ev.target.closest('.c-emoji');
		if (btn) {
			showInfo(byChar.get(btn.dataset.ch));
		}
	};
	scroller.addEventListener('pointerover', infoFrom);
	scroller.addEventListener('focusin', infoFrom);
	scroller.addEventListener('focusin', ev => {
		const btn = ev.target.closest('.c-emoji');
		if (btn) {
			setRover(btn);
		}
	});
	scroller.addEventListener('scroll', onScrollCategory, { passive: true });

	// Arrow keys move through the grid; up from the first row goes back to the search.
	scroller.addEventListener('keydown', ev => {
		const btn = ev.target.closest('.c-emoji');
		if (!btn || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(ev.key)) {
			return;
		}

		const all = [...scroller.querySelectorAll('.c-emoji')];
		const grid = btn.parentElement;
		const cells = [...grid.children];
		const index = cells.indexOf(btn);
		const cols = Math.max(1, Math.round(grid.clientWidth / btn.offsetWidth));
		const rtl = getComputedStyle(scroller).direction === 'rtl';
		let target = null;

		switch (ev.key) {
			case 'ArrowRight':
				target = all[all.indexOf(btn) + (rtl ? -1 : 1)];
				break;
			case 'ArrowLeft':
				target = all[all.indexOf(btn) + (rtl ? 1 : -1)];
				break;
			case 'Home':
				target = all[0];
				break;
			case 'End':
				target = all[all.length - 1];
				break;
			case 'ArrowDown': {
				// A shorter last row may have nothing right below: go to its end
				target = cells[index + cols] || (Math.floor(index / cols) < Math.floor((cells.length - 1) / cols) ? cells[cells.length - 1] : null);
				if (!target) {
					const next = grid.closest('.c-emoji-section').nextElementSibling?.querySelectorAll('.c-emoji');
					if (next && next.length) {
						target = next[Math.min(index % cols, next.length - 1)];
					}
				}
				break;
			}
			case 'ArrowUp': {
				target = cells[index - cols];
				if (!target) {
					const prev = grid.closest('.c-emoji-section').previousElementSibling?.querySelectorAll('.c-emoji');
					if (prev && prev.length) {
						const lastRow = Math.floor((prev.length - 1) / cols) * cols;
						target = prev[Math.min(lastRow + (index % cols), prev.length - 1)];
					} else {
						target = search;
					}
				}
				break;
			}
		}

		if (target) {
			ev.preventDefault();
			target.focus({ preventScroll: true });
			target.scrollIntoView({ block: 'nearest' });
		}
	});

	catButtons.forEach(b => b.addEventListener('click', () => {
		if (search.value) {
			search.value = '';
			render();
		}
		const s = scroller.querySelector('.c-emoji-section[data-group="' + b.dataset.group + '"]');
		if (s) {
			scroller.scrollTop = s.offsetTop - scroller.offsetTop;
		}
		// Mark the clicked category now; a short last section may never reach the top.
		catButtons.forEach(c => c.setAttribute('aria-current', c === b ? 'true' : 'false'));
	}));

	toneButton.addEventListener('click', () => {
		tone = (tone + 1) % TONES.length;
		save();
		updateToneButton();
		const st = scroller.scrollTop;
		render();
		scroller.scrollTop = st;
	});

	/*
	 * Swipe to close (phone sheet only). The handle strip follows the finger down; released
	 * past 30% of the sheet's height, or after a quick downward flick, the sheet closes,
	 * otherwise it springs back. Tapping outside and Escape still close it, so the handle is
	 * a shortcut and stays aria-hidden.
	 */
	const handle = picker.querySelector('.c-emoji-handle');
	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	let drag = null;

	const clearDrag = () => {
		picker.style.transform = '';
		picker.style.transition = '';
		drag = null;
	};

	if (handle) {
		handle.addEventListener('pointerdown', ev => {
			if (!phone.matches || !picker.matches(':popover-open') || ev.button > 0) {
				return;
			}
			drag = { id: ev.pointerId, y0: ev.clientY, y: ev.clientY, t: ev.timeStamp, v: 0 };
			handle.setPointerCapture(ev.pointerId);
			picker.style.transition = 'none';
		});

		handle.addEventListener('pointermove', ev => {
			if (!drag || ev.pointerId !== drag.id) {
				return;
			}
			const dt = ev.timeStamp - drag.t;
			if (dt > 0) {
				drag.v = (ev.clientY - drag.y) / dt;
			}
			drag.y = ev.clientY;
			drag.t = ev.timeStamp;
			picker.style.transform = 'translateY(' + Math.max(0, ev.clientY - drag.y0) + 'px)';
		});

		const endDrag = ev => {
			if (!drag || ev.pointerId !== drag.id) {
				return;
			}
			const dy = Math.max(0, ev.clientY - drag.y0);
			// A flick counts only if the finger was still moving when it lifted: the last move's
			// speed is stale once it rested for 100ms, and a slow drag then a pause closed the sheet
			const flick = drag.v > 0.5 && ev.timeStamp - drag.t < 100;
			const close = ev.type === 'pointerup' && (dy > picker.offsetHeight * 0.3 || (dy > 24 && flick));
			drag = null;
			if (close) {
				picker.hidePopover();
				return;
			}
			if (reduceMotion.matches) {
				clearDrag();
				return;
			}
			picker.style.transition = 'transform 0.18s ease-out';
			picker.style.transform = '';
			picker.addEventListener('transitionend', () => {
				if (!drag) {
					picker.style.transition = '';
				}
			}, { once: true });
		};

		handle.addEventListener('pointerup', endDrag);
		handle.addEventListener('pointercancel', endDrag);
	}

	phone.addEventListener('change', () => {
		if (picker.matches(':popover-open')) {
			position();
		}
	});

	updateToneButton();
})();
