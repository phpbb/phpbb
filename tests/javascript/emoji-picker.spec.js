import { test, expect } from './test';
import { activate, advance, atOnce, board, fixture, hang, json, later, networkError, type } from './helpers';
import fs from 'fs';
import path from 'path';

const PAGE = 'emoji-picker.html';
/** The file the style ships */
const REAL = JSON.parse(fs.readFileSync(path.join(__dirname, '..', '..', 'phpBB', 'styles', 'neptune', 'theme', 'en', 'emoji.json'), 'utf8'));
const GROUPS = REAL.groups;
const row = (char, label, keywords, group, skins) => [char, label, keywords, GROUPS.indexOf(group), ...(skins ? [skins] : [])];
/** Few enough to know every position: ten smileys fill one row and start another */
const SMALL = { groups: GROUPS, emoji: [
	...['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '😉'].map((char, i) => row(char, `face ${i}`, 'smile', 'smileys')),
	row('👋', 'waving hand', 'hello|wave', 'people', 1),
	row('✌️', 'victory hand', 'peace', 'people', 1),
	row('🧔‍♂️', 'man: beard', 'whiskers', 'people', ['🧔🏻‍♂️', '🧔🏼‍♂️', '🧔🏽‍♂️', '🧔🏾‍♂️', '🧔🏿‍♂️']),
	row('🐶', 'dog face', 'pet|wave hello', 'nature'),
	row('🌊', 'water wave', 'ocean', 'nature'),
	row('🏁', '<b>flag</b> & "co"', 'race', 'flags'),
] };

const button = page => page.locator('#emoji-button');
const picker = page => page.locator('#emoji-picker');
const search = page => page.locator('#emoji-search');
const message = page => page.locator('#message');
const scroller = page => page.locator('.c-emoji-scroll');
const cells = (page, group) => page.locator(group ? `.c-emoji-section[data-group="${group}"] .c-emoji` : '.c-emoji');
const cell = (page, group, char) => cells(page, group).and(page.locator(`[data-ch="${char}"]`));
const category = (page, group) => page.locator(`.c-emoji-cats [data-group="${group}"]`);
const status = page => page.locator('[data-emoji-status]');
const stored = page => page.evaluate(() => JSON.parse(localStorage.getItem('phpbb_emoji')));

const start = async(page, answers = [json(SMALL)], edit = undefined) => {
	const mock = await board(page, PAGE, edit);
	mock.answer(...answers);
	return mock;
};
const open = async(page) => {
	await activate(button(page));
	await expect(picker(page)).toBeVisible();
};
const close = async(page) => {
	await picker(page).evaluate(element => element.hidePopover());
	await expect(picker(page)).toBeHidden();
};
const ready = async(page, ...args) => {
	const mock = await start(page, ...args);
	await open(page);
	await expect(cells(page).first()).toBeVisible();
	return mock;
};

test.describe('emoji picker', () => {
	test('stays away from browsers without popovers', async({ page }) => {
		await page.addInitScript(() => {
			delete HTMLElement.prototype.popover;
		});
		await board(page, PAGE);
		await expect(button(page)).toBeHidden();
	});

	test('loads the list once, on the way to the button', async({ page }) => {
		const { requests } = await start(page);
		await expect(button(page)).toBeVisible();
		expect(requests).toEqual([]);
		await open(page);
		await expect(cells(page, 'smileys')).toHaveCount(10);
		await expect(button(page)).toHaveAttribute('aria-expanded', 'true');
		await expect(search(page)).toBeFocused();

		await close(page);
		await expect(button(page)).toHaveAttribute('aria-expanded', 'false');
		await expect(button(page)).toBeFocused();
		await open(page);
		await expect(cells(page, 'smileys')).toHaveCount(10);
		expect(requests.map(({ url }) => url)).toEqual(['/styles/neptune/theme/en/emoji.json?assets_version=7']);
	});

	for (const [name, place] of [['the search', search], ['the grid', page => cells(page).first()]]) {
		test(`Escape in ${name} closes it`, async({ page }) => {
			await ready(page);
			await place(page).focus();
			await page.keyboard.press('Escape');
			await expect(picker(page)).toBeHidden();
			await expect(button(page)).toBeFocused();
		});
	}

	test('shows the file the style ships, in the order of its categories', async({ page }) => {
		await ready(page, [json(REAL)]);
		await expect(cells(page)).toHaveCount(REAL.emoji.length);
		expect(await page.locator('.c-emoji-section').evaluateAll(sections => sections.map(({ dataset }) => dataset.group))).toEqual(GROUPS);
		await expect(cells(page).first()).toHaveAttribute('aria-label', 'grinning face');
		await expect(category(page, 'recent')).toBeHidden();
	});

	test('shows a name as text', async({ page }) => {
		await ready(page);
		await cell(page, 'flags', '🏁').focus();
		await expect(cell(page, 'flags', '🏁')).toHaveAttribute('aria-label', '<b>flag</b> & "co"');
		await expect(page.locator('.c-emoji-foot')).toHaveText('🏁<b>flag</b> & "co"');
	});

	test('inserts at the caret, stays open and takes the focus back', async({ page }) => {
		await ready(page);
		await message(page).evaluate((element) => {
			element.value = 'one two';
			element.setSelectionRange(3, 7);
		});
		await cell(page, 'smileys', '😃').focus();
		await page.keyboard.press('Enter');
		await expect(message(page)).toHaveValue('one😃');
		await expect(picker(page)).toBeVisible();
		await expect(cell(page, 'smileys', '😃')).toBeFocused();
		await page.keyboard.press('Enter');
		await expect(message(page)).toHaveValue('one😃😃');
	});

	test('undo takes it out again', async({ page, browserName }) => {
		test.skip(browserName === 'webkit', 'Playwright\'s WebKit can\'t undo, not even typed text');
		await ready(page);
		await message(page).focus();
		await page.keyboard.type('one');
		await cell(page, 'smileys', '😃').click();
		await expect(message(page)).toHaveValue('one😃');
		await message(page).focus();
		await page.keyboard.press('ControlOrMeta+z');
		await expect(message(page)).not.toHaveValue(/😃/);
		await expect(message(page)).toHaveValue(/^o/);
	});

	test('goes without the browser\'s insert command', async({ page }) => {
		await ready(page);
		await page.evaluate(() => {
			document.execCommand = () => false;
			document.getElementById('message').addEventListener('input', () => {
				window.inputs = (window.inputs || 0) + 1;
			});
		});
		await cell(page, 'smileys', '😃').click();
		await expect(message(page)).toHaveValue('😃');
		expect(await page.evaluate(() => window.inputs)).toBe(1);
	});
});

test.describe('emoji picker, loading', () => {
	const other = markup => markup.replace('data-lang-dir="en"', 'data-lang-dir="de"');
	const url = lang => `/styles/neptune/theme/${lang}/emoji.json?assets_version=7`;

	test('uses the language\'s own file', async({ page }) => {
		const { requests } = await ready(page, [json(SMALL)], other);
		expect(requests.map(request => request.url)).toEqual([url('de')]);
		await expect(cells(page).first()).not.toHaveAttribute('lang');
	});

	test('falls back to the English one and marks the names as English', async({ page }) => {
		const { requests } = await ready(page, [json({}, 404), json(SMALL)], other);
		expect(requests.map(request => request.url)).toEqual([url('de'), url('en')]);
		await expect(cells(page).first()).toHaveAttribute('lang', 'en');
	});

	for (const [name, failure] of [['a missing file', json({}, 404)], ['a network failure', networkError()], ['a broken file', json({ groups: [] })]]) {
		test(`says so after ${name}, and opening it again tries again`, async({ page }) => {
			// Held back, as the button's focus already loads the list and opening it would try again
			const answer = later(failure);
			const { requests } = await start(page, [answer, json(SMALL)]);
			await open(page);
			answer.release();
			await expect(scroller(page)).toHaveText('The emoji could not be loaded.');
			await expect(status(page)).toHaveText('The emoji could not be loaded.');
			await close(page);
			await open(page);
			await expect(cells(page, 'smileys')).toHaveCount(10);
			expect(requests).toHaveLength(2);
		});
	}

	test('gives up after 60 seconds', async({ page }) => {
		const { requests } = await start(page, [hang()], other);
		await open(page);
		await advance(page, 50000);
		await expect(scroller(page)).toHaveText('Loading');
		await advance(page, 11000);
		await expect(scroller(page)).toHaveText('The emoji could not be loaded.');
		expect(requests).toHaveLength(1);
	});

	test('a list that arrives late appears in the open picker', async({ page }) => {
		const answer = later(json(SMALL));
		await start(page, [answer]);
		await open(page);
		await expect(scroller(page)).toHaveText('Loading');
		answer.release();
		await expect(cells(page, 'smileys')).toHaveCount(10);
	});
});

test.describe('emoji picker, search', () => {
	const results = page => cells(page, 'results').evaluateAll(buttons => buttons.map(({ dataset }) => dataset.ch));

	test('ranks a name that starts with it before a word in it, a keyword and the rest', async({ page }) => {
		await ready(page);
		await type(page, 'wav');
		await expect(cells(page, 'results')).toHaveCount(3);
		expect(await results(page)).toEqual(['👋', '🌊', '🐶']);
		await expect(page.locator('.c-emoji-foot')).toHaveText('👋waving hand');
		await expect(cells(page, 'smileys')).toHaveCount(0);
	});

	test('needs every word', async({ page }) => {
		await ready(page);
		await type(page, 'HAND  peace');
		await expect(cells(page, 'results')).toHaveCount(1);
		expect(await results(page)).toEqual(['✌️']);
	});

	test('says the number of results after a pause, also when it stays the same', async({ page }) => {
		await ready(page);
		await type(page, 'wav');
		await expect(status(page)).toHaveText('Search results: 3');
		await page.evaluate(() => {
			window.said = [];
			const region = document.querySelector('[data-emoji-status]');
			new MutationObserver(() => window.said.push(region.textContent)).observe(region, { childList: true, characterData: true, subtree: true });
		});
		await page.keyboard.type('e');
		await expect.poll(() => page.evaluate(() => window.said)).toEqual(['', 'Search results: 3']);

		await search(page).fill('');
		await expect(status(page)).toHaveText('');
		await expect(cells(page, 'smileys')).toHaveCount(10);
	});

	test('says nothing about a search that was cleared again', async({ page }) => {
		await ready(page);
		await atOnce(page, async() => {
			await page.keyboard.type('wav');
			await search(page).fill('');
		});
		await advance(page, 2000);
		await expect(status(page)).toHaveText('');
	});

	test('says when there is nothing', async({ page }) => {
		await ready(page);
		await type(page, 'xyz');
		await expect(scroller(page)).toHaveText('No emoji found.');
		await expect(status(page)).toHaveText('No emoji found.');
		await page.keyboard.press('Enter');
		await expect(message(page)).toHaveValue('');
	});

	test('Enter takes the first result and does not send the form', async({ page }) => {
		const { visits } = await ready(page);
		await type(page, 'wave');
		await expect(cells(page, 'results').first()).toBeVisible();
		await page.keyboard.press('Enter');
		await expect(message(page)).toHaveValue('🌊');
		expect(visits).toEqual([]);
	});

	test('Enter that ends an IME composition takes nothing', async({ page }) => {
		await ready(page);
		await search(page).evaluate(element => element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true, cancelable: true })));
		await expect(message(page)).toHaveValue('');
	});

	test('closing clears it', async({ page }) => {
		await ready(page);
		await type(page, 'wave');
		await expect(cells(page, 'results').first()).toBeVisible();
		await close(page);
		await expect(search(page)).toHaveValue('');
		await open(page);
		await expect(cells(page, 'smileys')).toHaveCount(10);
	});
});

test.describe('emoji picker, recently used', () => {
	test('puts the last one first, once, and remembers it', async({ page }) => {
		await ready(page);
		await cell(page, 'smileys', '😃').click();
		await cell(page, 'people', '👋').click();
		await cell(page, 'smileys', '😃').click();
		const recent = () => cells(page, 'recent').evaluateAll(buttons => buttons.map(({ dataset }) => dataset.ch));
		await expect.poll(recent).toEqual(['😃', '👋']);
		await expect(category(page, 'recent')).toBeVisible();
		expect(await stored(page)).toEqual({ tone: 0, recent: ['😃', '👋'] });
	});

	test('keeps 24, and only those in the list', async({ page }) => {
		const many = REAL.emoji.slice(0, 30).map(([char]) => char);
		await page.addInitScript(list => localStorage.setItem('phpbb_emoji', JSON.stringify({ tone: 99, recent: ['x', 5, ...list] })), many);
		await ready(page, [json(REAL)]);
		await expect(cells(page, 'recent')).toHaveCount(23);
		await cell(page, 'smileys', many[29]).click();
		await cell(page, 'smileys', many[28]).click();
		await expect(cells(page, 'recent')).toHaveCount(24);
		await expect(cells(page, 'recent').first()).toHaveAttribute('data-ch', many[28]);
		await expect(page.locator('.c-emoji-tone')).toHaveText('👋');
	});

	test('starts empty with broken storage', async({ page }) => {
		await page.addInitScript(() => localStorage.setItem('phpbb_emoji', '{oops'));
		await ready(page);
		await expect(cells(page, 'recent')).toHaveCount(0);
	});

	test('works without storage', async({ page }) => {
		await page.addInitScript(() => {
			Storage.prototype.getItem = Storage.prototype.setItem = () => {
				throw new Error('blocked');
			};
		});
		await ready(page);
		await cell(page, 'smileys', '😃').click();
		await expect(message(page)).toHaveValue('😃');
		await expect(cells(page, 'recent')).toHaveCount(1);
	});

	test('one picked there keeps the focus there', async({ page }) => {
		await page.addInitScript(() => localStorage.setItem('phpbb_emoji', JSON.stringify({ recent: ['😃', '👋'] })));
		await ready(page);
		await activate(cell(page, 'recent', '👋'));
		await expect(message(page)).toHaveValue('👋');
		await expect(cell(page, 'recent', '👋')).toBeFocused();
		await expect(cells(page, 'recent').first()).toHaveAttribute('data-ch', '👋');
	});

	test('the list does not jump when the row appears', async({ page }) => {
		await ready(page, [json(REAL)]);
		const target = cell(page, 'nature', '🐶');
		await target.scrollIntoViewIfNeeded();
		const before = await target.boundingBox();
		await target.click();
		await expect(cells(page, 'recent')).toHaveCount(1);
		const after = await target.boundingBox();
		expect(Math.abs(after.y - before.y)).toBeLessThan(2);
	});
});

test.describe('emoji picker, skin tone', () => {
	test('cycles, changes the hands and is remembered', async({ page }) => {
		await ready(page);
		const tone = page.locator('.c-emoji-tone');
		await expect(tone).toHaveText('👋');
		await tone.click();
		await expect(tone).toHaveText('👋🏻');
		await expect(cell(page, 'people', '👋')).toHaveText('👋🏻');
		await expect(cell(page, 'people', '✌️')).toHaveText('✌🏻');
		await expect(cell(page, 'people', '🧔‍♂️')).toHaveText('🧔🏻‍♂️');
		await expect(cell(page, 'nature', '🐶')).toHaveText('🐶');
		await cell(page, 'people', '🧔‍♂️').click();
		await expect(message(page)).toHaveValue('🧔🏻‍♂️');
		await tone.click();
		await expect(cell(page, 'people', '🧔‍♂️')).toHaveText('🧔🏼‍♂️');
		await expect.poll(() => stored(page)).toEqual({ tone: 2, recent: ['🧔‍♂️'] });

		for (let i = 0; i < 4; i++) {
			await tone.click();
		}
		await expect(cell(page, 'people', '👋')).toHaveText('👋');
	});
});

test.describe('emoji picker, keyboard', () => {
	const columns = page => cells(page, 'smileys').evaluateAll(buttons => buttons.filter(({ offsetTop }) => offsetTop === buttons[0].offsetTop).length);
	const focused = page => page.evaluate(() => document.activeElement.getAttribute('aria-label'));

	test('arrows walk the grid, which is one Tab stop', async({ page }) => {
		await ready(page);
		const inTabOrder = page.locator('.c-emoji[tabindex="0"]');
		await expect(inTabOrder).toHaveCount(1);
		await page.keyboard.press('ArrowDown');
		expect(await focused(page)).toBe('face 0');
		await page.keyboard.press('ArrowRight');
		expect(await focused(page)).toBe('face 1');
		await expect(inTabOrder).toHaveCount(1);
		await expect(inTabOrder).toHaveAttribute('aria-label', 'face 1');
		await page.keyboard.press('ArrowLeft');
		await page.keyboard.press('ArrowUp');
		await expect(search(page)).toBeFocused();

		await cells(page).first().focus();
		await page.keyboard.press('End');
		expect(await focused(page)).toBe('<b>flag</b> & "co"');
		await page.keyboard.press('ArrowUp');
		expect(await focused(page)).toBe('dog face');
		await page.keyboard.press('ArrowUp');
		expect(await focused(page)).toBe('waving hand');
		await page.keyboard.press('ArrowUp');
		expect(await focused(page)).toBe(`face ${await columns(page)}`);
		await page.keyboard.press('ArrowUp');
		expect(await focused(page)).toBe('face 0');
		await page.keyboard.press('ArrowDown');
		expect(await focused(page)).toBe(`face ${await columns(page)}`);
		await page.keyboard.press('ArrowDown');
		expect(await focused(page)).toBe('waving hand');
		await page.keyboard.press('Home');
		expect(await focused(page)).toBe('face 0');
	});

	test('ArrowDown goes to the last row where that row is shorter', async({ page }) => {
		await ready(page);
		const last = await columns(page) - 1;
		expect(last).toBeLessThan(9);
		await cells(page, 'smileys').nth(last).focus();
		await page.keyboard.press('ArrowDown');
		expect(await focused(page)).toBe('face 9');
		await page.keyboard.press('ArrowDown');
		expect(await focused(page)).toBe('victory hand');
	});

	test('left and right swap in right-to-left languages', async({ page }) => {
		await ready(page, [json(SMALL)], markup => markup.replace('dir="ltr"', 'dir="rtl"'));
		await cells(page).nth(1).focus();
		await page.keyboard.press('ArrowLeft');
		expect(await focused(page)).toBe('face 2');
		await page.keyboard.press('ArrowRight');
		await page.keyboard.press('ArrowRight');
		expect(await focused(page)).toBe('face 0');
	});
});

test.describe('emoji picker, categories', () => {
	test('a button goes to its section and scrolling marks the button', async({ page }) => {
		await ready(page, [json(REAL)]);
		await expect(category(page, 'smileys')).toHaveAttribute('aria-current', 'true');
		await category(page, 'food').click();
		await expect(category(page, 'food')).toHaveAttribute('aria-current', 'true');
		await expect(page.locator('.c-emoji-cats [aria-current="true"]')).toHaveCount(1);
		const heading = page.locator('#emoji-h-food');
		const gap = (await heading.boundingBox()).y - (await scroller(page).boundingBox()).y;
		expect(Math.abs(gap)).toBeLessThan(12);

		await scroller(page).evaluate((element) => {
			element.scrollTop = element.scrollHeight;
		});
		await expect(category(page, 'flags')).toHaveAttribute('aria-current', 'true');
		await scroller(page).evaluate((element) => {
			element.scrollTop = 0;
		});
		await expect(category(page, 'smileys')).toHaveAttribute('aria-current', 'true');
	});

	test('the buttons are away during a search', async({ page }) => {
		await ready(page);
		await type(page, 'dog');
		await expect(cells(page, 'results').first()).toBeVisible();
		await expect(category(page, 'food')).toBeHidden();
	});
});

test.describe('emoji picker, position', () => {
	const boxes = async page => [await picker(page).boundingBox(), await button(page).boundingBox(), page.viewportSize()];
	const move = css => markup => markup.replace('<div class="flex">', `<div class="flex" style="${css}">`);

	test('sits below the button and follows it', async({ page }) => {
		await ready(page);
		const [box, at] = await boxes(page);
		expect(Math.abs(box.y - (at.y + at.height + 6))).toBeLessThan(2);
		expect(Math.abs(box.x + box.width - (at.x + at.width))).toBeLessThan(9);

		await page.locator('form').evaluate((element) => {
			element.style.marginTop = '40px';
			window.dispatchEvent(new Event('resize'));
		});
		await expect.poll(async() => {
			const [now, nowAt] = await boxes(page);
			return Math.abs(now.y - (nowAt.y + nowAt.height + 6)) < 2 && nowAt.y > at.y + 20;
		}).toBe(true);
	});

	test('goes above the button near the bottom', async({ page }) => {
		await ready(page, [json(SMALL)], move('margin-top: 600px'));
		const [box, at] = await boxes(page);
		expect(box.y + box.height).toBeLessThanOrEqual(at.y);
	});

	test('gets shorter when it fits on neither side', async({ page }) => {
		await page.setViewportSize({ width: 1000, height: 420 });
		await ready(page, [json(REAL)], move('margin-top: 40px'));
		await expect.poll(async() => {
			const [box, , { height }] = await boxes(page);
			return box.y >= 0 && box.y + box.height <= height;
		}).toBe(true);
	});

	test('lines up with the other edge of the button in right-to-left languages', async({ page }) => {
		await ready(page, [json(SMALL)], markup => move('margin: 0 40px')(markup.replace('dir="ltr"', 'dir="rtl"')));
		const [box, at, { width }] = await boxes(page);
		expect(box.x).toBeGreaterThanOrEqual(0);
		expect(box.x + box.width).toBeLessThanOrEqual(width);
		// Chromium moves fixed elements by the scrollbar-gutter (15px) in these pages
		expect(Math.abs(box.x - at.x)).toBeLessThan(17);
	});
});

test.describe('emoji picker on a phone', () => {
	test.use({ viewport: { width: 390, height: 780 } });
	test.beforeEach(({ page }) => page.addInitScript(() => {
		const { matchMedia } = window;
		window.matchMedia = query => (query === '(pointer: coarse)' ? { matches: true, addEventListener() {} } : matchMedia.call(window, query));
	}));

	/** Move a finger on the handle: [type, y, time] each, with times the test decides */
	const swipe = (page, ...steps) => page.locator('.c-emoji-handle').evaluate((handle, events) => {
		handle.setPointerCapture = () => {};
		events.forEach(([name, clientY, time]) => {
			const event = new PointerEvent(name, { pointerId: 1, clientY, bubbles: true });
			Object.defineProperty(event, 'timeStamp', { value: time });
			handle.dispatchEvent(event);
		});
	}, steps);

	test('is a sheet at the bottom that opens without the keyboard', async({ page }) => {
		await ready(page);
		const box = await picker(page).boundingBox();
		expect(Math.abs(box.y + box.height - 780)).toBeLessThan(2);
		await expect(picker(page)).toBeFocused();
	});

	test('a pick closes it and never focuses the message', async({ page }) => {
		await ready(page);
		await page.evaluate(() => {
			const field = document.getElementById('message');
			field.value = 'one two';
			field.setSelectionRange(3, 3);
			document.getElementById('emoji-button').focus();
			field.addEventListener('focus', () => {
				window.keyboard = true;
			});
		});
		await cell(page, 'smileys', '😃').click();
		await expect(picker(page)).toBeHidden();
		await expect(message(page)).toHaveValue('one😃 two');
		await expect(message(page)).toBeEnabled();
		await expect(message(page)).toHaveJSProperty('selectionStart', 5);
		await expect(button(page)).toBeFocused();
		expect(await page.evaluate(() => window.keyboard)).toBeUndefined();
	});

	for (const [device, width] of [['a phone', 390], ['a tablet, where it stays open', 1024]]) {
		test(`two emoji in a row go in at the caret on ${device}`, async({ page }) => {
			await page.setViewportSize({ width, height: 780 });
			await ready(page);
			await page.keyboard.press('Escape');
			await message(page).click();
			await page.keyboard.type('onetwo');
			for (let i = 0; i < 3; i++) {
				await page.keyboard.press('ArrowLeft');
			}
			for (const text of ['one😃two', 'one😃😃two']) {
				if (await picker(page).isHidden()) {
					await button(page).click();
				}
				await cell(page, 'smileys', '😃').click();
				await expect(message(page)).toHaveValue(text);
			}
		});
	}

	for (const [name, steps, closed] of [
		['a long swipe closes it', [['pointerdown', 0, 0], ['pointermove', 150, 1000], ['pointermove', 400, 3000], ['pointerup', 400, 3500]], true],
		['a quick flick closes it', [['pointerdown', 0, 0], ['pointermove', 30, 20], ['pointerup', 30, 30]], true],
		['a short slow one does not', [['pointerdown', 0, 0], ['pointermove', 40, 1000], ['pointerup', 40, 1010]], false],
		['a quick one that rests does not', [['pointerdown', 0, 0], ['pointermove', 40, 20], ['pointerup', 40, 500]], false],
		['an interrupted one does not', [['pointerdown', 0, 0], ['pointermove', 400, 20], ['pointercancel', 400, 30]], false],
		['one upwards does not', [['pointerdown', 300, 0], ['pointermove', 0, 20], ['pointerup', 0, 30]], false],
	]) {
		test(name, async({ page }) => {
			await ready(page);
			await swipe(page, ...steps);
			await (closed ? expect(picker(page)).toBeHidden() : expect(picker(page)).toBeVisible());
			await expect(picker(page)).toHaveJSProperty('style.transform', '');
		});
	}

	test('follows the finger', async({ page }) => {
		await ready(page);
		await swipe(page, ['pointerdown', 0, 0], ['pointermove', 50, 100]);
		expect(await picker(page).evaluate(element => element.style.transform)).toBe('translateY(50px)');
	});

	test('slides back after a short swipe', async({ page }) => {
		await page.emulateMedia({ reducedMotion: 'no-preference' });
		await ready(page);
		const top = async() => Math.round((await picker(page).boundingBox()).y);
		await expect.poll(async() => Math.abs(await top() + (await picker(page).boundingBox()).height - 780)).toBeLessThan(2);
		const before = await top();
		await swipe(page, ['pointerdown', 0, 0], ['pointermove', 40, 1000]);
		await expect.poll(top).toBe(before + 40);
		await swipe(page, ['pointerup', 40, 1010]);
		await expect.poll(top).toBe(before);
		// Ready for the next swipe, without the slide's own transition
		await expect(picker(page)).toHaveJSProperty('style.transition', '');
	});

	test('becomes a sheet when the window gets narrow, and goes back to the button', async({ page }) => {
		await page.setViewportSize({ width: 1000, height: 780 });
		await ready(page);
		const inline = () => picker(page).evaluate(({ style }) => [style.top !== '', style.left !== '']);
		expect(await inline()).toEqual([true, true]);
		await page.setViewportSize({ width: 390, height: 780 });
		await expect.poll(inline).toEqual([false, false]);
		await page.setViewportSize({ width: 1000, height: 780 });
		await expect.poll(inline).toEqual([true, true]);
	});
});

test('the fixture has every category of the shipped file', () => {
	GROUPS.forEach(group => expect(fixture(PAGE)).toContain(`data-group="${group}"`));
});
