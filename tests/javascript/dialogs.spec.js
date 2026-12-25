import { test, expect } from './test';
import { activate, board } from './helpers';

const SMILIES = '/posting.php?mode=smilies&f=2';
const MEMBERS = '/memberlist.php?mode=searchuser&form=postform&field=username_list';

/** Headless Firefox has no fine pointer, which dragging needs */
const withMouse = page => page.addInitScript(() => {
	const real = window.matchMedia.bind(window);
	window.matchMedia = query => real(query.replace('(pointer: fine) and ', ''));
});

/** Click a button that closes its tab: in Firefox the tab is gone before the click returns */
const closing = button => button.click().catch(() => {});

/** A page that counts window.open() calls instead of opening anything */
const withoutDialog = page => page.addInitScript(() => {
	delete HTMLDialogElement.prototype.showModal;
	window.popups = [];
	window.open = (...args) => {
		window.popups.push(args);
		return { focus() {} };
	};
});

test.describe('More smilies', () => {
	const link = page => page.getByRole('link', { name: 'View more smilies' });
	const dialog = page => page.locator('#smilies-dialog');
	const frame = page => page.frameLocator('#smilies-dialog iframe');
	const smiley = (page, name) => frame(page).getByRole('button', { name });
	const message = page => page.locator('#message');
	const start = async(page) => {
		const mock = await board(page, 'editor.html', undefined, { [SMILIES]: 'smilies.html' });
		await activate(link(page));
		await expect(smiley(page, 'Smile')).toBeVisible();
		return mock;
	};

	test('opens beside the page and stays open for several smilies', async({ page }) => {
		await start(page);
		await expect(page.getByRole('dialog', { name: 'Smilies' })).toBeVisible();
		await expect(frame(page).getByRole('link', { name: 'Skip to content' })).toHaveCount(0);
		await expect(frame(page).getByRole('button', { name: 'Close window' })).toBeHidden();

		await smiley(page, 'Smile').click();
		await smiley(page, 'Sad').click();
		await expect(message(page)).toHaveValue(' :)  :( ');
		// The page behind it still works
		await message(page).fill('typed');
		await expect(dialog(page)).toBeVisible();
	});

	test('the keyboard stays in the smilies', async({ page }) => {
		await start(page);
		await smiley(page, 'Smile').focus();
		await page.keyboard.press('Enter');
		await expect(message(page)).toHaveValue(' :) ');
		await expect(smiley(page, 'Smile')).toBeFocused();
		await expect(page.locator('#smilies-dialog iframe')).toBeFocused();
	});

	for (const [name, close] of [
		['the close button', page => activate(dialog(page).getByRole('button', { name: 'Close window' }))],
		['Escape in the smilies', async(page) => {
			await smiley(page, 'Smile').focus();
			await page.keyboard.press('Escape');
		}],
		['Escape in the message', async(page) => {
			await message(page).focus();
			await page.keyboard.press('Escape');
		}],
	]) {
		test(`${name} closes it and the link gets the focus back`, async({ page }) => {
			await start(page);
			await close(page);
			await expect(dialog(page)).toBeHidden();
			await expect(link(page)).toBeFocused();
		});
	}

	test('Escape closes an open menu first', async({ page }) => {
		await start(page);
		await activate(page.getByRole('button', { name: 'Font size' }));
		await page.keyboard.press('Escape');
		await expect(page.locator('#font-size-panel')).toBeHidden();
		await expect(dialog(page)).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(dialog(page)).toBeHidden();
	});

	test('Escape closes an open page jump in the smilies first', async({ page }) => {
		await board(page, 'editor.html', markup => markup.replace('data-smilies-footer hidden>', `data-smilies-footer>
			<div class="page-jump" data-dropdown>
				<button type="button" data-dropdown-button aria-expanded="false" aria-controls="jump">Jump to page</button>
				<div id="jump" data-dropdown-menu class="hidden"><div data-page-jump><input type="number"></div></div>
			</div>`), { [SMILIES]: 'smilies.html' });
		await activate(link(page));
		const jump = frame(page).getByRole('button', { name: 'Jump to page' });
		await activate(jump);
		await expect(frame(page).locator('#jump input')).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(frame(page).locator('#jump')).toBeHidden();
		await expect(jump).toBeFocused();
		await expect(dialog(page)).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(dialog(page)).toBeHidden();
	});

	test('keeps its page when it is opened again', async({ page }) => {
		await start(page);
		await smiley(page, 'Smile').evaluate(button => button.setAttribute('title', 'Kept'));
		// The link again while it is open: focus goes into the dialog
		await activate(link(page));
		await expect(dialog(page).getByRole('button', { name: 'Close window' })).toBeFocused();
		await page.keyboard.press('Enter');
		await expect(dialog(page)).toBeHidden();
		await activate(link(page));
		await expect(smiley(page, 'Smile')).toHaveAttribute('title', 'Kept');
	});

	test('can be dragged, but not off the screen', async({ page }) => {
		await withMouse(page);
		await page.setViewportSize({ width: 1000, height: 700 });
		await start(page);
		const title = page.locator('#smilies-dialog-title');
		const before = await dialog(page).boundingBox();
		const grip = await title.boundingBox();
		const [x, y] = [grip.x + 5, grip.y + 5];

		await page.mouse.move(x, y);
		await page.mouse.down();
		await page.mouse.move(x - 100, y + 50, { steps: 3 });
		const position = async() => {
			const box = await dialog(page).boundingBox();
			return [Math.round(box.x), Math.round(box.y)];
		};
		await expect.poll(position).toEqual([Math.round(before.x) - 100, Math.round(before.y) + 50]);

		await page.mouse.move(-500, -500);
		await expect.poll(position).toEqual([0, 0]);
		// Back in the window: outside it, Playwright's Firefox loses the release
		await page.mouse.move(5, 5);
		await page.mouse.up();
		await page.mouse.move(400, 400);
		expect(await position()).toEqual([0, 0]);
		// The smilies take the pointer again
		await smiley(page, 'Smile').click();
		await expect(message(page)).toHaveValue(' :) ');

		// A narrow window puts it back where the stylesheet wants it
		await page.setViewportSize({ width: 600, height: 700 });
		await expect(dialog(page)).toHaveAttribute('style', '');
	});

	test('a press on the close button doesn\'t start a drag', async({ page }) => {
		await withMouse(page);
		await start(page);
		await dialog(page).getByRole('button', { name: 'Close window' }).hover();
		await page.mouse.down();
		await page.mouse.move(100, 400);
		expect(await dialog(page).evaluate(element => element.style.left)).toBe('');
		await page.mouse.up();
	});

	test('in a tab of its own they go into the page, and it closes itself', async({ page }) => {
		await board(page, 'editor.html', undefined, { [SMILIES]: 'smilies.html' });
		const [tab] = await Promise.all([
			page.waitForEvent('popup'),
			page.evaluate(url => void window.open(url), SMILIES),
		]);
		await expect(tab.getByRole('button', { name: 'Close window' })).toBeVisible();
		await tab.getByRole('button', { name: 'Smile' }).click();
		await expect(message(page)).toHaveValue(' :) ');
		await expect(dialog(page)).toBeHidden();
		await Promise.all([tab.waitForEvent('close'), closing(tab.getByRole('button', { name: 'Close window' }))]);
	});

	test('a click with a modifier key is left to the browser', async({ page }) => {
		await board(page, 'editor.html');
		await page.evaluate(() => window.addEventListener('click', (event) => {
			window.cancelled = event.defaultPrevented;
			event.preventDefault();
		}));
		await link(page).click({ modifiers: ['Shift'] });
		expect(await page.evaluate(() => window.cancelled)).toBe(false);
		await expect(dialog(page)).toBeHidden();
	});

	test('without <dialog> it opens a popup window', async({ page }) => {
		await withoutDialog(page);
		const { visits } = await board(page, 'editor.html');
		await link(page).click();
		expect(await page.evaluate(() => window.popups)).toEqual([
			['http://board.test' + SMILIES, '_phpbbsmilies', 'height=350,resizable=yes,scrollbars=yes,width=750'],
		]);
		expect(visits).toEqual([]);
	});
});

test.describe('Find a member', () => {
	const link = page => page.getByRole('link', { name: 'Find a member' });
	const dialog = page => page.locator('#member-search-dialog');
	const frame = page => page.frameLocator('#member-search-dialog iframe');
	const field = page => page.locator('#username_list');
	const start = async(page, edit) => {
		const mock = await board(page, 'compose.html', edit, { [MEMBERS]: 'find-member.html' });
		await activate(link(page));
		await expect(frame(page).getByRole('button', { name: 'Select Ada' })).toBeVisible();
		return mock;
	};

	test('"Select" writes the name and goes back to the field', async({ page }) => {
		const { visits } = await start(page);
		await expect(frame(page).getByRole('link', { name: 'Skip to content' })).toHaveCount(0);
		await frame(page).getByRole('button', { name: 'Select Ada' }).click();
		await expect(dialog(page)).toBeHidden();
		await expect(field(page)).toHaveValue('Ada');
		await expect(field(page)).toBeFocused();
		await expect(page.locator('#member-search-dialog iframe')).toHaveAttribute('src', 'about:blank');
		expect(visits.filter(url => url.startsWith('/'))).toEqual([]);
	});

	test('"Select marked" adds every ticked name on a line of its own', async({ page }) => {
		await start(page);
		await field(page).evaluate((element) => {
			element.value = 'Mallory';
		});
		await frame(page).getByRole('button', { name: 'Mark all', exact: true }).click();
		await frame(page).getByLabel('Mark Bob').uncheck();
		await frame(page).getByRole('button', { name: 'Select marked' }).click();
		await expect(dialog(page)).toBeHidden();
		await expect(field(page)).toHaveValue('Mallory\nAda\nEve');
	});

	test('a one-line field takes one name', async({ page }) => {
		await start(page, markup => markup.replace('data-field-name="username_list"', 'data-field-name="username"'));
		await page.locator('#warn').evaluate((element) => {
			element.value = 'Mallory';
		});
		await frame(page).getByRole('button', { name: 'Select Bob' }).click();
		await expect(page.locator('#warn')).toHaveValue('Bob');
		await expect(page.locator('#warn')).toBeFocused();
	});

	test('a field that is gone still closes it', async({ page }) => {
		await start(page, markup => markup.replace('data-form-name="postform"', 'data-form-name="gone"'));
		await frame(page).getByRole('button', { name: 'Select Bob' }).click();
		await expect(dialog(page)).toBeHidden();
		await expect(link(page)).toBeFocused();
	});

	for (const [name, close] of [
		['the close button', page => activate(dialog(page).getByRole('button', { name: 'Close window' }))],
		['a click on the backdrop', page => page.mouse.click(5, 5)],
		['Escape in the search', async(page) => {
			await frame(page).getByLabel('Mark Ada').focus();
			await page.keyboard.press('Escape');
		}],
	]) {
		test(`${name} closes it without a name`, async({ page }) => {
			await start(page);
			await close(page);
			await expect(dialog(page)).toBeHidden();
			await expect(field(page)).toHaveValue('');
		});
	}

	test('a click inside keeps it open', async({ page }) => {
		await start(page);
		await page.locator('#member-search-title').click();
		await expect(dialog(page)).toBeVisible();
	});

	test('in a tab of its own it writes into the page and closes itself', async({ page }) => {
		await board(page, 'compose.html', undefined, { [MEMBERS]: 'find-member.html' });
		const [tab] = await Promise.all([
			page.waitForEvent('popup'),
			page.evaluate(url => void window.open(url), MEMBERS),
		]);
		await Promise.all([tab.waitForEvent('close'), closing(tab.getByRole('button', { name: 'Select Ada' }))]);
		await expect(field(page)).toHaveValue('Ada');
	});

	test('without <dialog> it opens a popup window', async({ page }) => {
		await withoutDialog(page);
		await board(page, 'compose.html');
		await link(page).click();
		expect(await page.evaluate(() => window.popups.map(([url, name]) => [url, name]))).toEqual([['http://board.test' + MEMBERS, '_usersearch']]);
	});
});
