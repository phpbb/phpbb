import { test, expect } from './test';
import {
	activate, advance, alertBox, board, confirmBox, coreConfirm, coreException, coreMessage, expectAlert,
	fixture, hang, html, json, networkError, scrim,
} from './helpers';

const PAGE = 'data-ajax.html';
const CONFIRM_ACTION = '/mcp.php?t=1&quickmod=1&action=delete_topic&confirm_key=KEY';
const DELETE_URL = '/mcp.php?t=1&quickmod=1&action=delete_topic';
const TIMEOUT = 60000;

/** One link per data-ajax type. menu: the button that opens its panel, which gets the focus back */
const LINKS = [
	{ type: 'toggle_link', url: '/viewtopic.php?t=1&watch=topic&hash=aaaa' },
	{ type: 'alt_text', url: '/viewtopic.php?t=1&bookmark=1&hash=aaaa' },
	{ type: 'true', url: '/viewtopic.php?t=1&bump=topic&hash=aaaa', menu: '#topic-tools-button' },
	{ type: 'true with data-refresh', url: DELETE_URL, menu: '#quickmod-button' },
	{ type: 'zebra', url: '/ucp.php?i=zebra&add=someone' },
	{ type: 'notification.mark_all_read', url: '/index.php?mark_notification=all', menu: '#notification-button' },
];

/** Answers that aren't core's JSON: the link must work as a plain link */
const UNUSABLE = [
	['an HTML page', html('<!DOCTYPE html><title>Login</title>')],
	['an empty answer', html('')],
	['JSON null', json(null)],
	['an HTML error page', html('<h1>Fatal error</h1>', 500)],
	['a JSON error without a message', json({ error: 1 }, 500)],
	['a JSON error with an empty message', json({ message: '' }, 500)],
	['a network failure', networkError()],
];

const run = async(page, { url, menu }) => {
	if (menu) {
		await activate(page.locator(menu));
	}
	await activate(page.locator(`a[data-ajax][href="${url}"]`));
};

/** Everything a data-ajax callback may change; a failed action must leave it as it was */
const pageState = page => page.evaluate(() => JSON.stringify([
	document.title,
	document.querySelector('main').innerHTML.replace(/ (aria-expanded|style)="[^"]*"/g, ''),
	document.querySelector('.notification-list').innerHTML,
	document.querySelector('#notification-button').innerHTML,
]));

/** The panels open and close on the way, which is not a change made by the action */
const closedState = async(page, menu) => {
	if (menu) {
		await expect(page.locator(menu)).toHaveAttribute('aria-expanded', 'false');
	}
	return pageState(page);
};

const closeAlert = async(page) => {
	await page.keyboard.press('Escape');
	await expect(alertBox(page)).toHaveCount(0);
};

for (const link of LINKS) {
	test.describe(`data-ajax ${link.type}`, () => {
		test('shows an exception from core, changes nothing and can be tried again', async({ page }) => {
			const { answer, requests, visits } = await board(page, PAGE);
			const before = await closedState(page, link.menu);
			answer(coreException('You are not authorised.', 403), coreException('Still not.', 500));

			await run(page, link);
			await expectAlert(page, 'Error', 'You are not authorised.');
			await expect(scrim(page)).toHaveCount(0);
			await closeAlert(page);

			await expect(page.locator(link.menu || `a[href="${link.url}"]`)).toBeFocused();
			expect(await closedState(page, link.menu)).toBe(before);

			await run(page, link);
			await expectAlert(page, 'Error', 'Still not.');
			expect(requests.map(request => request.url)).toEqual([link.url, link.url]);
			expect(requests[0].headers['x-requested-with']).toBe('XMLHttpRequest');
			expect(visits).toEqual([]);
		});

		test('times out after 60 seconds, once, and changes nothing', async({ page }) => {
			const { answer, requests, visits } = await board(page, PAGE);
			const before = await closedState(page, link.menu);
			answer(hang());

			await run(page, link);
			await expect(scrim(page)).toHaveCount(1);
			await advance(page, TIMEOUT - 5000);
			await expect(scrim(page)).toHaveCount(1);
			await expect(alertBox(page)).toHaveCount(0);

			await advance(page, 5000);
			await expectAlert(page, 'Error', 'Request timed out.');
			await expect(scrim(page)).toHaveCount(0);
			await closeAlert(page);

			// The scrim's own safety net runs 5 seconds later and must not report it again
			await advance(page, 10000);
			await expect(alertBox(page)).toHaveCount(0);

			expect(await closedState(page, link.menu)).toBe(before);
			expect(requests).toHaveLength(1);
			expect(visits).toEqual([]);
		});

		for (const [name, response] of UNUSABLE) {
			test(`follows the link after ${name}`, async({ page }) => {
				const { answer, requests, visits } = await board(page, PAGE);
				answer(response);

				await run(page, link);
				await expect(page).toHaveTitle('Plain page');
				expect(visits).toEqual([link.url]);
				expect(requests).toHaveLength(1);
			});
		}
	});
}

test.describe('data-ajax while a request is running', () => {
	test('a second Enter does not send it again', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		answer(hang());
		const link = page.locator('.bookmark-link');

		await activate(link);
		await expect(scrim(page)).toHaveCount(1);
		await link.press('Enter');
		await activate(page.locator('.watch-topic-link'));

		await expect(scrim(page)).toHaveCount(1);
		expect(requests).toHaveLength(1);
		expect(visits).toEqual([]);
	});
});

test.describe('data-ajax messages from core', () => {
	test('a warning stays until it is closed, a notice closes by itself', async({ page }) => {
		const { answer } = await board(page, PAGE);
		const bump = LINKS[2];
		answer(
			coreMessage('You cannot bump this topic.', { S_USER_WARNING: true, S_USER_NOTICE: false }),
			coreMessage('Topic bumped.'),
		);

		await run(page, bump);
		await expectAlert(page, 'Information', 'You cannot bump this topic.');
		await advance(page, 30000);
		await expectAlert(page, 'Information', 'You cannot bump this topic.');
		await closeAlert(page);

		await run(page, bump);
		await expectAlert(page, 'Information', 'Topic bumped.');
		await advance(page, 4000);
		await expect(alertBox(page)).toHaveCount(0);
	});

	for (const link of LINKS.filter(({ type }) => type === 'zebra' || type === 'notification.mark_all_read')) {
		test(`${link.type} changes nothing without success`, async({ page }) => {
			const { answer } = await board(page, PAGE);
			const before = await closedState(page, link.menu);
			answer(coreMessage('That did not work.'));

			await run(page, link);
			await expectAlert(page, 'Information', 'That did not work.');
			await closeAlert(page);
			expect(await closedState(page, link.menu)).toBe(before);
		});
	}

	for (const link of LINKS.filter(({ type }) => type === 'toggle_link' || type === 'alt_text')) {
		test(`${link.type} changes nothing on a warning`, async({ page }) => {
			const { answer } = await board(page, PAGE);
			const before = await pageState(page);
			answer(coreMessage('That did not work.', { S_USER_WARNING: true, S_USER_NOTICE: false }));

			await run(page, link);
			await expectAlert(page, 'Information', 'That did not work.');
			await closeAlert(page);
			expect(await pageState(page)).toBe(before);
		});
	}
});

test.describe('data-ajax confirm dialog', () => {
	const remove = LINKS[3];

	const openConfirm = async(page, ...answers) => {
		const mock = await board(page, PAGE);
		mock.answer(coreConfirm(fixture('confirm-delete.html'), CONFIRM_ACTION), ...answers);
		await run(page, remove);
		await expect(confirmBox(page)).toBeVisible();
		await expect(confirmBox(page).locator('button[name="cancel"]')).toBeFocused();
		return mock;
	};
	const yes = page => confirmBox(page).locator('button[name="confirm"]:visible');

	test('follows the link when core sends no form', async({ page }) => {
		const { answer, visits } = await board(page, PAGE);
		answer(coreConfirm('<p>No form here</p>', CONFIRM_ACTION));

		await run(page, remove);
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual([DELETE_URL]);
	});

	test('shows an exception after Yes and gives the focus back', async({ page }) => {
		const { requests, visits } = await openConfirm(page, coreException('You are not authorised.', 403));

		await activate(yes(page));
		await expectAlert(page, 'Error', 'You are not authorised.');
		await expect(confirmBox(page)).toHaveCount(0);
		await closeAlert(page);

		await expect(page.locator(remove.menu)).toBeFocused();
		expect(requests.map(({ method, url }) => [method, url])).toEqual([['GET', DELETE_URL], ['POST', CONFIRM_ACTION]]);
		expect(visits).toEqual([]);
	});

	test('times out after Yes without sending it twice', async({ page }) => {
		const { requests, visits } = await openConfirm(page, hang());

		await activate(yes(page));
		await expect(scrim(page)).toHaveCount(1);
		await advance(page, TIMEOUT);
		await expectAlert(page, 'Error', 'Request timed out.');
		await expect(scrim(page)).toHaveCount(0);
		expect(requests).toHaveLength(2);
		expect(visits).toEqual([]);
	});

	for (const [name, response] of UNUSABLE) {
		test(`goes to core's confirm page after Yes and ${name}`, async({ page }) => {
			const { requests, visits } = await openConfirm(page, response);

			await activate(yes(page));
			await expect(page).toHaveTitle('Plain page');
			// The link, which asks again, and not the action's URL
			expect(visits).toEqual([DELETE_URL]);
			expect(requests).toHaveLength(2);
		});
	}
});

// Safari before 15.4 has no SubmitEvent.submitter
test.describe('data-ajax confirm dialog without event.submitter', () => {
	const remove = LINKS[3];

	test.beforeEach(async({ page }) => {
		await page.addInitScript(() => {
			Object.defineProperty(SubmitEvent.prototype, 'submitter', { configurable: true, get: () => undefined });
		});
	});

	const openConfirm = async(page) => {
		const mock = await board(page, PAGE);
		mock.answer(coreConfirm(fixture('confirm-delete.html'), CONFIRM_ACTION), coreMessage('Topic deleted.'));
		await run(page, remove);
		await expect(confirmBox(page)).toBeVisible();
		return mock;
	};
	const field = (body, name) => body.match(new RegExp(`name="${name}"\\r\\n\\r\\n(.*)\\r\\n`))?.[1];

	test('Yes posts the form with the button and its fields', async({ page }) => {
		const { requests } = await openConfirm(page);

		await confirmBox(page).locator('#delete_permanent').check();
		await confirmBox(page).locator('button[name="confirm"]:visible').click();
		await expectAlert(page, 'Information', 'Topic deleted.');

		expect(requests).toHaveLength(2);
		expect(requests[1]).toMatchObject({ method: 'POST', url: CONFIRM_ACTION });
		expect(field(requests[1].body, 'confirm')).toBe('Yes');
		expect(field(requests[1].body, 'delete_permanent')).toBe('1');
		expect(field(requests[1].body, 'confirm_uid')).toBe('2');
		expect(field(requests[1].body, 'cancel')).toBeUndefined();
	});

	test('Enter in a field posts it as Yes', async({ page }) => {
		const { requests } = await openConfirm(page);

		await confirmBox(page).locator('#delete_reason').fill('Spam');
		await confirmBox(page).locator('#delete_reason').press('Enter');
		await expectAlert(page, 'Information', 'Topic deleted.');

		expect(requests).toHaveLength(2);
		expect(field(requests[1].body, 'confirm')).toBe('Yes');
		expect(field(requests[1].body, 'delete_reason')).toBe('Spam');
	});

	test('No closes the dialog and sends nothing', async({ page }) => {
		const { requests, visits } = await openConfirm(page);

		await confirmBox(page).locator('button[name="cancel"]').click();
		await expect(confirmBox(page)).toHaveCount(0);
		await expect(page.locator(remove.menu)).toBeFocused();
		await expect(scrim(page)).toHaveCount(0);
		expect(requests).toHaveLength(1);
		expect(visits).toEqual([]);
	});
});
