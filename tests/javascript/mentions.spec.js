import { test, expect } from './test';
import { advance, board, hang, html, json, later, networkError, type } from './helpers';

const PAGE = 'mentions.html';
const field = page => page.locator('#message');
const menu = page => page.locator('.mention-container');
const items = page => menu(page).locator('li.mention-item');
const names = page => items(page).locator('.mention-name');
const active = page => menu(page).locator('li.is-active');

const user = (id, name, extra) => ({ name, id: String(id), type: 'u', rank: '', priority: 1, avatar: [], ...extra });
const group = (id, name, extra) => user(id, name, { type: 'g', ...extra });
/** phpbb\mention\controller\mention; all: the server has no more names for this keyword */
const answerWith = (list, all = true, extra = {}) => json({ names: list, all, form_tokens: { creation_time: 200, form_token: 'NEW' }, ...extra });

const start = async(page, ...answers) => {
	const mock = await board(page, PAGE);
	mock.answer(...answers);
	await field(page).focus();
	return mock;
};
const keywords = requests => requests.map(({ body }) => new URLSearchParams(body).get('keyword'));
/** Longer than the pause before a lookup */
const settle = page => advance(page, 2000);

test.describe('mentions', () => {
	test('"@" lists names after a pause in typing', async({ page }) => {
		const { requests } = await start(page, answerWith([
			user(3, 'anna', { rank: 'Site Admin', avatar: { src: '/anna.png', title: 'Anna\'s avatar', width: '40', height: '40' } }),
			group(5, 'Anglers'),
			user(4, 'andy', { priority: 0 }),
		]));

		await type(page, 'Hi @an');
		await expect(names(page)).toHaveText(['anna', 'Anglers', 'andy']);

		expect(requests).toHaveLength(1);
		expect(requests[0]).toMatchObject({ method: 'POST', url: '/app.php/mention' });
		expect(requests[0].headers['x-requested-with']).toBe('XMLHttpRequest');
		expect(Object.fromEntries(new URLSearchParams(requests[0].body))).toMatchObject({
			keyword: 'an', topic_id: '7', forum_id: '2', creation_time: '100', form_token: 'OLD',
		});

		await expect(items(page).first().locator('.mention-rank')).toHaveText('Site Admin');
		await expect(items(page).last().locator('.mention-rank')).toHaveCount(0);
		const avatar = items(page).first().locator('img');
		await expect(avatar).toHaveAttribute('src', '/anna.png');
		await expect(avatar).toHaveAttribute('alt', 'Anna\'s avatar');
		await expect(avatar).toHaveAttribute('width', '40');
		await expect(items(page).nth(1).locator('[data-default="group"]')).toHaveCount(1);
		await expect(items(page).nth(2).locator('[data-default="user"]')).toHaveCount(1);
	});

	test('takes over the fresh form token', async({ page }) => {
		await start(page, answerWith([user(3, 'anna')]));
		await type(page, '@an');
		await expect(items(page)).toHaveCount(1);
		await expect(page.locator('[name="form_token"]')).toHaveValue('NEW');
		await expect(page.locator('[name="creation_time"]')).toHaveValue('200');
	});

	for (const [name, choose, value] of [
		['Enter', page => page.keyboard.press('Enter'), /^Hi \[mention user_id=3\]anna\[\/mention\]\s?$/],
		['Tab', page => page.keyboard.press('Tab'), /^Hi \[mention user_id=3\]anna\[\/mention\]\s?$/],
		['ArrowDown and Enter', async(page) => {
			await page.keyboard.press('ArrowDown');
			await page.keyboard.press('Enter');
		}, /^Hi \[mention group_id=5\]Anglers\[\/mention\]\s?$/],
		['a click', page => items(page).last().click(), /^Hi \[mention group_id=5\]Anglers\[\/mention\]\s?$/],
	]) {
		test(`${name} inserts the name and closes the list`, async({ page }) => {
			const { visits } = await start(page, answerWith([user(3, 'anna', { priority: 2 }), group(5, 'Anglers', { priority: 0 })]));

			await type(page, 'Hi @an');
			await expect(items(page)).toHaveCount(2);
			await choose(page);
			await expect(field(page)).toHaveValue(value);
			await expect(menu(page)).toBeHidden();
			await expect(field(page)).toBeFocused();
			expect(visits).toEqual([]);
		});
	}

	test('Escape closes the list and leaves the text', async({ page }) => {
		await start(page, answerWith([user(3, 'anna')]));
		await type(page, '@an');
		await expect(items(page)).toHaveCount(1);
		await page.keyboard.press('Escape');
		await expect(menu(page)).toBeHidden();
		await expect(field(page)).toHaveValue('@an');
		await expect(field(page)).toBeFocused();
	});

	test('Enter that ends an IME composition inserts nothing', async({ page }) => {
		await start(page, answerWith([user(3, 'anna')]));
		await type(page, '@an');
		await expect(items(page)).toHaveCount(1);
		const prevented = await field(page).evaluate((element) => {
			// Not for Tribute, which listens on the same element
			element.addEventListener('keydown', event => event.stopImmediatePropagation(), { once: true, capture: true });
			const event = new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true, cancelable: true });
			element.dispatchEvent(event);
			return event.defaultPrevented;
		});
		expect(prevented).toBe(false);
		await expect(field(page)).toHaveValue('@an');
	});

	test('shows and inserts a name as text, never as markup', async({ page }) => {
		await start(page, answerWith([user(3, 'an&lt;img src=x onerror=&quot;window.hacked=1&quot;&gt; &amp; co', { rank: '&lt;b&gt;Boss&lt;/b&gt;' })]));

		await type(page, '@an');
		const name = 'an<img src=x onerror="window.hacked=1"> & co';
		await expect(names(page)).toHaveText([name]);
		await expect(items(page).locator('.mention-rank')).toHaveText('<b>Boss</b>');
		await expect(items(page).locator('img')).toHaveCount(0);
		await page.keyboard.press('Enter');
		await expect(field(page)).toHaveValue(new RegExp(`^\\[mention user_id=3\\]${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\[/mention\\]`));
		expect(await page.evaluate(() => window.hacked)).toBeUndefined();
	});

	test('is still text without the item template', async({ page }) => {
		const mock = await board(page, PAGE, markup => markup.replace('data-id="mention-item"', 'data-id="gone"'));
		mock.answer(answerWith([user(3, 'an&lt;b&gt;x&lt;/b&gt;')]));
		await field(page).focus();
		await type(page, '@an');
		await expect(items(page)).toHaveText(['an<b>x</b>']);
		await expect(items(page).locator('b')).toHaveCount(0);
	});

	test('ranks as core does: exact match, then the summed priority, without the reader', async({ page }) => {
		await start(page, answerWith([
			user(2, 'an me', { priority: 9 }),
			user(4, 'andy', { priority: 3 }),
			user(3, 'anna', { priority: 2 }),
			user(3, 'anna', { priority: 2 }),
			{ ...user(9, 'an unknown'), type: 'x' },
			user(8, 'bob'),
			user(6, 'an', { priority: 0 }),
		]));

		await type(page, '@an');
		await expect(names(page)).toHaveText(['an', 'anna', 'andy']);
	});
});

test.describe('mentions cache', () => {
	test('narrows a complete answer down without asking again', async({ page }) => {
		const { requests } = await start(page, answerWith([user(3, 'anna'), user(4, 'andy')]));
		await type(page, '@an');
		await expect(items(page)).toHaveCount(2);
		await field(page).pressSequentially('d');
		await expect(names(page)).toHaveText(['andy']);
		await page.keyboard.press('Backspace');
		await expect(items(page)).toHaveCount(2);
		await settle(page);
		expect(keywords(requests)).toEqual(['an']);
	});

	test('asks again when the server had more names and too few of them match', async({ page }) => {
		const { requests } = await start(page,
			answerWith([user(3, 'anna'), user(4, 'andy'), user(5, 'andrea')], false),
			answerWith([user(4, 'andy'), user(5, 'andrea'), user(6, 'andreas')], false),
		);
		await type(page, '@an');
		await expect(items(page)).toHaveCount(3);
		await field(page).pressSequentially('d');
		await expect(names(page)).toHaveText(['andy', 'andrea', 'andreas']);
		// Three still match "an" and three is the limit, so the first answer will do
		await page.keyboard.press('Backspace');
		await expect(names(page)).toHaveText(['anna', 'andy', 'andrea']);
		await settle(page);
		expect(keywords(requests)).toEqual(['an', 'and']);
	});

	test('a newer lookup drops the one before it', async({ page }) => {
		const late = later(answerWith([user(3, 'anna'), user(5, 'andrew')], false));
		const { requests } = await start(page, late, answerWith([user(4, 'andy')]));
		await type(page, '@an');
		await expect.poll(() => requests.length).toBe(1);
		await field(page).pressSequentially('d');
		await expect(names(page)).toHaveText(['andy']);
		late.release();
		await settle(page);
		await expect(names(page)).toHaveText(['andy']);
		expect(keywords(requests)).toEqual(['an', 'and']);
	});

	// Known bug: the caches are plain objects, so "constructor" finds Object's own property instead of
	// a list of names. Make this a plain test() once mentions.js looks up own entries only.
	test.fail('finds names that are also JavaScript property names', async({ page }) => {
		const errors = [];
		page.on('pageerror', error => errors.push(error.message));
		await start(page, answerWith([user(3, 'constantin')], false), answerWith([user(4, 'constructor')]));
		await type(page, '@con');
		await expect(items(page)).toHaveCount(1);
		await field(page).fill('');
		await type(page, '@constructor');
		await expect(names(page)).toHaveText(['constructor']);
		expect(errors).toEqual([]);
	});
});

test.describe('mentions, nothing to show', () => {
	const row = page => menu(page).locator('li');

	for (const [name, response, text] of [
		['nobody has that name', answerWith([]), 'No match found'],
		['core redirected to the index', html('<title>Board index</title>'), 'Something went wrong when processing your request.'],
		['the server failed', json({}, 500), 'Something went wrong when processing your request.'],
		['the network failed', networkError(), 'Something went wrong when processing your request.'],
	]) {
		test(`says so when ${name}`, async({ page }) => {
			const { visits } = await start(page, response);
			await type(page, '@an');
			await expect(row(page)).toHaveText([text]);
			await expect(row(page)).toHaveAttribute('aria-disabled', 'true');
			await expect(page.locator('#c-announcer')).toHaveText(text);
			await expect(field(page)).not.toHaveAttribute('aria-activedescendant');
			expect(visits).toEqual([]);
		});
	}

	test('says so after 10 seconds without an answer, and works again after that', async({ page }) => {
		const { requests } = await start(page, hang(), answerWith([user(4, 'andy')]));
		await type(page, '@an');
		await expect.poll(() => requests.length).toBe(1);
		await advance(page, 7000);
		await expect(page.locator('#c-announcer')).toHaveText('');
		await advance(page, 4000);
		await expect(row(page)).toHaveText(['Your request timed out; please try again.']);
		await expect(page.locator('#c-announcer')).toHaveText('Your request timed out; please try again.');

		await field(page).pressSequentially('d');
		await expect(names(page)).toHaveText(['andy']);
	});
});

test.describe('mentions for screen readers', () => {
	test('the field points at the highlighted name while the list is open', async({ page }) => {
		await start(page, answerWith([user(3, 'anna', { priority: 2 }), user(4, 'andy')]));
		await expect(field(page)).toHaveAttribute('aria-autocomplete', 'list');
		await type(page, '@an');

		await expect(menu(page).getByRole('listbox')).toHaveId('message-mention-list');
		await expect(field(page)).toHaveAttribute('aria-controls', 'message-mention-list');
		await expect(field(page).locator('xpath=..')).toHaveAttribute('aria-owns', 'message-mention-list');
		await expect(active(page)).toHaveText(/anna/);
		await expect(field(page)).toHaveAttribute('aria-activedescendant', 'message-mention-list-0');
		await expect(items(page).first()).toHaveAttribute('aria-selected', 'true');

		await page.keyboard.press('ArrowDown');
		await expect(field(page)).toHaveAttribute('aria-activedescendant', 'message-mention-list-1');
		await expect(items(page).first()).toHaveAttribute('aria-selected', 'false');
		await expect(items(page).last()).toHaveAttribute('aria-selected', 'true');

		await page.keyboard.press('Escape');
		await expect(menu(page)).toBeHidden();
		await expect(field(page)).not.toHaveAttribute('aria-activedescendant');
		await expect(field(page)).not.toHaveAttribute('aria-controls');
	});
});
