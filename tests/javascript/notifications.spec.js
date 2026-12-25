import { test, expect } from './test';
import { activate, board, html, json, networkError } from './helpers';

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

		await activate(row(page, 0).locator('.mark_read'));
		await expect(row(page, 0)).not.toHaveAttribute('data-notification-unread');
		await expect(row(page, 0).locator('.mark_read')).toHaveCount(0);
		const link = row(page, 0).locator('a');
		await expect(link).toHaveAttribute('href', '/viewtopic.php?p=1');
		await expect(link).toBeFocused();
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

	test('an unread one is marked read on the way to its page', async({ page, browserName }) => {
		const { requests, visits } = await openPanel(page, json({ success: true }));
		await activate(row(page, 1).locator('a').first());
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/viewtopic.php?p=2']);
		// Playwright's Firefox (132) ignores fetch()'s keepalive, so leaving the page can drop the request
		if (browserName !== 'firefox') {
			await expect.poll(() => requests.map(({ url }) => url)).toEqual(['/index.php?mark_notification=2']);
		}
	});
});
