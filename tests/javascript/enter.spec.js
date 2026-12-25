import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'enter.html';
const pressed = posts => [...new URLSearchParams(posts[0]).keys()].pop();

test.describe('Enter', () => {
	for (const [id, key] of [['subject', 'ControlOrMeta+Enter'], ['message', 'ControlOrMeta+Enter'], ['message', 'Control+Enter']]) {
		test(`${key} in #${id} submits the post`, async({ page }) => {
			const { posts } = await board(page, PAGE);
			await page.locator(`#${id}`).press(key);
			await expect(page).toHaveTitle('Plain page');
			expect(pressed(posts)).toBe('post');
		});
	}

	// The email field names its button
	test('in a field with data-enter-click presses that button', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await page.locator('#email').press('Enter');
		await expect(page).toHaveTitle('Plain page');
		expect(pressed(posts)).toBe('submit');
	});

	test('elsewhere in a form is the browser\'s', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await page.locator('#plain').press('Enter');
		await expect(page).toHaveTitle('Plain page');
		expect([...new URLSearchParams(posts[0]).keys()]).toContain('delete');
	});

	for (const [id, where] of [
		['subject', 'a posting field'],
		['notify', 'a posting checkbox'],
		['to_topic_id', 'a field with data-enter-none'],
		['mark', 'a checkbox of a form with several buttons'],
	]) {
		test(`in ${where} does nothing`, async({ page }) => {
			const { visits } = await board(page, PAGE);
			// Whether a script cancelled the key: the browser would submit only if not
			await page.evaluate(() => window.addEventListener('keydown', (event) => {
				window.cancelled = event.defaultPrevented;
			}));
			await page.locator(`#${id}`).press('Enter');
			expect(await page.evaluate(() => window.cancelled)).toBe(true);
			expect(visits).toEqual([]);
		});
	}

	test('in a checkbox of core\'s question is left to the browser', async({ page }) => {
		await board(page, PAGE);
		await page.evaluate(() => {
			document.getElementById('confirm').addEventListener('submit', event => event.preventDefault());
			window.addEventListener('keydown', (event) => {
				window.cancelled = event.defaultPrevented;
			});
		});
		await page.locator('#delete_permanent').press('Enter');
		expect(await page.evaluate(() => window.cancelled)).toBe(false);
	});

	test('in a textarea starts a new line', async({ page }) => {
		await board(page, PAGE);
		await page.locator('#message').press('Enter');
		await expect(page.locator('#message')).toHaveValue('\n');
	});
});

test('a mouse press on the quick reply\'s button leaves the focus in the field', async({ page }) => {
	const { posts } = await board(page, PAGE);
	const field = page.locator('#qr_message');
	await field.focus();
	await page.locator('#qr_submit').hover();
	await page.mouse.down();
	await expect(field).toBeFocused();
	await page.mouse.up();
	await expect(page).toHaveTitle('Plain page');
	expect(pressed(posts)).toBe('post');
});

// Before Chrome 105, Firefox 121 and Safari 15.4
test.describe('without :has()', () => {
	test.beforeEach(({ page }) => page.addInitScript(() => {
		const real = CSS.supports.bind(CSS);
		CSS.supports = (...args) => !args[0].includes(':has(') && real(...args);
	}));

	test('a tile shows that its box is ticked or focused', async({ page }) => {
		await board(page, PAGE);
		const tile = page.locator('#tile');
		await expect(tile).not.toHaveAttribute('data-has-checked');
		await page.locator('#tile-box').focus();
		await page.keyboard.press('Space');
		await expect(tile).toHaveAttribute('data-has-checked', '');
		await expect(tile).toHaveAttribute('data-has-focus', '');
		await page.locator('#plain').focus();
		await expect(tile).not.toHaveAttribute('data-has-focus');
		await expect(tile).toHaveAttribute('data-has-checked', '');
	});

	test('the quick reply knows whether it has text', async({ page }) => {
		await board(page, PAGE);
		const card = page.locator('[data-qr-group]');
		await page.locator('#qr_message').fill('text');
		await expect(card).toHaveAttribute('data-filled', '');
		await page.locator('#qr_message').fill('');
		await expect(card).not.toHaveAttribute('data-filled');
	});
});
