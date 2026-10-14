/**
 * @mentions in the message editor (posting_editor.html).
 *
 * The vanilla counterpart of assets/javascript/mentions.js, which needs jQuery and core.js
 * (neither is loaded by this style). Same behaviour and the same server side:
 * - typing "@" opens a suggestion list from the mention controller (U_MENTION_URL), queried
 *   with the posting form's form tokens and the forum/topic id; replies are cached per
 *   query prefix, and names are ranked as in core (exact match first, then priority);
 * - choosing a name inserts [mention user_id=…]name[/mention] (group_id= for groups).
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
	let queryInProgress = null;

	const template = (id) => document.querySelector(`template[data-id="${id}"]`);
	const cloneTemplate = (id) => template(id)?.content.firstElementChild?.cloneNode(true) ?? null;

	/** Avatar markup: the user's avatar, or the default person / group icon */
	const avatarHtml = (avatar, type) => {
		if (!avatar || (!avatar.html && !avatar.src)) {
			return template(type === 'g' ? 'mention-default-avatar-group' : 'mention-default-avatar')?.innerHTML ?? '';
		}

		if (!avatar.html) {
			const img = document.createElement('img');
			img.className = 'avatar mention-media-avatar';
			img.src = avatar.src;
			img.alt = avatar.title || '';
			if (avatar.width) {
				img.width = avatar.width;
			}
			if (avatar.height) {
				img.height = avatar.height;
			}
			return img.outerHTML;
		}

		const holder = document.createElement('div');
		holder.innerHTML = avatar.html;
		holder.firstElementChild?.classList.add('mention-media-avatar');
		return holder.innerHTML;
	};

	/** One list item: avatar, name and rank, from the mention-item template */
	const menuItemTemplate = (item) => {
		const node = cloneTemplate('mention-item');
		if (!node) {
			return item.name;
		}

		node.querySelector('[data-mention-media]').innerHTML = avatarHtml(item.avatar, item.type);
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
		[ 'u', 'g' ].forEach((type) => {
			Object.values(unsorted[type]).forEach((item) => {
				results.push({ ...item, priority: item.priority / highest[type] });
			});
		});
		results.sort((a, b) => b.priority - a.priority);

		return [ ...exact, ...results ];
	};

	const formField = (name) => form.querySelector(`input[name="${name}"]`);

	/** Ask the server for names (or answer from the cache) */
	const remoteFilter = (query, callback) => {
		// One request per query at a time (arrow keys re-run the search)
		if (queryInProgress === query) {
			setTimeout(() => remoteFilter(query, callback), 1000);
			return;
		}

		const keyword = cachedKeyword(query);
		const cached = keyword === null ? null : cachedNames[keyword];
		if (cached && (cached.filter((item) => isMatch(query, item)).length >= namesLimit || cachedAll[keyword])) {
			callback(cached);
			return;
		}

		queryInProgress = query;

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

				cachedNames[query] = data.names || [];
				cachedAll[query] = Boolean(data.all);
				callback(cachedNames[query]);
			})
			.catch((error) => {
				console.error(error);
				callback([]);
			})
			.finally(() => {
				queryInProgress = null;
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
		noMatchTemplate: () => template('mention-no-match')?.innerHTML ?? '',
		selectTemplate: (item) => `[mention ${item.type === 'g' ? 'group_id' : 'user_id'}=${item.id}]${item.name}[/mention]`,
		values: (text, callback) => remoteFilter(text, callback),
		lookup: (item) => (Object.hasOwn(item, 'name') ? item.name : ''),
	});

	tribute.search.filter = itemFilter;
	tribute.attach(textarea);
})();
