/**
 * @mentions in the message editor (posting_editor.html).
 *
 * The vanilla counterpart of assets/javascript/mentions.js, which needs jQuery and core.js
 * (neither is loaded by this style). Same behaviour and the same server side:
 * - typing "@" opens a suggestion list from the mention controller (U_MENTION_URL), queried
 *   with the posting form's form tokens and the forum/topic id; replies are cached per
 *   query prefix, and names are ranked as in core (exact match first, then priority);
 * - choosing a name inserts [mention user_id=…]name[/mention] (group_id= for groups).
 * Unlike core, names are decoded once on arrival (phpBB stores them HTML-escaped, so "Tom &amp;
 * Jerry" showed literally and was inserted escaped, then escaped again on submit), and lookups
 * are debounced (200ms) with the request in flight aborted, so answers can't arrive out of order.
 * The list itself is drawn by Tribute (assets/javascript/tribute.min.js), with the item markup
 * cloned from <template>s in mentions_templates.html and styled in main.css ("Mentions").
 *
 * Wiring: the textarea carries data-mention-url, data-mention-names-limit, data-forum-id,
 * data-topic-id and data-user-id.
 */
(() => {
	'use strict';

	const textarea = document.querySelector('textarea[data-mention-url]');
	if (!textarea || typeof window.Tribute !== 'function' || !textarea.form) {
		return;
	}

	const form = textarea.form;
	const mentionUrl = textarea.dataset.mentionUrl;
	const namesLimit = Number.parseInt(textarea.dataset.mentionNamesLimit, 10) || 10;
	const forumId = textarea.dataset.forumId || 0;
	const topicId = textarea.dataset.topicId || 0;
	const userId = String(textarea.dataset.userId || '');

	const cachedNames = {};
	const cachedAll = {};
	const DEBOUNCE_MS = 200;
	/** A lookup that has had no answer after this long counts as failed, instead of leaving the list empty */
	const FETCH_TIMEOUT_MS = 10000;
	let debounceTimer = 0;
	let pending = null;
	/** Why the last lookup produced nothing: 'error', 'timeout', or null (it answered, so "no match" is true) */
	let failure = null;

	/** Decode the HTML entities the server sends in names ("&amp;" → "&"), as text, never as markup */
	const decoder = document.createElement('textarea');
	const decode = (value) => {
		decoder.innerHTML = String(value ?? '');
		return decoder.value;
	};

	const template = (id) => document.querySelector(`template[data-id="${id}"]`);
	const cloneTemplate = (id) => template(id)?.content.firstElementChild?.cloneNode(true) ?? null;

	/**
	 * The avatar element: an <img> built from the avatar's own fields (src, title, width, height), or
	 * the default person / group icon. The avatar's ready-made `html` is deliberately not used: it is
	 * markup from the server (or an avatar extension), and nothing here needs to parse it.
	 */
	const avatarNode = (avatar, type) => {
		if (!avatar?.src) {
			return cloneTemplate(type === 'g' ? 'mention-default-avatar-group' : 'mention-default-avatar');
		}

		const img = document.createElement('img');
		img.className = 'avatar mention-media-avatar';
		img.src = avatar.src;
		img.alt = avatar.title || '';
		const width = Number.parseInt(avatar.width, 10);
		const height = Number.parseInt(avatar.height, 10);
		if (width > 0) {
			img.width = width;
		}
		if (height > 0) {
			img.height = height;
		}

		return img;
	};

	/** One list item: avatar, name and rank, from the mention-item template */
	const menuItemTemplate = (item) => {
		const node = cloneTemplate('mention-item');
		if (!node) {
			// No template to fill (a child style or extension that dropped it). Tribute sets the returned
			// string as innerHTML, and the name was decoded from the server's escaped form, so it can hold
			// markup: return it escaped, as text.
			const text = document.createElement('span');
			text.textContent = item.name;
			return text.innerHTML;
		}

		const avatar = avatarNode(item.avatar, item.type);
		node.querySelector('[data-mention-media]').replaceChildren(...(avatar ? [avatar] : []));
		node.querySelector('[data-mention-name]').textContent = item.name;
		const rank = node.querySelector('[data-mention-rank]');
		if (item.rank) {
			rank.textContent = item.rank;
		} else {
			rank.remove();
		}

		return node.outerHTML;
	};

	const isMatch = (query, item) => String(item.name).toLowerCase().startsWith(query.toLowerCase());

	/** Longest cached query that the current query starts with ('' if none, null if no cache) */
	const cachedKeyword = (query) => {
		if (!Object.keys(cachedNames).length) {
			return null;
		}

		for (let i = query.length; i > 0; i--) {
			if (cachedNames[query.slice(0, i)]) {
				return query.slice(0, i);
			}
		}

		return '';
	};

	/**
	 * Rank the names for the query, as core does: drop non-matches and the current user,
	 * add up priorities per user/group across sources, normalise them per type, sort, and put
	 * exact matches first.
	 */
	const itemFilter = (query, items) => {
		const highest = { u: 1, g: 1 };
		const unsorted = { u: {}, g: {} };
		const exact = [];

		items.filter((item) => isMatch(query, item)).forEach((item) => {
			if (!unsorted[item.type]) {
				return;
			}
			if (item.type === 'u' && String(item.id) === userId) {
				return;
			}
			if (item.name === query) {
				exact.push(item);
				return;
			}
			const known = unsorted[item.type][item.id];
			if (!known) {
				unsorted[item.type][item.id] = { ...item, priority: Number.parseFloat(item.priority) || 0 };
				return;
			}
			known.priority += Number.parseFloat(item.priority) || 0;
			highest[item.type] = Math.max(highest[item.type], known.priority);
		});

		const results = [];
		['u', 'g'].forEach((type) => {
			Object.values(unsorted[type]).forEach((item) => {
				results.push({ ...item, priority: item.priority / highest[type] });
			});
		});
		results.sort((a, b) => b.priority - a.priority);

		return [...exact, ...results];
	};

	const formField = (name) => form.querySelector(`input[name="${name}"]`);

	/**
	 * Ask the server for names (or answer from the cache). Tribute calls this on every
	 * keystroke (and on arrow keys); only the latest query is answered. A cached answer comes
	 * back at once; otherwise the request waits 200ms of quiet, and a newer query cancels both
	 * the wait and a request already in flight, whose callback then never runs.
	 */
	const remoteFilter = (query, callback) => {
		clearTimeout(debounceTimer);
		pending?.abort();
		pending = null;
		failure = null;

		const keyword = cachedKeyword(query);
		const cached = keyword === null ? null : cachedNames[keyword];
		if (cached && (cached.filter((item) => isMatch(query, item)).length >= namesLimit || cachedAll[keyword])) {
			callback(cached);
			return;
		}

		debounceTimer = setTimeout(() => fetchNames(query, callback), DEBOUNCE_MS);
	};

	const fetchNames = (query, callback) => {
		const controller = new AbortController();
		pending = controller;
		// A newer query aborts this request too; only the timer sets timedOut, which tells the two apart
		let timedOut = false;
		const timer = setTimeout(() => {
			timedOut = true;
			controller.abort();
		}, FETCH_TIMEOUT_MS);

		const body = new URLSearchParams({
			keyword: query,
			topic_id: topicId,
			forum_id: forumId,
			_referer: location.href,
			creation_time: formField('creation_time')?.value ?? '',
			form_token: formField('form_token')?.value ?? '',
		});

		fetch(mentionUrl, {
			method: 'POST',
			body,
			signal: controller.signal,
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
		})
			.then((response) => {
				if (!response.ok || !(response.headers.get('Content-Type') || '').includes('json')) {
					throw new Error(`Mentions: request failed (${response.status})`);
				}
				return response.json();
			})
			.then((data) => {
				// The controller hands out fresh form tokens; keep the posting form valid
				const tokens = data.form_tokens || {};
				if (tokens.form_token && formField('form_token')) {
					formField('form_token').value = tokens.form_token;
				}
				if (tokens.creation_time && formField('creation_time')) {
					formField('creation_time').value = tokens.creation_time;
				}

				cachedNames[query] = (data.names || []).map((item) => ({ ...item, name: decode(item.name), rank: item.rank ? decode(item.rank) : item.rank }));
				cachedAll[query] = Boolean(data.all);
				if (!controller.signal.aborted) {
					failure = null;
					callback(cachedNames[query]);
				}
			})
			.catch((error) => {
				// A newer query took over; its own request answers Tribute
				if (controller.signal.aborted && !timedOut) {
					return;
				}
				console.error(error);
				// Say so: an empty list for a failed request would read as "no one has that name"
				failure = timedOut ? 'timeout' : 'error';
				callback([]);
			})
			.finally(() => {
				clearTimeout(timer);
				if (pending === controller) {
					pending = null;
				}
			});
	};

	const tribute = new window.Tribute({
		trigger: '@',
		allowSpaces: true,
		containerClass: 'mention-container',
		selectClass: 'is-active',
		itemClass: 'mention-item',
		menuItemLimit: namesLimit,
		menuItemTemplate,
		noMatchTemplate: () => (failure && template(`mention-${failure}`)?.innerHTML) || template('mention-no-match')?.innerHTML || '',
		selectTemplate: (item) => `[mention ${item.type === 'g' ? 'group_id' : 'user_id'}=${item.id}]${item.name}[/mention]`,
		values: (text, callback) => remoteFilter(text, callback),
		lookup: (item) => (Object.prototype.hasOwnProperty.call(item, 'name') ? item.name : ''),
	});

	tribute.search.filter = itemFilter;
	/*
	 * Tribute scrolls the window (up to 100px) when the list would end below the viewport,
	 * before its own check flips the list above the caret; with the textarea near the bottom
	 * of the window, typing "@" jumped the page (marc, 2026-10-15). The flip alone keeps the
	 * list in view, so the scroll is switched off.
	 */
	if (tribute.range) {
		tribute.range.scrollIntoView = () => {};
	}
	tribute.attach(textarea);

	/*
	 * Screen reader semantics (WCAG 4.1.2). Tribute writes no ARIA at all, so the list was a
	 * bare <ul> and the highlighted name was never announced.
	 * - The textarea keeps its textbox role: ARIA in HTML allows no combobox role on a
	 *   <textarea>, and aria-expanded isn't valid on a textbox. A textbox can still point at its
	 *   suggestions with aria-autocomplete, aria-controls and aria-activedescendant, which is
	 *   what makes screen readers read the highlighted name as it changes.
	 * - The list becomes a listbox and each row an option, with ids for aria-activedescendant.
	 * Tribute re-renders the rows on every keystroke and moves .is-active on arrow keys and
	 * mouse moves without an event, so a MutationObserver on the menu keeps this in step.
	 */
	const listId = `${textarea.id || 'message'}-mention-list`;
	let observer = null;
	// The text of the "no match" / error row last spoken, so it is said once, not per keystroke
	let statusSpoken = '';

	textarea.setAttribute('aria-autocomplete', 'list');

	const syncList = () => {
		const list = tribute.menu?.querySelector('ul');
		if (!list) {
			return;
		}

		list.id = listId;
		list.setAttribute('role', 'listbox');

		/*
		 * The "no match" and "lookup failed" rows are never the active descendant, so a screen
		 * reader would not read them: say them through the announcer (theme.js) when they
		 * appear or change, and again after the list has shown names or been closed.
		 */
		const status = list.querySelector(':scope > li:not(.mention-item)')?.textContent.trim() || '';
		if (status !== statusSpoken) {
			statusSpoken = status;
			if (status) {
				announce(status);
			}
		}

		let active = null;
		list.querySelectorAll(':scope > li').forEach((li, index) => {
			const selected = li.classList.contains('is-active');
			li.id = `${listId}-${index}`;
			li.setAttribute('role', 'option');
			li.setAttribute('aria-selected', String(selected));
			// The "no match" row is not a choice
			if (!li.classList.contains('mention-item')) {
				li.setAttribute('aria-disabled', 'true');
			}
			if (selected) {
				active = li;
			}
		});

		if (active && tribute.isActive) {
			textarea.setAttribute('aria-activedescendant', active.id);
		} else {
			textarea.removeAttribute('aria-activedescendant');
		}
	};

	/*
	 * Escape, Enter and Tab close the list. Firefox reports the list's removal from the
	 * accessibility tree before the focus moving back to the textarea, even when
	 * aria-activedescendant is cleared first, because it sends both in the same frame. Orca
	 * then moved on to the next object (the Smilies heading in the <aside>) and said "leaving
	 * complementary content" on the way back (Orca + Firefox, 2026-10-15). So these keys are
	 * taken from Tribute while the list is open: the active descendant is cleared now, and
	 * Tribute's own hide or select runs a few frames later, after the focus event went out.
	 */
	const CLOSE_DELAY = 60;
	textarea.addEventListener('keydown', (event) => {
		// Enter while an IME is composing commits the composition (CJK input), not a mention
		if (event.isComposing || event.keyCode === 229 || !tribute.isActive || !['Escape', 'Enter', 'Tab'].includes(event.key)) {
			return;
		}
		const choose = event.key !== 'Escape';
		if (choose && !tribute.current?.filteredItems?.length) {
			return; // "No match": Tribute's own handling
		}

		event.preventDefault();
		event.stopImmediatePropagation();
		// Insert first, so Orca reads the textarea with the mention in it when focus returns
		if (choose) {
			tribute.selectItemAtIndex(tribute.menuSelected, event);
		}
		textarea.removeAttribute('aria-activedescendant');

		setTimeout(() => {
			if (tribute.isActive) {
				tribute.hideMenu();
			}
		}, CLOSE_DELAY);
	}, true);

	textarea.addEventListener('tribute-active-true', () => {
		textarea.setAttribute('aria-controls', listId);
		// Tribute creates the menu the first time it opens, just before this event
		if (!observer && tribute.menu) {
			// Only class changes and new rows: the attributes set in syncList don't re-trigger it
			observer = new MutationObserver(syncList);
			observer.observe(tribute.menu, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
		}
		syncList();
		/*
		 * Tribute appends its menu to <body> (its positioning only works there), so in the
		 * accessibility tree the list sat outside the form and <main>: Orca announced "leaving
		 * form, leaving main content" every time it opened (Firefox, 2026-10-15). aria-owns on
		 * the editor's wrapper adopts the listbox there for assistive technology only; the
		 * menu stays where Tribute draws it.
		 */
		const owner = textarea.parentElement;
		if (owner && owner.getAttribute('aria-owns') !== listId) {
			owner.setAttribute('aria-owns', listId);
		}
	});

	textarea.addEventListener('tribute-active-false', () => {
		statusSpoken = '';
		textarea.removeAttribute('aria-controls');
		textarea.removeAttribute('aria-activedescendant');
	});
})();
