import { test, expect } from './test';
import { advance, alertBox, atOnce, board, coreException, hang, html, json, later, type } from './helpers';

const PAGE = 'member-search.html';

/** memberlist.php?mode=livesearch */
const members = (...names) => json({
	results: names.map((name, index) => ({
		user_id: index + 2, result: name, username_full: name, display: `<span class="username">${name.replace('&', '&amp;')}</span>`,
	})),
});
const field = page => page.locator('#username');
const list = page => page.locator('#user-search');
const options = page => list(page).locator('[role="option"]');
const selected = page => list(page).locator('[aria-selected="true"]');

const search = async(page, ...answers) => {
	const mock = await board(page, PAGE);
	mock.answer(...answers);
	await field(page).focus();
	return mock;
};
const expectClosed = async(page) => {
	await expect(list(page)).toBeHidden();
	await expect(field(page)).toHaveAttribute('aria-expanded', 'false');
	await expect(field(page)).not.toHaveAttribute('aria-activedescendant');
};
/** Long enough for the typing pause and an answer, to show that nothing happens */
const settle = page => advance(page, 2000);

test.describe('member search', () => {
	test('lists the members once, after a pause in typing', async({ page }) => {
		const { requests } = await search(page, members('admin', 'administrator'));

		await type(page, 'admi');
		await expect(options(page)).toHaveText(['admin', 'administrator']);
		await expect(list(page)).toBeVisible();
		await expect(field(page)).toHaveAttribute('aria-expanded', 'true');
		await expect(selected(page)).toHaveCount(0);

		expect(requests.map(({ url }) => url)).toEqual(['/memberlist.php?mode=livesearch&username=admi']);
		expect(requests[0].headers['x-requested-with']).toBe('XMLHttpRequest');
	});

	test('asks for nothing below the minimum length and closes the list there', async({ page }) => {
		const { requests } = await search(page, members('admin'));

		await field(page).fill('ad ');
		await settle(page);
		expect(requests).toEqual([]);

		await field(page).fill('adm');
		await expect(list(page)).toBeVisible();
		await field(page).fill('ad');
		await expectClosed(page);
	});

	test('arrow keys go round the list and Enter takes the name without submitting', async({ page }) => {
		const { visits } = await search(page, members('anna', 'annb', 'R&D ann'));
		await page.evaluate(() => {
			window.changes = 0;
			document.getElementById('username').addEventListener('change', () => window.changes++);
		});

		await field(page).fill('ann');
		await expect(options(page)).toHaveCount(3);
		for (const [key, name] of [['ArrowDown', 'anna'], ['ArrowDown', 'annb'], ['ArrowUp', 'anna'], ['ArrowUp', 'R&D ann'], ['ArrowDown', 'anna'], ['ArrowUp', 'R&D ann']]) {
			await field(page).press(key);
			await expect(selected(page)).toHaveText(name);
			await expect(field(page)).toHaveAttribute('aria-activedescendant', await selected(page).getAttribute('id'));
		}

		await field(page).press('Enter');
		await expect(field(page)).toHaveValue('R&D ann');
		await expectClosed(page);
		await expect(field(page)).toBeFocused();
		expect(await page.evaluate(() => window.changes)).toBe(1);
		expect(visits).toEqual([]);

		await field(page).press('Enter');
		await expect(page).toHaveTitle('Plain page');
	});

	test('Enter without a chosen name submits the form', async({ page }) => {
		const { visits } = await search(page, members('anna'));

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await field(page).press('Enter');
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/memberlist.php?mode=']);
	});

	test('ArrowUp starts at the end', async({ page }) => {
		await search(page, members('anna', 'annb'));

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await field(page).press('ArrowUp');
		await expect(selected(page)).toHaveText('annb');
	});

	test('a click takes the name and keeps the focus in the field', async({ page }) => {
		await search(page, members('anna', 'annb'));

		await field(page).fill('ann');
		await options(page).last().click();
		await expect(field(page)).toHaveValue('annb');
		await expect(field(page)).toBeFocused();
		await expectClosed(page);
	});

	test('Escape closes the list only, and the arrow keys open it again', async({ page }) => {
		await search(page, members('anna'));
		await page.evaluate(() => {
			window.escapes = 0;
			document.addEventListener('keydown', event => event.key === 'Escape' && window.escapes++);
		});

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await field(page).press('Escape');
		await expectClosed(page);
		await expect(field(page)).toHaveValue('ann');
		expect(await page.evaluate(() => window.escapes)).toBe(0);

		// Closed already: this one is for a dialog around the form
		await field(page).press('Escape');
		expect(await page.evaluate(() => window.escapes)).toBe(1);

		await field(page).press('ArrowDown');
		await expect(list(page)).toBeVisible();
		await expect(selected(page)).toHaveText('anna');
	});

	test('leaving the field closes the list, and a late answer does not open it', async({ page }) => {
		const late = later(members('annb'));
		const { requests } = await search(page, members('anna'), late);

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await page.locator('#email').focus();
		await expectClosed(page);

		await field(page).fill('annb');
		await expect.poll(() => requests.length).toBe(2);
		await page.locator('#email').focus();
		late.release();
		await expect(options(page)).toHaveText(['annb']);
		await expectClosed(page);
	});

	test('an older answer that comes late does not replace the newer list', async({ page }) => {
		const late = later(members('anna', 'annb'));
		const { requests } = await search(page, late, members('annb'));

		await field(page).fill('ann');
		await expect.poll(() => requests.length).toBe(1);
		await field(page).fill('annb');
		await expect(options(page)).toHaveText(['annb']);
		late.release();
		await settle(page);
		await expect(options(page)).toHaveText(['annb']);

		// It was still worth keeping
		await field(page).fill('ann');
		await expect(options(page)).toHaveText(['anna', 'annb']);
		expect(requests).toHaveLength(2);
	});

	test('a keyword that found nobody is not asked for again, nor with more letters', async({ page }) => {
		const { requests } = await search(page, members());

		await field(page).fill('xyz');
		await expect.poll(() => requests.length).toBe(1);
		await settle(page);
		await expectClosed(page);
		await field(page).fill('xyzz');
		await settle(page);
		await field(page).fill('xyz');
		await settle(page);
		await expectClosed(page);
		await field(page).press('ArrowDown');
		await expectClosed(page);
		expect(requests).toHaveLength(1);
	});

	for (const [name, response] of [
		['an exception', coreException('No.', 403)],
		['an HTML page', html('<title>Login</title>')],
		['an answer without results', json({})],
	]) {
		test(`stays quiet on ${name}, and the form still works`, async({ page }) => {
			const { requests, visits } = await search(page, response);

			await field(page).fill('ann');
			await expect.poll(() => requests.length).toBe(1);
			await settle(page);
			await expectClosed(page);
			await expect(alertBox(page)).toHaveCount(0);
			expect(visits).toEqual([]);
			await field(page).press('Enter');
			await expect(page).toHaveTitle('Plain page');
		});
	}

	test('stays quiet on a timeout', async({ page }) => {
		const { requests } = await search(page, hang());

		await field(page).fill('ann');
		await expect.poll(() => requests.length).toBe(1);
		await advance(page, 70000);
		await expectClosed(page);
		await expect(alertBox(page)).toHaveCount(0);
	});

	test('the arrow keys do not bring back names for a text that is gone', async({ page }) => {
		await search(page, members('anna'));

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await field(page).fill('');
		await expectClosed(page);
		await field(page).press('ArrowDown');
		await expectClosed(page);
	});

	test('a failed search leaves no names for the text before it', async({ page }) => {
		const { requests } = await search(page, members('anna'), coreException('No.', 500));

		await field(page).fill('ann');
		await expect(list(page)).toBeVisible();
		await field(page).fill('annx');
		await expect.poll(() => requests.length).toBe(2);
		await expectClosed(page);
		await field(page).press('ArrowDown');
		await expectClosed(page);
	});

	test('an older search that fails late leaves the newer list open', async({ page }) => {
		const late = later(coreException('No.', 500));
		const { requests } = await search(page, late, members('annb'));

		await field(page).fill('ann');
		await expect.poll(() => requests.length).toBe(1);
		await field(page).fill('annb');
		await expect(list(page)).toBeVisible();
		late.release();
		await settle(page);
		await expect(options(page)).toHaveText(['annb']);
		await expect(list(page)).toBeVisible();
	});

	test('a name chosen during the typing pause stays chosen', async({ page }) => {
		const { requests } = await search(page, members('anna', 'annb'), members('anna'));

		await field(page).fill('ann');
		await expect(options(page)).toHaveCount(2);
		await field(page).fill('anna');
		await expect(options(page)).toHaveCount(1);
		// "ann" is cached now, so its list comes straight after the pause
		await atOnce(page, async() => {
			await field(page).fill('ann');
			await field(page).press('ArrowDown');
			await field(page).press('Enter');
		});
		await expect(field(page)).toHaveValue('anna');
		await settle(page);
		await expectClosed(page);
		expect(requests).toHaveLength(2);
	});
});
