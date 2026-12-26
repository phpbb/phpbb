import { test, expect } from './test';
import { activate, atOnce, board, hang, html, json, later, networkError } from './helpers';

const PAGE = 'data-ajax.html';
const row = (page, index) => page.locator('.notification-list li').nth(index);
const badge = page => page.locator('[data-notification-count]');

const openPanel = async(page, ...answers) => {
	const mock = await board(page, PAGE);
	mock.answer(...answers);
	await activate(page.locator('#notification-button'));
	return mock;
};

test.describe('notifications', () => {
	test('the dot marks one read in place', async({ page }) => {
		const { requests, visits } = await openPanel(page, json({ success: true }));
		const title = index => row(page, index).locator('.notification-title');
		const colour = index => title(index).evaluate(element => getComputedStyle(element).color);
		const unread = await colour(0);

		await activate(row(page, 0).locator('.mark_read'));
		await expect(row(page, 0)).not.toHaveAttribute('data-notification-unread');
		await expect(row(page, 0).locator('.mark_read')).toHaveCount(0);
		const link = row(page, 0).locator('a');
		await expect(link).toHaveAttribute('href', '/viewtopic.php?p=1');
		await expect(link).toBeFocused();
		// The title gets the colour of a read one
		await expect(title(0)).not.toHaveAttribute('data-ink-read');
		expect(await colour(0)).not.toBe(unread);
		expect(await colour(1)).toBe(unread);
		await expect(row(page, 1)).toHaveAttribute('data-notification-unread');
		await expect(badge(page)).toHaveText('2');
		await expect(page).toHaveTitle('(2) Welcome to phpBB');
		expect(requests.map(({ url }) => url)).toEqual(['/index.php?mark_notification=1']);
		expect(visits).toEqual([]);
	});

	test('the last one takes the badge and the count in the title with it', async({ page }) => {
		await openPanel(page, json({ success: true }));
		await badge(page).evaluate((element) => {
			element.textContent = '1';
		});

		await activate(row(page, 0).locator('.mark_read'));
		await expect(badge(page)).toHaveCount(0);
		await expect(page).toHaveTitle('Welcome to phpBB');
	});

	for (const [name, response] of [['an error', html('', 500)], ['a network failure', networkError()]]) {
		test(`the dot works as a plain link after ${name}`, async({ page }) => {
			const { visits } = await openPanel(page, response);
			await activate(row(page, 0).locator('.mark_read'));
			await expect(page).toHaveTitle('Plain page');
			expect(visits).toEqual(['/index.php?mark_notification=1']);
		});
	}

	test('an unread one is marked read on the way to its page', async({ page }) => {
		const { requests, visits } = await openPanel(page, json({ success: true }));
		await activate(row(page, 1).locator('a').first());
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/viewtopic.php?p=2']);
		await expect.poll(() => requests.map(({ url }) => url)).toEqual(['/index.php?mark_notification=2']);
	});

	// Firefox before 133
	test.describe('without keepalive', () => {
		test.beforeEach(({ page }) => page.addInitScript(() => {
			delete Request.prototype.keepalive;
		}));

		test('the page waits until it is marked read', async({ page }) => {
			const answer = later(json({ success: true }));
			const { requests, visits } = await openPanel(page, answer);
			await atOnce(page, async() => {
				await activate(row(page, 1).locator('a').first());
				await expect.poll(() => requests.length).toBe(1);
				expect(visits).toEqual([]);
				answer.release();
				await expect(page).toHaveTitle('Plain page');
			});
			expect(visits).toEqual(['/viewtopic.php?p=2']);
		});

		for (const [name, response] of [['a failure', networkError()], ['a second without an answer', hang()]]) {
			test(`the page opens after ${name}`, async({ page }) => {
				const { visits } = await openPanel(page, response);
				await activate(row(page, 1).locator('a').first());
				await expect(page).toHaveTitle('Plain page');
				expect(visits).toEqual(['/viewtopic.php?p=2']);
			});
		}

		test('a click for a new tab is left to the browser', async({ page }) => {
			const { requests, visits } = await openPanel(page, json({ success: true }));
			const prevented = await row(page, 1).locator('a').first().evaluate((link) => {
				let result = null;
				window.addEventListener('click', (event) => {
					result = event.defaultPrevented;
					event.preventDefault();
				}, { once: true });
				link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true }));
				return result;
			});
			expect(prevented).toBe(false);
			await expect.poll(() => requests.length).toBe(1);
			expect(visits).toEqual([]);
		});
	});
});
