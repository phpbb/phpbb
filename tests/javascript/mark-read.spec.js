import { test, expect } from './test';
import { activate, advance, alertBox, board, coreException, expectAlert, hang, html, json, networkError, scrim } from './helpers';

const PAGE = 'mark-read.html';
const FORUMS = { id: '#mark-forums', url: '/index.php?hash=aaaa&mark=forums&mark_time=1' };
const TOPICS = { id: '#mark-topics', url: '/viewforum.php?hash=aaaa&f=2&mark=topics&mark_time=1' };

const marked = (text, extra) => json({
	NO_UNREAD_POSTS: 'No unread posts', UNREAD_POSTS: 'Unread posts', MESSAGE_TITLE: 'Information', MESSAGE_TEXT: text, ...extra,
});

test.describe('mark forums read', () => {
	test('shows every forum as read and renews the links', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		const next = '/index.php?hash=aaaa&mark=forums&mark_time=2';
		answer(marked('Forums marked read.', { U_MARK_FORUMS: next.replace(/&/g, '&amp;') }));

		await activate(page.locator(FORUMS.id));
		await expectAlert(page, 'Information', 'Forums marked read.');
		await expect(scrim(page)).toHaveCount(0);

		const forum = page.locator('#forum-status-2');
		await expect(forum).toHaveClass(/^row-item-link read bg-slate-100 /);
		await expect(forum).not.toHaveClass(/sky|font-bold/);
		await expect(forum).toHaveAttribute('title', 'No unread posts');
		await expect(forum.locator('[data-folder-label]')).toHaveText('No unread posts');
		await expect(page.locator('.row-item-link [data-unread-dot]')).toHaveCount(0);

		// "Forum locked" says nothing about unread posts, so it stays
		const locked = page.locator('#forum-status-3');
		await expect(locked).toHaveClass(/^row-item-link read /);
		await expect(locked).toHaveAttribute('title', 'Forum locked');
		await expect(locked.locator('[data-folder-label]')).toHaveText('Forum locked');

		await expect(page.locator('#subforum-4')).toHaveClass('subforum c-hit font-bold read');
		await expect(page.locator('#subforum-4')).toHaveAttribute('title', 'No unread posts');
		await expect(page.locator('#subforum-5')).toHaveAttribute('title', 'Link to forum');

		await expect(page.locator(FORUMS.id)).toHaveAttribute('href', next);
		await expect(page.locator('#mark-forums-menu')).toHaveAttribute('href', next);
		await expect(page.locator('[data-topic-unread]')).toHaveCount(2);

		await advance(page, 4000);
		await expect(alertBox(page)).toHaveCount(0);
		await expect(page.locator(FORUMS.id)).toBeFocused();
		expect(requests.map(({ url }) => url)).toEqual([FORUMS.url]);
		expect(visits).toEqual([]);
	});
});

test.describe('mark topics read', () => {
	test('shows every topic as read and renews the link', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		const next = '/viewforum.php?hash=aaaa&f=2&mark=topics&mark_time=2';
		answer(marked('Topics marked read.', { U_MARK_TOPICS: next }));

		await activate(page.locator(TOPICS.id));
		await expectAlert(page, 'Information', 'Topics marked read.');

		const topic = page.locator('#topic-1');
		await expect(topic).toHaveClass('w-10 h-10 bg-slate-100 text-slate-500');
		await expect(topic).toHaveAttribute('title', 'No unread posts');
		await expect(topic.locator('.sr-only')).toHaveText('No unread posts');
		// An announcement keeps its colour, a locked topic its status
		await expect(page.locator('#topic-2')).toHaveClass('w-10 h-10 bg-purple-100 text-purple-700');
		await expect(page.locator('#topic-2')).toHaveAttribute('title', 'Topic locked');

		await expect(page.locator('[data-topic-unread], [data-topic-unread] [data-unread-dot]')).toHaveCount(0);
		await expect(page.locator('#title-1')).toHaveAttribute('href', '/viewtopic.php?t=1');
		await expect(page.locator('#title-2')).toHaveAttribute('href', '/viewtopic.php?t=2');
		await expect(page.locator(TOPICS.id)).toHaveAttribute('href', next);
		await expect(page.locator('.row-item-link.unread')).toHaveCount(2);

		await advance(page, 4000);
		await expect(alertBox(page)).toHaveCount(0);
		expect(requests.map(({ url }) => url)).toEqual([TOPICS.url]);
		expect(visits).toEqual([]);
	});
});

for (const [name, link] of [['mark forums read', FORUMS], ['mark topics read', TOPICS]]) {
	test.describe(`${name}, failures`, () => {
		for (const [answerName, response] of [
			['an exception', coreException('No.', 403)],
			['an HTML page', html('<title>Login</title>')],
			['a network failure', networkError()],
		]) {
			test(`follows the link after ${answerName}`, async({ page }) => {
				const { answer, visits } = await board(page, PAGE);
				answer(response);

				await activate(page.locator(link.id));
				await expect(page).toHaveTitle('Plain page');
				expect(visits).toEqual([link.url]);
			});
		}

		test('times out with a message, is sent once and changes nothing', async({ page }) => {
			const { answer, requests, visits } = await board(page, PAGE);
			const before = await page.locator('main').innerHTML();
			answer(hang());

			await activate(page.locator(link.id));
			await expect(scrim(page)).toHaveCount(1);
			await page.locator(link.id).press('Enter');
			await advance(page, 60000);
			await expectAlert(page, 'Error', 'Request timed out.');
			await expect(scrim(page)).toHaveCount(0);
			expect(await page.locator('main').innerHTML()).toBe(before);
			expect(requests).toHaveLength(1);
			expect(visits).toEqual([]);
		});
	});
}
