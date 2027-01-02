import { test, expect } from './test';
import { activate, board } from './helpers';

const PAGE = 'tabs.html';
const tab = (page, name) => page.getByRole('tab', { name });
const RTL = markup => markup.replace('dir="ltr"', 'dir="rtl"');

const expectOpen = async(page, name, panel) => {
	const root = page.locator('[data-tabs], [data-mcp-tabs]').filter({ has: page.locator(`#${panel}`) });
	await expect(root.locator('[role="tab"][aria-selected="true"]')).toHaveText(name);
	await expect(root.locator('[role="tab"][tabindex="0"]')).toHaveText(name);
	await expect(root.locator('[role="tabpanel"]:not([hidden])')).toHaveAttribute('id', panel);
};

test.describe('tabs', () => {
	test('start on the panel the page asks for', async({ page }) => {
		await board(page, PAGE);
		await expectOpen(page, 'Split topic', 'split-panel');
		await expectOpen(page, 'Options', 'options-panel');
	});

	test('an unknown panel means the first one', async({ page }) => {
		await board(page, PAGE, markup => markup.replace('data-active="split-panel"', 'data-active="gone"'));
		await expectOpen(page, 'Display options', 'display-panel');
	});

	test('a click shows the panel and swaps the classes', async({ page }) => {
		await board(page, PAGE);
		await tab(page, 'Merge posts').click();
		await expectOpen(page, 'Merge posts', 'merge-panel');
		await expect(tab(page, 'Merge posts')).toHaveClass('is-on bg-white');
		await expect(tab(page, 'Split topic')).toHaveClass('is-off');
	});

	test('links become tabs, an extension\'s too, and the form keeps the open one', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await tab(page, 'Extension').click();
		await expectOpen(page, 'Extension', 'ext-panel');
		await expect(page.getByRole('tabpanel', { name: 'Extension' })).toBeVisible();
		expect(page.url()).not.toContain('#');
		await page.locator('#post').click();
		await expect(page).toHaveTitle('Plain page');
		expect(new URLSearchParams(posts[0]).get('show_panel')).toBe('ext-panel');
	});

	for (const [name, edit, next, previous] of [
		['', undefined, 'ArrowRight', 'ArrowLeft'],
		[' in a right-to-left page', RTL, 'ArrowLeft', 'ArrowRight'],
	]) {
		test(`the arrow keys, Home and End move between them${name}`, async({ page }) => {
			await board(page, PAGE, edit);
			await tab(page, 'Split topic').focus();
			for (const [key, label, panel] of [
				[next, 'Merge posts', 'merge-panel'],
				[next, 'Display options', 'display-panel'],
				[previous, 'Merge posts', 'merge-panel'],
				['Home', 'Display options', 'display-panel'],
				['End', 'Merge posts', 'merge-panel'],
			]) {
				await page.keyboard.press(key);
				await expectOpen(page, label, panel);
				await expect(tab(page, label)).toBeFocused();
			}
		});
	}

	test('Space opens a link tab, other keys do nothing', async({ page }) => {
		await board(page, PAGE);
		await tab(page, 'Poll creation').focus();
		await page.keyboard.press('Control+End');
		await page.keyboard.press('x');
		await expectOpen(page, 'Options', 'options-panel');
		await page.keyboard.press('Space');
		await expectOpen(page, 'Poll creation', 'poll-panel');
	});

	test('a field that stops the form shows its panel', async({ page }) => {
		const { visits } = await board(page, PAGE);
		await page.locator('#poll_length').evaluate((field) => {
			field.value = '1000';
		});
		await activate(page.locator('#post'));
		await expectOpen(page, 'Poll creation', 'poll-panel');
		await expect(page.locator('#poll_length')).toBeFocused();
		expect(visits).toEqual([]);
	});

	test('a script can open one', async({ page }) => {
		await board(page, PAGE);
		await page.locator('#posting-tabs').evaluate(root => root.dispatchEvent(new CustomEvent('tabs:show', { detail: 'poll-panel' })));
		await expectOpen(page, 'Poll creation', 'poll-panel');
	});
});
