import { test, expect } from './test';
import { activate, board } from './helpers';

const PAGE = 'posts.html';
const long = page => page.locator('#post_details');
const height = box => box.evaluate(element => element.clientHeight);

test.describe('posts', () => {
	test('"Select all" selects the code', async({ page }) => {
		await board(page, PAGE);
		await page.getByRole('button', { name: 'Select all' }).click();
		expect(await page.evaluate(() => getSelection().toString())).toBe('first\nsecond');
	});

	test('a quote jumps to its post on this page', async({ page }) => {
		const { visits } = await board(page, PAGE);
		await page.locator('#quoted-here').click();
		expect(page.url()).toBe('http://board.test/posts.html#p2');
		expect(visits).toEqual([]);
	});

	test('a quote of a post elsewhere is a plain link', async({ page }) => {
		const { visits } = await board(page, PAGE);
		await page.locator('#quoted-elsewhere').click();
		await expect(page).toHaveTitle('Plain page');
		expect(visits.map(url => url.replace(/#.*/, ''))).toEqual(['/viewtopic.php?p=99']);
	});

	for (const [name, link, post, strip] of [
		['a hidden post', 'Display this post', '#p3', '#post_hidden3'],
		['a hidden post in the topic review', 'Display the reviewed post', '#pr4', '#post_hidden_pr4'],
	]) {
		test(`${name} opens in place and gets the focus`, async({ page }) => {
			const { visits } = await board(page, PAGE);
			await activate(page.getByRole('link', { name: link }));
			await expect(page.locator(post)).toBeVisible();
			await expect(page.locator(post)).toBeFocused();
			await expect(page.locator(strip)).toHaveCount(0);
			expect(visits).toEqual([]);
		});
	}

	test('a hidden post that isn\'t on the page is a plain link', async({ page }) => {
		await board(page, PAGE);
		await page.getByRole('link', { name: 'Display a missing post' }).click();
		await expect(page).toHaveTitle('Plain page');
	});

	test('view=unread gives the page the post\'s own address', async({ page }) => {
		await board(page, PAGE, markup => markup.replace('id="unread"', 'id="unread" data-url="/viewtopic.php?p=2&amp;amp;hilit=a#p2"'));
		expect(page.url()).toBe('http://board.test/viewtopic.php?p=2&hilit=a#p2');
	});
});

test.describe('height-limited boxes', () => {
	test('"Expand view" lifts the limit and puts it back', async({ page }) => {
		await board(page, PAGE);
		const button = page.locator('#expand');
		const limited = await height(long(page));
		await expect(button).toBeVisible();

		await button.click();
		await expect(button).toHaveAttribute('aria-expanded', 'true');
		expect(await height(long(page))).toBeGreaterThan(limited);
		await button.click();
		await expect(button).toHaveAttribute('aria-expanded', 'false');
		expect(await height(long(page))).toBe(limited);
	});

	test('a short box has no button and is no Tab stop, until it grows', async({ page }) => {
		await board(page, PAGE);
		await expect(long(page)).toHaveAttribute('tabindex', '0');
		await expect(page.locator('#expand-short')).toBeHidden();
		await expect(page.locator('#short')).not.toHaveAttribute('tabindex');

		await page.locator('#short p').evaluate((text) => {
			text.style.height = '2000px';
		});
		await expect(page.locator('#expand-short')).toBeVisible();
		await expect(page.locator('#short')).toHaveAttribute('tabindex', '0');
	});
});

test.describe('group colours', () => {
	const colour = (page, id) => page.locator(`#${id}`).evaluate(element => getComputedStyle(element).color);
	const setDark = (page, dark) => page.evaluate(on => document.documentElement.classList.toggle('dark', on), dark);
	/** WCAG contrast against slate-800, the dark theme's card */
	const contrast = (rgb) => {
		const luminance = (channels) => {
			const [r, g, b] = channels.map(v => v / 255).map(v => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
			return (0.2126 * r) + (0.7152 * g) + (0.0722 * b);
		};
		return (luminance(rgb.match(/\d+/g).map(Number)) + 0.05) / (luminance([30, 41, 59]) + 0.05);
	};

	test('are lifted to 4.5:1 in the dark theme and come back in the light one', async({ page }) => {
		await board(page, PAGE);
		const before = { admin: 'rgb(170, 0, 0)', 'bbcode-colour': 'rgb(0, 0, 139)' };
		for (const [id, own] of Object.entries(before)) {
			expect(await colour(page, id)).toBe(own);
		}
		const plain = await page.locator('#plain').getAttribute('style');

		await setDark(page, true);
		for (const [id, own] of Object.entries(before)) {
			await expect.poll(() => colour(page, id)).not.toBe(own);
			const lifted = contrast(await colour(page, id));
			expect(lifted).toBeGreaterThanOrEqual(4.5);
			// Just enough, not white
			expect(lifted).toBeLessThan(4.8);
		}
		// Red stays red
		const [r, g, b] = (await colour(page, 'admin')).match(/\d+/g).map(Number);
		expect(r).toBeGreaterThan(Math.max(g, b) + 50);
		// Already light enough, and without a colour of its own
		expect(await colour(page, 'light')).toBe('rgb(255, 255, 170)');
		expect(await page.locator('#plain').getAttribute('style')).toBe(plain);

		await setDark(page, false);
		for (const [id, own] of Object.entries(before)) {
			await expect.poll(() => colour(page, id)).toBe(own);
		}
	});

	test('of names added later are lifted too', async({ page }) => {
		await board(page, PAGE);
		await setDark(page, true);
		await page.evaluate(() => document.getElementById('p2').insertAdjacentHTML('beforeend',
			'<p><a class="username-coloured" id="late" style="color: #000000">Late</a></p>'));
		await expect.poll(async() => contrast(await colour(page, 'late'))).toBeGreaterThanOrEqual(4.5);
		// The name itself, not something around it
		await page.evaluate(() => document.getElementById('p2').insertAdjacentHTML('beforeend',
			'<a class="username-coloured" id="itself" style="color: #000000">Itself</a>'));
		await expect.poll(async() => contrast(await colour(page, 'itself'))).toBeGreaterThanOrEqual(4.5);
	});
});
