import { test, expect } from './test';
import {
	activate, advance, alertBox, board, confirmBox, coreConfirm, coreMessage, expectAlert, fixture, json, scrim,
} from './helpers';
import { closeAlert, closedState, CONFIRM_ACTION, DELETE_URL, LINKS, PAGE, pageState, run } from './data-ajax';

const [SUBSCRIBE, BOOKMARK, BUMP, REMOVE, FRIEND, MARK_ALL_READ] = LINKS;
const FOE = { url: '/ucp.php?i=zebra&mode=foes&add=someone' };
const TOPIC = '/viewtopic.php?f=2&amp;t=1';

/** meta_refresh() for an AJAX request; core sends the URL with &amp; or & */
const refresh = (url, time = 3) => ({ REFRESH_DATA: { time, url } });

/** The label has to change in all three places Icon() puts it, for sighted and screen reader users */
const expectToggle = async(link, { label, on, icon, off }) => {
	await expect(link).toHaveAttribute('title', label);
	await expect(link.locator('.o-icon')).toHaveAttribute('title', label);
	await expect(link.locator('.sr-only')).toHaveText(label);
	await expect(link).toHaveClass(on ? /border-brand-600 bg-brand-50/ : /border-slate-200 bg-white/);
	await expect(link).not.toHaveClass(on ? /border-slate-200|bg-white/ : /border-brand-600|bg-brand-50/);
	await expect(link.locator('.o-icon')).toHaveClass(new RegExp(`(^| )${icon}( |$)`));
	await expect(link.locator('.o-icon')).not.toHaveClass(new RegExp(`(^| )${off}( |$)`));
};

/** A second copy of a link, as an extension or another toolbar can add */
const duplicate = (page, selector) => page.locator(selector).evaluate((link) => {
	document.querySelector('main').append(link.cloneNode(true));
});

test.describe('data-ajax toggle_link', () => {
	const ON = { label: 'Unsubscribe topic', on: true, icon: 'fa-bell', off: 'fa-bell-slash' };
	const OFF = { label: 'Subscribe topic', on: false, icon: 'fa-bell-slash', off: 'fa-bell' };

	test('switches the link over and back again', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		const link = page.locator('.watch-topic-link');
		const unwatch = '/viewtopic.php?t=1&unwatch=topic&hash=aaaa';
		answer(coreMessage('Subscribed.', refresh(TOPIC)), coreMessage('Unsubscribed.', refresh(TOPIC)));

		await expectToggle(link, OFF);
		await activate(link);
		await expectAlert(page, 'Information', 'Subscribed.');
		await expect(scrim(page)).toHaveCount(0);
		await closeAlert(page);
		await expect(link).toBeFocused();
		await expectToggle(link, ON);
		await expect(link).toHaveAttribute('href', unwatch);

		await activate(link);
		await expectAlert(page, 'Information', 'Unsubscribed.');
		await closeAlert(page);
		await expectToggle(link, OFF);
		await expect(link).toHaveAttribute('href', SUBSCRIBE.url);

		expect(requests.map(({ url }) => url)).toEqual([SUBSCRIBE.url, unwatch]);
		// Without data-refresh the page stays, although core sends REFRESH_DATA
		expect(visits).toEqual([]);
	});

	test('switches every link in data-update-all', async({ page }) => {
		const { answer } = await board(page, PAGE);
		await duplicate(page, '.watch-topic-link');
		answer(coreMessage('Subscribed.'));

		await activate(page.locator('.watch-topic-link').first());
		await expectAlert(page, 'Information', 'Subscribed.');
		await expectToggle(page.locator('.watch-topic-link').first(), ON);
		await expectToggle(page.locator('.watch-topic-link').last(), ON);
	});
});

test.describe('data-ajax alt_text', () => {
	const ON = { label: 'Remove from bookmarks', on: true, icon: 'fas', off: 'far' };
	const OFF = { label: 'Bookmark topic', on: false, icon: 'far', off: 'fas' };

	test('switches the label over and back again on the same URL', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		const link = page.locator('.bookmark-link');
		answer(coreMessage('Bookmarked.', refresh(TOPIC)), coreMessage('Bookmark removed.', refresh(TOPIC)));

		await expectToggle(link, OFF);
		await activate(link);
		await expectAlert(page, 'Information', 'Bookmarked.');
		await closeAlert(page);
		await expect(link).toBeFocused();
		await expectToggle(link, ON);

		await activate(link);
		await expectAlert(page, 'Information', 'Bookmark removed.');
		await closeAlert(page);
		await expectToggle(link, OFF);

		expect(requests.map(({ url }) => url)).toEqual([BOOKMARK.url, BOOKMARK.url]);
		expect(visits).toEqual([]);
	});

	test('switches every link in data-update-all', async({ page }) => {
		const { answer } = await board(page, PAGE);
		await duplicate(page, '.bookmark-link');
		answer(coreMessage('Bookmarked.'));

		await activate(page.locator('.bookmark-link').first());
		await expectAlert(page, 'Information', 'Bookmarked.');
		await expectToggle(page.locator('.bookmark-link').first(), ON);
		await expectToggle(page.locator('.bookmark-link').last(), ON);
	});
});

test.describe('data-ajax true', () => {
	test('shows the message, closes it by itself and stays on the page', async({ page }) => {
		const { answer, visits } = await board(page, PAGE);
		const before = await closedState(page, BUMP.menu);
		answer(coreMessage('Topic bumped.', refresh(TOPIC)));

		await run(page, BUMP);
		await expectAlert(page, 'Information', 'Topic bumped.');
		await advance(page, 4000);
		await expect(alertBox(page)).toHaveCount(0);

		await expect(page.locator(BUMP.menu)).toBeFocused();
		expect(await closedState(page, BUMP.menu)).toBe(before);
		expect(visits).toEqual([]);
	});
});

test.describe('data-ajax zebra', () => {
	for (const [name, link] of [['friend', FRIEND], ['foe', FOE]]) {
		test(`adding a ${name} replaces the links with the message and focuses it`, async({ page }) => {
			const { answer, requests, visits } = await board(page, PAGE);
			const message = page.locator('main p');
			answer(json({
				success: true, MESSAGE_TITLE: 'Information', MESSAGE_TEXT: 'List updated.', ...refresh('/ucp.php?i=zebra'),
			}));

			await run(page, link);
			await expectAlert(page, 'Information', 'List updated.');
			await expect(page.locator('a[data-ajax="zebra"]')).toHaveCount(0);
			await expect(message).toHaveText('List updated.');

			await closeAlert(page);
			await expect(message).toBeFocused();
			expect(requests.map(({ url }) => url)).toEqual([link.url]);
			expect(visits).toEqual([]);
		});
	}
});

test.describe('data-ajax notification.mark_all_read', () => {
	test('marks the list read and clears the counts', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		await expect(page.locator('[data-notification-unread]')).toHaveCount(2);
		answer(json({ success: true, MESSAGE_TITLE: 'Information', MESSAGE_TEXT: 'All notifications marked read.' }));

		await run(page, MARK_ALL_READ);
		await expectAlert(page, 'Information', 'All notifications marked read.');
		await expect(page.locator('[data-notification-unread]')).toHaveCount(0);
		await expect(page.locator('a.mark_read')).toHaveCount(0);
		await expect(page.locator('.notification-list li')).toHaveCount(2);
		await expect(page.locator('.notification-list li').first()).toHaveClass(/bg-white/);
		await expect(page.locator('[data-notification-count]')).toHaveCount(0);
		await expect(page).toHaveTitle('Welcome to phpBB');

		await closeAlert(page);
		await expect(scrim(page)).toHaveCount(0);
		await expect(page.locator(MARK_ALL_READ.menu)).toBeFocused();
		expect(requests).toHaveLength(1);
		expect(visits).toEqual([]);
	});
});

test.describe('data-ajax confirm dialog', () => {
	const openConfirm = async(page, ...answers) => {
		const mock = await board(page, PAGE);
		mock.before = await closedState(page, REMOVE.menu);
		mock.answer(coreConfirm(fixture('confirm-delete.html'), CONFIRM_ACTION), ...answers);
		await run(page, REMOVE);
		await expect(confirmBox(page)).toBeVisible();
		return mock;
	};
	const yes = page => confirmBox(page).locator('button[name="confirm"]:visible');

	test('is named by the question and starts on No', async({ page }) => {
		await openConfirm(page);

		const dialog = page.getByRole('alertdialog', { name: 'Delete topic' });
		await expect(dialog).toHaveAccessibleDescription('Are you sure you want to delete this topic?');
		await expect(dialog.getByRole('button', { name: 'No' })).toBeFocused();
		await expect(scrim(page)).toHaveCount(0);
	});

	test('Yes posts the form, then the page follows core once the message closes', async({ page }) => {
		const { requests, visits } = await openConfirm(page, coreMessage('Topic deleted.', refresh('/viewforum.php?f=2&amp;start=0')));

		await confirmBox(page).locator('#delete_reason').fill('Spam');
		await activate(yes(page));
		await expectAlert(page, 'Information', 'Topic deleted.');
		await expect(confirmBox(page)).toHaveCount(0);
		expect(requests.map(({ method, url }) => [method, url])).toEqual([['GET', DELETE_URL], ['POST', CONFIRM_ACTION]]);
		expect(requests[1].body).toMatch(/name="confirm"\r\n\r\nYes\r\n/);
		expect(requests[1].body).toMatch(/name="delete_reason"\r\n\r\nSpam\r\n/);
		expect(requests[1].body).not.toContain('name="cancel"');
		expect(visits).toEqual([]);

		await page.keyboard.press('Escape');
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/viewforum.php?f=2&start=0']);
	});

	test('the page follows core by itself after the time core sent', async({ page }) => {
		const { visits } = await openConfirm(page, coreMessage('Topic deleted.', refresh('/viewforum.php?f=2', 10)));

		await activate(yes(page));
		await expectAlert(page, 'Information', 'Topic deleted.');
		await advance(page, 7000);
		await expectAlert(page, 'Information', 'Topic deleted.');
		expect(visits).toEqual([]);

		// The last 3 seconds in real time: advance() can't read the clock of a page that is leaving
		await expect(page).toHaveTitle('Plain page', { timeout: 10000 });
		expect(visits).toEqual(['/viewforum.php?f=2']);
	});

	test('the page follows core at once without a message', async({ page }) => {
		const { visits } = await openConfirm(page, json(refresh('/viewforum.php?f=2')));

		await activate(yes(page));
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/viewforum.php?f=2']);
	});

	for (const [name, dismiss] of [
		['No', page => activate(confirmBox(page).locator('button[name="cancel"]'))],
		['Escape', page => page.keyboard.press('Escape')],
		['a click on the backdrop', page => page.mouse.click(5, 5)],
	]) {
		test(`${name} closes it and sends nothing`, async({ page }) => {
			const { before, requests, visits } = await openConfirm(page);

			await dismiss(page);
			await expect(confirmBox(page)).toHaveCount(0);
			await expect(page.locator(REMOVE.menu)).toBeFocused();
			expect(await pageState(page)).toBe(before);
			expect(requests).toHaveLength(1);
			expect(visits).toEqual([]);
		});
	}

	test('a click inside keeps it open', async({ page }) => {
		await openConfirm(page);

		await confirmBox(page).locator('#confirm_text').click();
		await expect(confirmBox(page)).toBeVisible();
	});
});

test.describe('data-ajax links and modified clicks', () => {
	test('a click with a modifier is left to the browser', async({ page }) => {
		const { requests } = await board(page, PAGE);

		// Dispatched, not clicked: a real one opens a tab or a download, depending on the browser
		const handled = await page.locator('.bookmark-link').evaluate(link => ['ctrlKey', 'metaKey', 'shiftKey', 'altKey'].map((key) => {
			let prevented = null;
			window.addEventListener('click', (event) => {
				prevented = event.defaultPrevented;
				event.preventDefault();
			}, { once: true });
			link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, [key]: true }));
			return prevented;
		}));

		expect(handled).toEqual([false, false, false, false]);
		await expect(scrim(page)).toHaveCount(0);
		expect(requests).toEqual([]);
	});
});
