import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'settings.html';

test.describe('date format', () => {
	const select = page => page.locator('#dateoptions');
	const field = page => page.locator('#dateformat');

	test('a preset fills the hidden field, "Custom" shows it with the board\'s default', async({ page }) => {
		await board(page, PAGE);
		await expect(field(page)).toBeHidden();
		await expect(field(page)).toHaveValue('d M Y, H:i');
		await select(page).selectOption('D M d, Y g:i a');
		await expect(field(page)).toHaveValue('D M d, Y g:i a');
		await select(page).selectOption('custom');
		await expect(field(page)).toBeVisible();
		await expect(field(page)).toHaveValue('D M d, Y g:i a \\a\\t');
	});

	test('a saved custom format stays', async({ page }) => {
		await board(page, PAGE, markup => markup.replace('<option value="custom">', '<option value="custom" selected>').replace('value="d M Y, H:i" maxlength', 'value="Y" maxlength'));
		await expect(field(page)).toBeVisible();
		await expect(field(page)).toHaveValue('Y');
	});
});

test.describe('language on registration', () => {
	test('Go stores the language and asks core for it', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await page.locator('#lang').selectOption('de');
		await page.getByRole('button', { name: 'Go' }).click();
		await expect(page).toHaveTitle('Plain page');
		expect(new URLSearchParams(posts[0]).get('change_lang')).toBe('de');
		expect((await page.context().cookies()).map(({ name, value, path }) => [name, value, path])).toEqual([['phpbb3_x_lang', 'de', '/']]);
	});

	test('Submit changes neither', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await page.locator('#lang').selectOption('de');
		await page.locator('#register-submit').click();
		await expect(page).toHaveTitle('Plain page');
		expect(new URLSearchParams(posts[0]).get('change_lang')).toBe('0');
		expect(await page.context().cookies()).toEqual([]);
	});
});

test.describe('avatar settings', () => {
	const gravatar = page => page.locator('#avatar_option_avatar_driver_gravatar');
	const remote = page => page.locator('#avatar_option_avatar_driver_remote');

	test('only the chosen type shows, and only it is sent', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await expect(gravatar(page)).toBeVisible();
		await expect(remote(page)).toBeHidden();
		await page.locator('#avatar_driver').selectOption('avatar_driver_remote');
		await expect(gravatar(page)).toBeHidden();
		await expect(remote(page)).toBeVisible();
		await page.locator('#ucp-submit').click();
		await expect(page).toHaveTitle('Plain page');
		expect([...new URLSearchParams(posts[0]).keys()].filter(name => /^avatar_(g|r)/.test(name))).toEqual(['avatar_remote_url']);
	});

	test('a new Gravatar address clears the old size', async({ page }) => {
		await board(page, PAGE);
		await page.locator('#avatar_gravatar_email').fill('a');
		await expect(page.locator('#avatar_gravatar_width')).toHaveValue('');
		await expect(page.locator('#avatar_gravatar_height')).toHaveValue('');
	});
});

test('group colour: the field and the swatch follow each other', async({ page }) => {
	await board(page, PAGE);
	const field = page.locator('#group_colour');
	const swatch = page.locator('#swatch');
	await expect(swatch).toBeVisible();
	await expect(swatch).toHaveAttribute('data-empty', '');

	await field.fill('AA00FF');
	await expect(swatch).toHaveValue('#aa00ff');
	await expect(swatch).not.toHaveAttribute('data-empty');
	await field.fill('AA0');
	await expect(swatch).toHaveAttribute('data-empty', '');

	await swatch.fill('#00bb11');
	await expect(field).toHaveValue('00BB11');
	await expect(swatch).not.toHaveAttribute('data-empty');
});

test('profile fields: notes and errors describe the field core printed', async({ page }) => {
	await board(page, PAGE);
	const field = page.locator('#pf_town');
	await expect(field).toHaveAccessibleDescription('Where you live The field “Town” must be completed.');
	await expect(field).toHaveAttribute('aria-invalid', 'true');
	await expect(field).toHaveAttribute('aria-required', 'true');
});

test.describe('the first error', () => {
	const box = page => page.locator('#pf_town-error');

	test('gets the focus', async({ page }) => {
		await board(page, PAGE);
		await expect(box(page)).toBeFocused();
	});

	for (const [name, url, edit] of [
		['a field has autofocus', PAGE, markup => markup.replace('id="dateoptions"', 'id="dateoptions" autofocus')],
		['the address points at a part of the page', PAGE + '#ucp', undefined],
		['it opts out', PAGE, markup => markup.replace('id="pf_town-error"', 'id="pf_town-error" data-no-focus')],
	]) {
		test(`doesn't when ${name}`, async({ page }) => {
			await board(page, url, edit);
			await expect(box(page)).not.toHaveAttribute('tabindex');
			await expect(box(page)).not.toBeFocused();
		});
	}

	test('a broken fragment doesn\'t matter', async({ page }) => {
		await board(page, PAGE + '#%E0%A4%A');
		await expect(box(page)).toBeFocused();
	});
});

test.describe('side menu', () => {
	const menu = page => page.locator('#cp-nav');

	test('is open on a wide screen', async({ page }) => {
		await board(page, PAGE);
		await expect(menu(page)).toHaveAttribute('open');
	});

	test('is closed on a phone and opens when the window grows', async({ page }) => {
		await page.setViewportSize({ width: 390, height: 800 });
		await board(page, PAGE, markup => markup.replace('<html ', '<html class="js-nav-pending" '));
		await expect(menu(page)).not.toHaveAttribute('open');
		await expect(page.locator('html')).not.toHaveClass(/js-nav-pending/);
		await page.setViewportSize({ width: 1024, height: 800 });
		await expect(menu(page)).toHaveAttribute('open');
	});
});

test.describe('bans', () => {
	test('"Until" shows the date field, from today on', async({ page }) => {
		await board(page, 'ban.html');
		const date = page.locator('#banlengthother_input');
		await expect(date).toBeHidden();
		await page.locator('#banlength').selectOption('-1');
		await expect(date).toBeVisible();
		const today = await page.evaluate(() => {
			const now = new Date();
			return [now.getFullYear(), now.getMonth() + 1, now.getDate()].map(part => String(part).padStart(2, '0')).join('-');
		});
		await expect(date).toHaveAttribute('min', today);
		await page.locator('#banlength').selectOption('30');
		await expect(date).toBeHidden();
	});

	test('the details of the selected ban show and are said in one go', async({ page }) => {
		await board(page, 'ban.html');
		const details = () => page.locator('#unban-details dd').allTextContents();
		await page.locator('#unban').selectOption('1');
		expect(await details()).toEqual(['Permanent', 'Spam', 'Advertising']);
		await expect(page.locator('#c-announcer')).toHaveText('Length of ban: Permanent, Reason for ban: Spam, Reason shown to the banned: Advertising');
		await page.locator('#unban').selectOption('2');
		expect(await details()).toEqual(['Until tomorrow', '–', '–']);
		await page.locator('#unban').selectOption([]);
		expect(await details()).toEqual(['–', '–', '–']);
	});
});

test('Enter in the last field submits, not the language button', async({ page }) => {
	const { posts } = await board(page, PAGE);
	await page.locator('#pf_town').fill('Paris');
	await page.locator('#pf_town').press('Enter');
	await expect(page).toHaveTitle('Plain page');
	expect(new URLSearchParams(posts[0]).get('change_lang')).toBe('0');
	expect(new URLSearchParams(posts[0]).get('submit')).toBe('Submit');
});
