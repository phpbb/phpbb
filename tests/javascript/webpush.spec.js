import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'webpush.html';
const button = (page, name) => page.locator(`#${name}_webpush`);

/** Press a button whose click webpush.js would handle, then show or hide the buttons as it does */
const press = async(page, name) => {
	await page.locator('#ucp').evaluate(form => form.addEventListener('submit', event => event.preventDefault()));
	await button(page, name).focus();
	await page.keyboard.press('Enter');
};
const toggle = (page, states) => page.evaluate((all) => {
	Object.entries(all).forEach(([name, hidden]) => document.getElementById(`${name}_webpush`).classList.toggle('hidden', hidden));
}, states);

test.describe('web push options', () => {
	test('core\'s script gets its settings', async({ page }) => {
		await board(page, PAGE);
		expect(await page.evaluate(() => window.phpbbWebpushOptions)).toEqual({ serviceWorkerUrl: '/push/worker', subscriptions: [] });
	});

	test('broken settings don\'t stop the page', async({ page }) => {
		const errors = [];
		page.on('console', entry => entry.type() === 'error' && errors.push(entry.text()));
		await board(page, PAGE, markup => markup.replace(/content="\{[^"]*\}"/, 'content="{"'));
		expect(await page.evaluate(() => [typeof window.phpbbWebpushOptions, typeof window.phpbb.alert])).toEqual(['undefined', 'function']);
		await expect.poll(() => errors.some(text => text.includes('Invalid web push options'))).toBe(true);
	});

	test('subscribing and unsubscribing move the focus to the other button', async({ page }) => {
		await board(page, PAGE);
		await press(page, 'subscribe');
		await toggle(page, { subscribe: true, unsubscribe: false });
		await expect(button(page, 'unsubscribe')).toBeFocused();
		await expect(page.locator('.c-webpush')).toHaveClass(/is-subscribed/);
		await expect(page.locator('#c-announcer')).toHaveText('Subscribed');

		await page.keyboard.press('Enter');
		await toggle(page, { subscribe: false, unsubscribe: true });
		await expect(button(page, 'subscribe')).toBeFocused();
		await expect(page.locator('.c-webpush')).not.toHaveClass(/is-subscribed/);
	});

	test('the focus survives the disabled subscribe button', async({ page }) => {
		await board(page, PAGE);
		const disable = disabled => button(page, 'subscribe').evaluate((element, value) => {
			element.disabled = value;
		}, disabled);

		// Turned down: back to the button
		await press(page, 'subscribe');
		await disable(true);
		await expect(page.locator('.c-webpush')).toBeFocused();
		await disable(false);
		await expect(button(page, 'subscribe')).toBeFocused();

		// Subscribed
		await page.keyboard.press('Enter');
		await disable(true);
		await expect(page.locator('.c-webpush')).toBeFocused();
		await toggle(page, { subscribe: true, unsubscribe: false });
		await disable(false);
		await expect(button(page, 'unsubscribe')).toBeFocused();
		await expect(page.locator('#c-announcer')).toHaveText('Subscribed');
	});

	test('someone who has moved on keeps the focus', async({ page }) => {
		await board(page, PAGE);
		await press(page, 'subscribe');
		await page.locator('#other').focus();
		await toggle(page, { subscribe: true, unsubscribe: false });
		await expect(page.locator('.c-webpush')).toHaveClass(/is-subscribed/);
		await expect(page.locator('#other')).toBeFocused();
		await expect(page.locator('#c-announcer')).toHaveText('');
	});

	test('the test button gets the focus back once it is usable', async({ page }) => {
		await board(page, PAGE);
		await toggle(page, { subscribe: true, unsubscribe: false, test: false });
		const disable = disabled => button(page, 'test').evaluate((element, value) => {
			element.disabled = value;
		}, disabled);

		await button(page, 'test').focus();
		await disable(true);
		await expect(page.locator('.c-webpush')).toBeFocused();
		await disable(false);
		await expect(button(page, 'test')).toBeFocused();
		await expect(page.locator('.c-webpush')).not.toHaveAttribute('tabindex');

		// Not when the reader has gone on meanwhile
		await disable(true);
		await expect(page.locator('.c-webpush')).toBeFocused();
		await page.locator('#other').focus();
		await disable(false);
		await expect(page.locator('#other')).toBeFocused();
	});

	test('"Subscribe again" hands over to the test button when it goes', async({ page }) => {
		await board(page, PAGE);
		await toggle(page, { test: false, resubscribe: false });
		await button(page, 'resubscribe').focus();
		await toggle(page, { resubscribe: true });
		await expect(button(page, 'test')).toBeFocused();
	});
});
