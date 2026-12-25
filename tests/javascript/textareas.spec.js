import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'textareas.html';
const lines = count => Array(count).fill('text').join('\n');
const height = field => field.evaluate(element => Math.round(element.getBoundingClientRect().height));

test.use({ viewport: { width: 1280, height: 900 } });

test.describe('growing textareas', () => {
	for (const [id, limit] of [['message', 500], ['reason', 250]]) {
		test(`#${id} grows with its text up to ${limit}px and goes back when emptied`, async({ page }) => {
			await board(page, PAGE);
			const field = page.locator(`#${id}`);
			const start = await height(field);

			await field.fill(lines(1));
			expect(await height(field)).toBe(start);

			let count = 1;
			while (await height(field) === start) {
				await field.fill(lines(++count));
			}
			expect(await height(field)).toBeLessThan(limit);
			expect(await field.evaluate(element => element.scrollHeight - element.clientHeight)).toBeLessThanOrEqual(1);

			await field.fill(lines(200));
			expect(await height(field)).toBe(limit);

			// Never smaller while there is text
			await field.fill(lines(2));
			expect(await height(field)).toBe(limit);
			await field.fill('');
			expect(await height(field)).toBe(start);
		});
	}

	test('no-auto-resize keeps its height', async({ page }) => {
		await board(page, PAGE);
		const field = page.locator('#fixed');
		const start = await height(field);

		await field.fill(lines(50));
		expect(await height(field)).toBe(start);
	});

	test('text a script put in counts once the field gets the focus', async({ page }) => {
		await board(page, PAGE);
		const field = page.locator('#reason');
		const start = await height(field);

		await field.evaluate((element, value) => {
			element.value = value;
		}, lines(8));
		expect(await height(field)).toBe(start);
		await field.focus();
		expect(await height(field)).toBeGreaterThan(start);
	});

	test('a size the reader dragged stays', async({ page }) => {
		await board(page, PAGE);
		const field = page.locator('#reason');

		await field.fill(lines(1));
		await field.evaluate((element) => {
			element.style.height = '400px';
		});
		await field.fill(lines(200));
		expect(await height(field)).toBe(400);
	});

	// Known bug: grow() takes the focus on an empty field for emptying it. Make this a plain test()
	// once theme.js resets the height on input only.
	test.fail('a size the reader dragged stays when an empty field gets the focus', async({ page }) => {
		await board(page, PAGE);
		const field = page.locator('#reason');

		await field.evaluate((element) => {
			element.style.height = '200px';
		});
		await field.focus();
		expect(await height(field)).toBe(200);
	});

	test.describe('in a low window', () => {
		test.use({ viewport: { width: 1280, height: 600 } });

		test('leaves 200px of the window', async({ page }) => {
			await board(page, PAGE);
			await page.locator('#message').fill(lines(200));
			expect(await height(page.locator('#message'))).toBe(400);
		});
	});

	test.describe('in a very low window', () => {
		test.use({ viewport: { width: 1280, height: 450 } });

		test('does nothing', async({ page }) => {
			await board(page, PAGE);
			const field = page.locator('#reason');
			const start = await height(field);

			await field.fill(lines(50));
			expect(await height(field)).toBe(start);
		});
	});
});

test.describe('quick reply', () => {
	test('is one line at rest, opens on focus, and collapses again only when empty', async({ page }) => {
		await board(page, PAGE);
		const field = page.locator('#qr_message');
		const buttons = page.locator('[data-keep-focus]');
		const rest = await height(field);
		await expect(buttons).toBeHidden();

		await field.focus();
		await expect(buttons).toBeVisible();
		await field.fill(lines(12));
		const grown = await height(field);
		expect(grown).toBeGreaterThan(rest);

		await page.locator('#fixed').focus();
		await expect(buttons).toBeVisible();
		expect(await height(field)).toBe(grown);

		await field.fill('');
		await page.locator('#fixed').focus();
		await expect(buttons).toBeHidden();
		await expect.poll(() => height(field)).toBe(rest);
	});
});
