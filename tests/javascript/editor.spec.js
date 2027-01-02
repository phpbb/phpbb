import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'editor.html';
const message = page => page.locator('#message');

/** Fill the message and select part of it: '[' and ']' in the text are the selection's ends */
const write = async(page, marked) => {
	const start = marked.indexOf('[');
	const end = marked.indexOf(']') - 1;
	await message(page).fill(marked.replace(/[[\]]/g, ''));
	await message(page).evaluate((field, range) => field.setSelectionRange(...range), [start, end]);
};
/** The message with '|' at both ends of the selection, or one at the caret */
const state = page => message(page).evaluate(({ value, selectionStart: start, selectionEnd: end }) =>
	value.slice(0, start) + '|' + (start === end ? '' : value.slice(start, end) + '|') + value.slice(end));

test.describe('BBCode buttons', () => {
	test('wrap the selection and keep it selected', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one [two] three');
		await page.getByRole('button', { name: 'Bold text' }).click();
		expect(await state(page)).toBe('one [b]|two|[/b] three');
		await expect(message(page)).toBeFocused();
	});

	test('put the caret between the tags without a selection', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one []three');
		await page.getByRole('button', { name: 'Ordered list' }).click();
		expect(await state(page)).toBe('one [list=]|[/list]three');
	});

	test('the list item goes in before a selection', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one [two] three');
		await page.getByRole('button', { name: 'List item' }).click();
		expect(await state(page)).toBe('one [*]|two| three');
	});

	test('a custom BBCode uses its own tags', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one [two]');
		await page.getByRole('button', { name: 'spoiler' }).click();
		expect(await state(page)).toBe('one [spoiler]|two|[/spoiler]');
	});

	test('can be undone', async({ page, browserName }) => {
		test.skip(browserName === 'webkit', 'Playwright\'s WebKit can\'t undo, not even typed text');
		await board(page, PAGE);
		await write(page, 'one [two]');
		await page.getByRole('button', { name: 'Bold text' }).click();
		await page.keyboard.press('ControlOrMeta+z');
		await expect(message(page)).toHaveValue('one two');
	});

	test('work without execCommand(), and announce the change', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one [two]');
		await page.evaluate(() => {
			document.execCommand = () => {
				throw new Error('Gone');
			};
			document.getElementById('message').addEventListener('input', () => {
				window.inputs = (window.inputs || 0) + 1;
			});
		});
		await page.getByRole('button', { name: 'Bold text' }).click();
		expect(await state(page)).toBe('one [b]|two|[/b]');
		expect(await page.evaluate(() => window.inputs)).toBe(1);
	});

	test('extensions find the globals of editor.js', async({ page }) => {
		await board(page, PAGE);
		expect(await page.evaluate(() => [window.form_name, window.text_name, window.bbtags[22], window.bbtags[23]]))
			.toEqual(['postform', 'message', '[spoiler]', '[/spoiler]']);
	});
});

test.describe('font size and colour', () => {
	const open = (page, name) => page.getByRole('button', { name, exact: true }).click();

	test('a size wraps the selection and closes its panel', async({ page }) => {
		await board(page, PAGE);
		await write(page, '[big]');
		await open(page, 'Font size');
		await expect(page.locator('#font-size-panel')).toBeVisible();
		await page.getByRole('button', { name: 'Large' }).click();
		expect(await state(page)).toBe('[size=150]|big|[/size]');
		await expect(page.locator('#font-size-panel')).toBeHidden();
		await expect(page.getByRole('button', { name: 'Font size' })).toHaveAttribute('aria-expanded', 'false');
	});

	test('a swatch wraps the selection', async({ page }) => {
		await board(page, PAGE);
		await write(page, '[red]');
		await open(page, 'Font colour');
		await page.getByRole('button', { name: 'Font colour #C53030' }).click();
		expect(await state(page)).toBe('[color=#C53030]|red|[/color]');
		await expect(page.locator('#font-colour-panel')).toBeHidden();
	});

	test('a custom colour goes in once the picker closes, not while it is moved', async({ page }) => {
		await board(page, PAGE);
		await write(page, '[green]');
		await open(page, 'Font colour');
		const fire = type => page.locator('[data-bbcode-colour-custom]').evaluate((picker, name) => {
			picker.value = '#0abc0d';
			picker.dispatchEvent(new Event(name, { bubbles: true }));
		}, type);
		await fire('input');
		await expect(message(page)).toHaveValue('green');
		await fire('change');
		expect(await state(page)).toBe('[color=#0ABC0D]|green|[/color]');
	});
});

test.describe('smilies and attachments', () => {
	test('a smiley goes in at the caret, with spaces', async({ page }) => {
		await board(page, PAGE);
		await write(page, 'one[]two');
		await page.locator('[data-insert-smiley]').click();
		expect(await state(page)).toBe('one :) |two');
	});

	test('"Place inline" inserts the attachment, unless its row is busy', async({ page }) => {
		await board(page, PAGE);
		await page.getByRole('button', { name: 'Place inline: busy.png' }).dispatchEvent('click');
		await expect(message(page)).toHaveValue('');
		await page.getByRole('button', { name: 'Place inline: tree.png' }).click();
		await expect(message(page)).toHaveValue('[attachment=0]tree.png[/attachment]');
	});

	test.describe('on a phone', () => {
		test.use({ hasTouch: true });

		test('a smiley leaves the keyboard down', async({ page }) => {
			// Desktop engines with touch still call the pointer fine
			await page.addInitScript(() => {
				const real = window.matchMedia.bind(window);
				window.matchMedia = query => (query === '(pointer: coarse)' ? { matches: true } : real(query));
			});
			await board(page, PAGE);
			// Typed and left by the tap itself: Chrome used to lose the caret then
			await message(page).click();
			await page.keyboard.type('onetwo');
			for (let i = 0; i < 3; i++) {
				await page.keyboard.press('ArrowLeft');
			}
			for (const expected of ['one :) |two', 'one :)  :) |two']) {
				await page.locator('[data-insert-smiley]').tap();
				expect(await state(page)).toBe(expected);
				await expect(message(page)).not.toBeFocused();
				await expect(message(page)).toBeEnabled();
			}
		});
	});
});

test.describe('quotes', () => {
	const DATA = 'post_id=12 time=1766000000 user_id=5';

	test('quote the whole post, decoded, on lines of its own', async({ page }) => {
		await board(page, PAGE);
		await page.getByRole('button', { name: 'Quote Ada' }).click();
		// The attributes come in the order the script sets them
		const value = await message(page).inputValue();
		expect(value).toBe('[quote=\'Ada "Countess" L\' time=1766000000 user_id=5 post_id=12]\nFirst line &amp; <b>\nsecond line\n[/quote]');
		expect(value.match(/\w+=\d+/g).sort().join(' ')).toBe(DATA);
	});

	test('quote only the text selected on the page', async({ page }) => {
		await board(page, PAGE);
		await page.evaluate(() => {
			const text = document.getElementById('review-text').firstChild;
			getSelection().setBaseAndExtent(text, 12, text, 23);
		});
		// A script click keeps the selection, as the mouse does on a real button
		await page.getByRole('button', { name: 'Quote Ada' }).dispatchEvent('click');
		await expect(message(page)).toHaveValue(/\]\nsecond line\n\[\/quote\]$/);
	});

	test('a short quote stays on one line, and a PM quote has no post id', async({ page }) => {
		const { visits } = await board(page, PAGE);
		await page.getByRole('link', { name: 'Quote Bob' }).click();
		await expect(message(page)).toHaveValue('[quote=Bob time=1765000000 user_id=6]Hi[/quote]');
		expect(page.url()).not.toContain('#postingbox');
		expect(visits).toEqual([]);
	});

	test('a short text of several lines goes on lines of its own', async({ page }) => {
		await board(page, PAGE);
		expect(await page.evaluate(() => window.generateQuote('a\nb', { author: 'Bob' }))).toBe('[quote=Bob]\na\nb\n[/quote]');
	});

	test('without the post\'s text nothing happens', async({ page }) => {
		await board(page, PAGE);
		await page.getByRole('button', { name: 'Quote Eve' }).click();
		await expect(message(page)).toHaveValue('');
	});

	test('without BBCode, the lines get a ">" and long ones are broken', async({ page }) => {
		const words = Array(30).fill('word').join(' ');
		await board(page, PAGE, markup => markup.replace('data-bbcode-enabled="1"', 'data-bbcode-enabled="0"').replace('>Hi<', `>Hi<br>${words}<`));
		await page.getByRole('link', { name: 'Quote Bob' }).click();
		await expect(message(page)).toHaveValue(`Bob wrote:\n> Hi\n> ${words.slice(0, 84)}\n> ${words.slice(84)}\n`);
	});

	for (const [author, quoted] of [
		['Bob', 'Bob'],
		['Bob C', '"Bob C"'],
		['O\'Neil', '"O\'Neil"'],
		['a]b', '"a]b"'],
		['say "hi"', '\'say "hi"\''],
		['\\', '"\\\\"'],
	]) {
		test(`the author ${author} is written as ${quoted}`, async({ page }) => {
			await board(page, PAGE);
			expect(await page.evaluate(name => window.generateQuote(' text ', { author: name }), author)).toBe(`[quote=${quoted}]text[/quote]`);
		});
	}
});

test.describe('inside [code]', () => {
	test('Tab inserts a tab, Shift+Tab leaves the field', async({ page }) => {
		await board(page, PAGE);
		await message(page).focus();
		await message(page).evaluate((field) => {
			field.value = '[code=php]a[/code]';
			field.setSelectionRange(11, 11);
		});
		await page.keyboard.press('Tab');
		expect(await state(page)).toBe('[code=php]a\t|[/code]');
		await page.keyboard.press('Shift+Tab');
		await expect(message(page)).not.toBeFocused();
	});

	test('Enter keeps the indentation', async({ page }) => {
		await board(page, PAGE);
		await message(page).focus();
		for (const [before, after] of [
			['[code]\n\t  a', '[code]\n\t  a\n\t  |'],
			['[CODE]  a', '[CODE]  a\n  |'],
			['[code]\na', '[code]\na\n|'],
		]) {
			await message(page).fill(before);
			await page.keyboard.press('Enter');
			expect(await state(page)).toBe(after);
		}
	});

	test('elsewhere Tab moves on', async({ page }) => {
		await board(page, PAGE);
		for (const text of ['plain', '[code]a[/code]']) {
			await message(page).fill(text);
			await page.keyboard.press('Tab');
			await expect(message(page)).not.toBeFocused();
			await expect(message(page)).toHaveValue(text);
		}
	});
});
