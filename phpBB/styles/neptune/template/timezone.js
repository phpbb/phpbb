/**
 * Timezone selection (timezone_option.html) for Neptune, without jQuery.
 *
 * Vanilla port of prosilver's template/timezone.js plus the three helpers it calls from
 * assets/javascript/core.js (phpbb.timezoneSwitchDate, phpbb.timezoneEnableDateSelection,
 * phpbb.timezonePreselectSelect). Neptune loads neither jQuery nor core.js, so the helpers
 * are defined here on window.phpbb with the same names and behaviour, for any extension
 * that calls them.
 *
 * The page has two selects: #tz_date ("current time", one entry per UTC offset, hidden until
 * JavaScript shows it) and #timezone (all zones, grouped in <optgroup data-tz-value="…">
 * per offset). Picking a time narrows #timezone to that offset's group. The
 * #tz_select_date_suggest button offers the offset the browser reports.
 */
(() => {
	'use strict';

	const phpbb = window.phpbb = window.phpbb || {};

	if (phpbb.neptuneTimezoneLoaded) {
		return;
	}
	phpbb.neptuneTimezoneLoaded = true;

	const byId = id => document.getElementById(id);
	const setShown = (element, shown, display) => {
		if (element) {
			element.style.display = shown ? display : 'none';
		}
	};
	const groupsOf = select => [...select.children].filter(child => child.tagName === 'OPTGROUP');

	/**
	 * Hide the optgroups that are not the selected date's offset.
	 *
	 * @param {boolean} [keepSelection] Keep the selected zone; false forces a pick inside the
	 * 	remaining groups. Left undefined, the selection is not touched.
	 */
	phpbb.timezoneSwitchDate = function(keepSelection) {
		const timezone = byId('timezone');
		const tzDate = byId('tz_date');
		const suggest = byId('tz_select_date_suggest');

		if (!timezone || !tzDate) {
			return;
		}

		// Browsers won't hide <option>s with CSS, so groups are removed and restored from a
		// hidden copy of the full list (as prosilver does).
		const copy = byId('timezone_copy');
		if (!copy) {
			const clone = timezone.cloneNode(true);
			clone.id = 'timezone_copy';
			clone.name = 'tz_copy';
			clone.style.display = 'none';
			clone.setAttribute('aria-hidden', 'true');
			clone.tabIndex = -1;
			timezone.after(clone);
		} else {
			timezone.innerHTML = copy.innerHTML;
		}

		const offset = tzDate.value;

		if (offset !== '') {
			groupsOf(timezone).forEach(group => {
				if (group.dataset.tzValue !== offset) {
					group.remove();
				}
			});
		}

		// prosilver compares the option's value with its label here, which never match (the
		// value also names a zone), so its button never hides; compare values instead.
		setShown(suggest, !suggest || offset !== suggest.dataset.suggestedTzValue, 'inline-flex');

		const matching = groupsOf(timezone)
			.filter(group => group.dataset.tzValue === offset)
			.flatMap(group => [...group.children].filter(child => child.tagName === 'OPTION'));

		if (matching.length === 1) {
			// Only one zone has this offset: pick it for the user.
			matching[0].selected = true;
			keepSelection = true;
		}

		if (typeof keepSelection !== 'undefined' && !keepSelection) {
			const options = [...timezone.querySelectorAll('optgroup option')];
			if (options.length && !options.some(option => option.selected)) {
				options[0].selected = true;
			}
		}
	};

	/**
	 * Show the date/time select, which the template renders hidden for no-JS visitors.
	 */
	phpbb.timezoneEnableDateSelection = function() {
		setShown(byId('tz_select_date'), true, 'flex');
	};

	/**
	 * Preselect the browser's current offset in #tz_date, or offer it on the suggest button.
	 *
	 * @param {boolean} forceSelector Select the suggestion instead of only offering it
	 */
	phpbb.timezonePreselectSelect = function(forceSelector) {
		const tzDate = byId('tz_date');
		const suggest = byId('tz_select_date_suggest');

		if (!tzDate) {
			return;
		}

		// getTimezoneOffset() is in minutes and negated (UTC+2 gives -120)
		let offset = new Date().getTimezoneOffset();
		let sign = '-';

		if (offset < 0) {
			sign = '+';
			offset = -offset;
		}

		const minutes = offset % 60;
		const hours = (offset - minutes) / 60;

		if (hours === 0) {
			sign = '+';
		}

		const prefix = `UTC${sign}${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
		const option = [...tzDate.options].find(candidate => candidate.value.startsWith(prefix));

		if (!option) {
			return;
		}

		if (tzDate.value !== option.value && !forceSelector) {
			// Don't change the user's setting; only offer the browser's offset.
			phpbb.timezoneSwitchDate(true);
			setShown(suggest, true, 'inline-flex');
		} else {
			option.selected = true;
			phpbb.timezoneSwitchDate(!forceSelector);
			setShown(suggest, false);
		}

		if (suggest) {
			const label = option.textContent;
			const suggestion = suggest.dataset.lSuggestion || '%s';

			suggest.title = suggestion.replace('%s', label);
			suggest.value = suggestion.replace('%s', label.substring(0, 9));
			suggest.dataset.suggestedTz = label;
			suggest.dataset.suggestedTzValue = option.value;
		}
	};

	const init = () => {
		const tzDate = byId('tz_date');
		const suggest = byId('tz_select_date_suggest');

		if (!tzDate) {
			return;
		}

		tzDate.addEventListener('change', () => phpbb.timezoneSwitchDate(false));

		if (suggest) {
			suggest.addEventListener('click', () => {
				phpbb.timezonePreselectSelect(true);

				// Taking the suggestion hides the button that was just pressed. Move focus to the
				// zone select it narrowed (its label and value are read on focus) and announce the
				// chosen time through theme.js's live region (fifteenth audit P2-4).
				byId('timezone')?.focus();
				const chosen = tzDate.selectedOptions[0]?.textContent.trim();
				if (chosen && typeof window.announce === 'function') {
					window.announce(chosen);
				}
			});
		}

		phpbb.timezoneEnableDateSelection();
		phpbb.timezonePreselectSelect(suggest?.getAttribute('timezone-preselect') === 'true');
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
