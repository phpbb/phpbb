import { test, expect } from './test';
import { activate, advance, board } from './helpers';

const PAGE = 'header.html';
const RTL = markup => markup.replace('dir="ltr"', 'dir="rtl"');
const button = (page, id) => page.locator(`#${id}`);

const expectMenu = async(page, trigger, open) => {
	await expect(button(page, trigger)).toHaveAttribute('aria-expanded', String(open));
	const menu = page.locator(`#${await button(page, trigger).getAttribute('aria-controls')}`);
	await (open ? expect(menu).toBeVisible() : expect(menu).toBeHidden());
};

test.describe('menus', () => {
	test('one is open at a time', async({ page }) => {
		await board(page, PAGE);
		await button(page, 'quick-links-button').click();
		await expectMenu(page, 'quick-links-button', true);
		await button(page, 'user-menu-button').click();
		await expectMenu(page, 'quick-links-button', false);
		await expectMenu(page, 'user-menu-button', true);
		await button(page, 'user-menu-button').click();
		await expectMenu(page, 'user-menu-button', false);
	});

	test('a click outside closes it, a click inside doesn\'t', async({ page }) => {
		await board(page, PAGE);
		await button(page, 'quick-links-button').click();
		await page.locator('#quick-links-menu').click({ position: { x: 3, y: 3 } });
		await expectMenu(page, 'quick-links-button', true);
		await page.locator('#site-hero').click();
		await expectMenu(page, 'quick-links-button', false);
	});

	test('Escape closes it and goes back to its button', async({ page }) => {
		await board(page, PAGE);
		await activate(button(page, 'quick-links-button'));
		await page.getByRole('link', { name: 'Unanswered topics' }).focus();
		await page.keyboard.press('Escape');
		await expectMenu(page, 'quick-links-button', false);
		await expect(button(page, 'quick-links-button')).toBeFocused();
	});

	test('leaving it with the keyboard closes it', async({ page }) => {
		await board(page, PAGE);
		await activate(button(page, 'quick-links-button'));
		await page.getByRole('link', { name: 'Unanswered topics' }).focus();
		await expectMenu(page, 'quick-links-button', true);
		await button(page, 'user-menu-button').focus();
		await expectMenu(page, 'quick-links-button', false);
	});

	test('the sort button names the active period', async({ page }) => {
		await board(page, PAGE);
		await expect(button(page, 'sort-tools-button')).toHaveAccessibleName('Sort options, 7 days');
	});

	for (const [name, edit] of [['', undefined], [' in a right-to-left page', RTL]]) {
		test(`the sort menu stays on a phone's screen${name}`, async({ page }) => {
			await page.setViewportSize({ width: 360, height: 700 });
			await board(page, PAGE, edit);
			const menu = page.locator('#sort-tools-menu');
			await button(page, 'sort-tools-button').click();
			const inside = async() => {
				const box = await menu.boundingBox();
				const width = await page.evaluate(() => document.documentElement.clientWidth);
				return box.x >= 7.5 && box.x + box.width <= width - 7.5;
			};
			expect(await inside()).toBe(true);
			expect(await menu.getAttribute('style')).toMatch(/translateX/);

			await page.setViewportSize({ width: 330, height: 700 });
			await expect.poll(inside).toBe(true);
			// From lg up the template's place is right
			await page.setViewportSize({ width: 1200, height: 700 });
			await expect.poll(() => menu.evaluate(element => element.style.transform)).toBe('');
		});
	}
});

test.describe('phone menu', () => {
	test.use({ viewport: { width: 390, height: 800 } });
	const open = async(page) => {
		await board(page, PAGE);
		await activate(button(page, 'mobile-menu-button'));
		await expectMenu(page, 'mobile-menu-button', true);
	};

	test('opens, changes its icon and closes', async({ page }) => {
		await open(page);
		await expect(page.locator('#hamburger-icon')).toBeHidden();
		await expect(page.locator('#close-icon')).toBeVisible();
		await page.keyboard.press('Enter');
		await expectMenu(page, 'mobile-menu-button', false);
		await expect(page.locator('#hamburger-icon')).toBeVisible();
	});

	test('closes the other menus, and they close it', async({ page }) => {
		await board(page, PAGE);
		await button(page, 'user-menu-button').click();
		await button(page, 'mobile-menu-button').click();
		await expectMenu(page, 'user-menu-button', false);
		await expectMenu(page, 'mobile-menu-button', true);
		await button(page, 'user-menu-button').click();
		await expectMenu(page, 'mobile-menu-button', false);
	});

	test('Escape closes it from the button and from inside', async({ page }) => {
		await open(page);
		await page.keyboard.press('Escape');
		await expectMenu(page, 'mobile-menu-button', false);
		await page.keyboard.press('Enter');
		await page.getByRole('link', { name: 'FAQ' }).focus();
		await expectMenu(page, 'mobile-menu-button', true);
		await page.keyboard.press('Escape');
		await expectMenu(page, 'mobile-menu-button', false);
		await expect(button(page, 'mobile-menu-button')).toBeFocused();
	});

	test('leaving it closes it', async({ page }) => {
		await open(page);
		await page.getByRole('link', { name: 'FAQ' }).focus();
		await page.locator('#crumb-index').focus();
		await expectMenu(page, 'mobile-menu-button', false);
		await activate(button(page, 'mobile-menu-button'));
		await page.locator('#site-hero').click();
		await expectMenu(page, 'mobile-menu-button', false);
	});
});

test.describe('colour scheme', () => {
	const isDark = page => page.evaluate(() => document.documentElement.classList.contains('dark'));
	const stored = page => page.evaluate(() => localStorage.getItem('neptune-theme'));
	const label = page => page.locator('#theme-switch [data-theme-label]:not(.hidden)');

	test('goes from auto to light, dark and back, and follows the system on auto', async({ page }) => {
		await page.emulateMedia({ colorScheme: 'dark' });
		await board(page, PAGE);
		await button(page, 'user-menu-button').click();
		await expect(label(page)).toHaveText('Auto');
		expect(await isDark(page)).toBe(true);

		for (const [name, dark, value] of [['Light', false, 'light'], ['Dark', true, 'dark'], ['Auto', true, null]]) {
			await button(page, 'theme-switch').click();
			await expect(label(page)).toHaveText(name);
			await expect(page.locator('#theme-switch [data-theme-icon]:not(.hidden)')).toHaveCount(1);
			expect(await isDark(page)).toBe(dark);
			expect(await stored(page)).toBe(value);
		}

		await page.emulateMedia({ colorScheme: 'light' });
		await expect.poll(() => isDark(page)).toBe(false);
	});

	test('a choice made in another tab applies here', async({ page }) => {
		await board(page, PAGE);
		await page.evaluate(() => {
			localStorage.setItem('neptune-theme', 'dark');
			window.dispatchEvent(new StorageEvent('storage', { key: 'something-else' }));
		});
		expect(await isDark(page)).toBe(false);
		await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'neptune-theme' })));
		expect(await isDark(page)).toBe(true);
	});

	test('works for this page when storage is blocked', async({ page }) => {
		await page.addInitScript(() => Object.defineProperty(window, 'localStorage', {
			get() {
				throw new DOMException('Blocked', 'SecurityError');
			},
		}));
		await board(page, PAGE);
		await button(page, 'user-menu-button').click();
		await button(page, 'theme-switch').click();
		await button(page, 'theme-switch').click();
		await expect(label(page)).toHaveText('Dark');
		expect(await isDark(page)).toBe(true);
	});
});

test.describe('page frame', () => {
	test('the bar repeats the board\'s name once the hero is out of view', async({ page }) => {
		await board(page, PAGE);
		const brand = page.locator('.c-bar-brand-reveal');
		await expect(brand).toHaveAttribute('aria-hidden', 'true');
		expect(await brand.evaluate(element => element.inert)).toBe(true);
		await page.evaluate(() => window.scrollTo(0, 1000));
		await expect(brand).toHaveAttribute('aria-hidden', 'false');
		expect(await brand.evaluate(element => element.inert)).toBe(false);
		await expect(page.locator('body')).toHaveClass(/hero-out/);
		await page.evaluate(() => window.scrollTo(0, 0));
		await expect(brand).toHaveAttribute('aria-hidden', 'true');
	});

	test('back to top appears after some scrolling and takes the focus along', async({ page }) => {
		await board(page, PAGE);
		const link = page.locator('[data-back-to-top]');
		await expect(link).toBeHidden();
		await page.evaluate(() => window.scrollTo(0, 1000));
		await expect(link).toBeVisible();
		await link.click();
		await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
		await expect(page.locator('#main-content')).toBeFocused();
		await expect(link).toBeHidden();
		expect(page.url()).not.toContain('#top');
	});

	test('the last breadcrumb is the current page, whatever its session id', async({ page }) => {
		await board(page, 'header.html?f=2');
		await expect(page.locator('[aria-current="page"]')).toHaveCount(1);
		await expect(page.locator('#crumb-last')).toHaveAttribute('aria-current', 'page');
	});

	for (const [name, url, edit] of [
		['another page', 'header.html?f=3', undefined],
		['a page the template marked', 'header.html?f=2', markup => markup.replace('id="crumb-index"', 'id="crumb-index" aria-current="true"')],
	]) {
		test(`the last breadcrumb isn't marked on ${name}`, async({ page }) => {
			await board(page, url, edit);
			await expect(page.locator('#crumb-last')).not.toHaveAttribute('aria-current');
		});
	}

	const fontAwesome = extra => markup => markup.replace('</head>', `<link id="font-awesome" href="/cdn/all.min.css" rel="stylesheet" data-fallback="/assets/css/font-awesome.min.css">${extra}</head>`);

	test('Font Awesome comes from the board when the CDN fails', async({ page }) => {
		await board(page, PAGE, fontAwesome(''));
		await expect(page.locator('link[href="/assets/css/font-awesome.min.css"]')).toHaveCount(1);
		await expect(page.locator('#font-awesome')).toHaveCount(0);
	});

	test('Font Awesome stays on the CDN when it works', async({ page }) => {
		await board(page, PAGE, fontAwesome('<style>.fa { font-family: "Font Awesome 6 Free"; }</style>'));
		await expect(page.locator('#font-awesome')).toHaveCount(1);
		await expect(page.locator('link[href="/assets/css/font-awesome.min.css"]')).toHaveCount(0);
	});

	test('the cookie notice gets the template\'s texts and the brand colours', async({ page }) => {
		await page.addInitScript(() => {
			window.cookieconsent = {
				initialise(options) {
					window.notice = options;
				},
			};
		});
		await board(page, PAGE, markup => markup
			.replace('</head>', '<style>:root { --brand-100: 0 100% 90%; --brand-800: 120 100% 25%; --brand-900: 0 0% 0%; }</style></head>')
			.replace('\t<script src="/theme.js">', '\t<script data-cookie-consent data-message="We use cookies" data-dismiss="Got it" data-link="More" data-href="/privacy"></script>\n$&'));
		expect(await page.evaluate(() => window.notice)).toEqual({
			palette: { popup: { background: '#008000' }, button: { background: '#ffcccc', text: '#000000' } },
			theme: 'classic',
			content: { message: 'We use cookies', dismiss: 'Got it', link: 'More', href: '/privacy' },
		});
	});
});

test.describe('web push in the notifications', () => {
	const toggle = (page, id, hidden) => button(page, id).evaluate((element, value) => element.classList.toggle('hidden', value), hidden);

	test('subscribing hides the bar, says so and goes back to the bell', async({ page }) => {
		await board(page, PAGE);
		await button(page, 'notification-button').click();
		await button(page, 'subscribe_webpush_dropdown').focus();
		await toggle(page, 'subscribe_webpush_dropdown', true);
		await expect(page.locator('.webpush-subscribe')).toBeHidden();
		await expect(button(page, 'notification-button')).toBeFocused();
		await expect(page.locator('#c-announcer')).toHaveText('Subscribed');
	});

	test('the focus waits on the bell while the switch is disabled', async({ page }) => {
		await board(page, PAGE);
		const subscribe = button(page, 'subscribe_webpush_dropdown');
		const disable = disabled => subscribe.evaluate((element, value) => {
			element.disabled = value;
		}, disabled);

		// Turned down: back to the switch
		await button(page, 'notification-button').click();
		await subscribe.focus();
		await page.keyboard.press('Enter');
		await disable(true);
		await expect(button(page, 'notification-button')).toBeFocused();
		await disable(false);
		await expect(subscribe).toBeFocused();

		// Subscribed
		await page.keyboard.press('Enter');
		await disable(true);
		await expect(button(page, 'notification-button')).toBeFocused();
		await toggle(page, 'subscribe_webpush_dropdown', true);
		await disable(false);
		await expect(page.locator('.webpush-subscribe')).toBeHidden();
		await expect(button(page, 'notification-button')).toBeFocused();
		await expect(page.locator('#c-announcer')).toHaveText('Subscribed');
	});

	test('already subscribed, the bar stays hidden and nothing is said', async({ page }) => {
		await board(page, PAGE, markup => markup.replace('class="relative inline-flex h-5 w-9"', 'class="relative inline-flex h-5 w-9 hidden"'));
		await advance(page, 1100);
		await expect(button(page, 'notification-button')).not.toBeFocused();
		await expect(page.locator('#c-announcer')).toHaveText('');
		await button(page, 'notification-button').click();
		await expect(page.locator('.webpush-subscribe')).toBeHidden();
		await expect(button(page, 'notification-button')).toHaveAttribute('aria-expanded', 'true');
		await toggle(page, 'subscribe_webpush_dropdown', false);
		await expect(page.locator('.webpush-subscribe')).toBeVisible();
	});
});
