import { test, expect } from './test';
import { activate, board } from './helpers';

const PAGE = 'lists.html';

test.describe('page jump', () => {
	const field = page => page.getByLabel('Jump to page:');
	const go = page => page.getByRole('button', { name: 'Go' });
	const error = page => page.locator('#page-jump-1-error');
	const HINT = 'Enter the page number you wish to go to (1–7)';
	const open = async(page) => {
		const mock = await board(page, PAGE);
		await activate(page.locator('#jump-open'));
		await expect(field(page)).toBeFocused();
		return mock;
	};

	for (const [name, submit] of [['Go', page => go(page).click()], ['Enter', page => page.keyboard.press('Enter')]]) {
		test(`${name} loads the page`, async({ page }) => {
			const { visits } = await open(page);
			await field(page).fill('3');
			await submit(page);
			await expect(page).toHaveTitle('Plain page');
			expect(visits).toEqual(['/memberlist.php?sk=c&sd=a&start=50']);
		});
	}

	test('works for an address without a query', async({ page }) => {
		const { visits } = await board(page, PAGE, markup => markup.replace(/data-base-url="[^"]*"/, 'data-base-url="/app.php/list"'));
		await activate(page.locator('#jump-open'));
		await field(page).fill('1');
		await page.keyboard.press('Enter');
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/app.php/list?start=0']);
	});

	for (const value of ['', '0', '8', '1.5']) {
		test(`"${value}" is refused with the valid range`, async({ page }) => {
			const { visits } = await open(page);
			await field(page).fill(value);
			await activate(go(page));
			await expect(error(page)).toHaveText(HINT);
			await expect(field(page)).toBeFocused();
			await expect(field(page)).toHaveAttribute('aria-invalid', 'true');
			await expect(field(page)).toHaveAccessibleDescription(HINT);
			expect(visits).toEqual([]);

			await page.keyboard.type('2');
			await expect(error(page)).toBeHidden();
			await expect(field(page)).not.toHaveAttribute('aria-invalid');
		});
	}

	test('Enter says the message aloud, as the focus doesn\'t move', async({ page }) => {
		await open(page);
		await page.keyboard.press('Enter');
		await expect(page.locator('#c-announcer')).toHaveText(HINT);
	});

	test('without a page count any page goes, and the message has no range', async({ page }) => {
		await board(page, PAGE, markup => markup.replace('data-total-pages="7"', 'data-total-pages=""'));
		await activate(page.locator('#jump-open'));
		await expect(field(page)).toBeFocused();
		await page.keyboard.press('Enter');
		await expect(error(page)).toHaveText('Enter the page number you wish to go to');
		await field(page).fill('900');
		await page.keyboard.press('Enter');
		await expect(page).toHaveTitle('Plain page');
	});
});

test.describe('sort column', () => {
	const SELECTED = markup => markup.replace('<option value="d">Posts', '<option value="d" selected="selected">Posts').replace('<option value="d">Descending', '<option value="d" selected="selected">Descending');

	for (const [name, url, edit, column, direction] of [
		['the default', PAGE, undefined, 'joined', 'ascending'],
		['the address', PAGE + '?sk=a&sd=d', undefined, 'name', 'descending'],
		['the search form before the address', PAGE + '?sk=a&sd=a', SELECTED, 'posts', 'descending'],
	]) {
		test(`comes from ${name}`, async({ page }) => {
			await board(page, url, edit);
			await expect(page.locator('[aria-sort]')).toHaveCount(1);
			await expect(page.locator(`#th-${column}`)).toHaveAttribute('aria-sort', direction);
			await expect(page.locator(`#by-${column}`)).toHaveAttribute('data-sort-current', direction);
			await expect(page.locator('.c-sort-chevron')).toHaveCount(1);
		});
	}

	test('a second link in a column is marked itself', async({ page }) => {
		await board(page, PAGE + '?sk=m&sd=d');
		await expect(page.locator('[aria-sort]')).toHaveCount(0);
		await expect(page.locator('#by-rank')).toHaveAttribute('aria-current', 'true');
	});

	test('an unknown key marks nothing', async({ page }) => {
		await board(page, PAGE + '?sk=zz');
		await expect(page.locator('[aria-sort], [data-sort-current]')).toHaveCount(0);
	});
});

test.describe('mark all', () => {
	test('ticks the enabled boxes with these names, and the counter follows', async({ page }) => {
		await board(page, PAGE);
		const ticked = () => page.locator('#ucp input:checked').evaluateAll(boxes => boxes.map(({ id }) => id));
		await expect(page.locator('#unwatch')).toHaveText('Unwatch marked (1)');

		await page.locator('#mark-all').click();
		expect(await ticked()).toEqual(['t1', 't2', 'f1']);
		await expect(page.locator('#unwatch')).toHaveText('Unwatch marked (2)');
		await page.locator('#unmark-all').click();
		expect(await ticked()).toEqual([]);
		await expect(page.locator('#unwatch')).toBeDisabled();
		await page.locator('#mark-gone').click();
		expect(await ticked()).toEqual([]);
	});
});
