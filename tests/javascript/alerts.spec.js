import { test, expect } from './test';
import { advance, alertBox, board, expectAlert, scrim } from './helpers';

// phpbb.alert(), closeDarkenWrapper() and loadingIndicator(), which core and extensions call too
const PAGE = 'forms.html';

const open = async(page, title = 'Title', text = 'Text', delay = 0) => {
	await page.evaluate(([alertTitle, alertText, ms]) => {
		window.phpbb.alert(alertTitle, alertText);
		if (ms) {
			window.phpbb.closeDarkenWrapper(ms);
		}
	}, [title, text, delay]);
	await expectAlert(page, title, text);
};
const start = async(page) => {
	const mock = await board(page, PAGE);
	await page.locator('#usernote').focus();
	return mock;
};

for (const reducedMotion of ['reduce', 'no-preference']) {
	test.describe(`alert, motion: ${reducedMotion}`, () => {
		test.use({ contextOptions: { reducedMotion } });

		for (const [name, dismiss] of [
			['Escape', page => page.keyboard.press('Escape')],
			['Escape twice', async(page) => {
				await page.keyboard.press('Escape');
				await page.keyboard.press('Escape');
			}],
			['Enter', page => page.keyboard.press('Enter')],
			['the close button', page => alertBox(page).locator('.alert_close').click()],
			['Enter on the close button', page => alertBox(page).locator('.alert_close').press('Enter')],
			['a click on the backdrop', page => page.mouse.click(5, 5)],
		]) {
			test(`${name} closes it and gives the focus back`, async({ page }) => {
				const { visits } = await start(page);
				await open(page);

				await dismiss(page);
				await expect(alertBox(page)).toHaveCount(0);
				await expect(page.locator('#usernote')).toBeFocused();
				expect(visits).toEqual([]);
			});
		}

		test('closes by itself after its delay', async({ page }) => {
			await start(page);
			await open(page, 'Title', 'Text', 20000);

			// The bar only runs with motion allowed
			await expect(page.locator('.alert_countdown[hidden]')).toHaveCount(reducedMotion === 'reduce' ? 1 : 0);
			await advance(page, 15000);
			await expect(alertBox(page)).toHaveCount(1);
			await advance(page, 6000);
			await expect(alertBox(page)).toHaveCount(0);
			await expect(page.locator('#usernote')).toBeFocused();
		});
	});
}

test.describe('alert', () => {
	test('a click inside keeps it open', async({ page }) => {
		await start(page);
		await open(page);

		await alertBox(page).locator('.alert_text').click();
		await advance(page, 2000);
		await expect(alertBox(page)).toHaveCount(1);
	});

	test('a new one replaces the old one, and the focus still goes back to the page', async({ page }) => {
		await start(page);
		await open(page, 'First', 'One', 5000);
		await open(page, 'Second', 'Two');

		// The first one's countdown must not close the second
		await advance(page, 10000);
		await expectAlert(page, 'Second', 'Two');
		await page.keyboard.press('Escape');
		await expect(alertBox(page)).toHaveCount(0);
		await expect(page.locator('#usernote')).toBeFocused();
	});

	test('waits while the pointer is on it, then gives the full time again', async({ page }) => {
		await start(page);
		await open(page, 'Title', 'Text', 20000);

		await alertBox(page).locator('.alert_text').hover();
		await advance(page, 60000);
		await expect(alertBox(page)).toHaveCount(1);
		await page.mouse.move(5, 5);
		await advance(page, 15000);
		await expect(alertBox(page)).toHaveCount(1);
		await advance(page, 6000);
		await expect(alertBox(page)).toHaveCount(0);
	});

	test('stays once the reader uses it', async({ page }) => {
		await start(page);
		await open(page, 'Title', 'Text', 5000);

		await page.keyboard.press('Tab');
		await advance(page, 60000);
		await expect(alertBox(page)).toHaveCount(1);
	});

	test('falls back to the browser\'s alert without its template', async({ page }) => {
		await start(page);
		// Not a real dialog: WebKit can hang when its page closes right after one
		const messages = await page.evaluate(() => {
			const said = [];
			window.alert = text => said.push(text);
			document.getElementById('phpbb_alert').remove();
			window.phpbb.alert('Title', 'Some <strong>bold</strong> text');
			return said;
		});
		expect(messages).toEqual(['Title\n\nSome bold text']);
	});

	test('closeDarkenWrapper() without an alert does nothing', async({ page }) => {
		await start(page);
		await page.evaluate(() => window.phpbb.closeDarkenWrapper(100));
		await advance(page, 2000);
		await expect(page.locator('#usernote')).toBeFocused();
	});
});

test.describe('loading indicator', () => {
	test('is announced, there is one of it, and it fades out', async({ page }) => {
		await start(page);
		await page.evaluate(() => {
			window.phpbb.loadingIndicator();
			window.indicator = window.phpbb.loadingIndicator();
		});
		await expect(scrim(page)).toHaveCount(1);
		await expect(page.locator('#c-announcer')).toHaveText('Loading...');

		await page.evaluate(() => window.indicator.fadeOut(100));
		await expect(scrim(page)).toHaveCount(0);
		await expect(page.locator('#c-announcer')).toHaveText('');
	});

	test('reports a timeout when its caller never removes it', async({ page }) => {
		await start(page);
		await page.evaluate(() => {
			window.phpbb.loadingIndicator();
		});

		await advance(page, 60000);
		await expect(scrim(page)).toHaveCount(1);
		await advance(page, 6000);
		await expectAlert(page, 'Error', 'Request timed out.');
		await expect(scrim(page)).toHaveCount(0);
	});
});
