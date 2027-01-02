import { test, expect } from './test';
import { activate, advance, board } from './helpers';

const PAGE = 'recaptcha.html';
const V3 = markup => markup.replace(/<div class="g-recaptcha"[^>]*><\/div>/,
	'<input class="g-recaptcha" type="hidden" name="recaptcha_action" value="register" data-recaptcha-v3="key"><input type="hidden" name="recaptcha_token" value="">');

/** Google's script: execute() records its arguments and, for v3, answers as the test wants */
const google = (page, answer) => page.addInitScript((kind) => {
	window.checks = [];
	window.grecaptcha = {
		ready: callback => callback(),
		execute(...args) {
			window.checks.push(args);
			if (kind === 'throws') {
				throw new Error('No');
			}
			return { token: Promise.resolve('token'), fails: Promise.reject(new Error('No')), hangs: new Promise(() => {}) }[kind];
		},
	};
	window.addEventListener('unhandledrejection', event => event.preventDefault());
}, answer);
const checks = page => page.evaluate(() => window.checks);
const sent = async(page, posts) => {
	await expect(page).toHaveTitle('Plain page');
	expect(posts).toHaveLength(1);
	return Object.fromEntries(new URLSearchParams(posts[0]));
};

test.describe('reCAPTCHA v2', () => {
	test('checks first, then submits with the pressed button', async({ page }) => {
		await google(page, 'hangs');
		const { visits, posts } = await board(page, PAGE);
		await page.evaluate(() => {
			window.phpbbRecaptchaOnLoad();
			// Google may call it twice
			window.phpbbRecaptchaOnLoad();
		});
		await page.locator('#preview').click();
		await expect.poll(() => checks(page)).toEqual([[]]);
		expect(visits).toEqual([]);
		await page.evaluate(() => window.phpbbRecaptchaOnSubmit());
		expect(await sent(page, posts)).toEqual({ username: 'Ada', preview: '1' });
	});

	test('submits when Google\'s script throws', async({ page }) => {
		await google(page, 'throws');
		const { posts } = await board(page, PAGE);
		await page.evaluate(() => window.phpbbRecaptchaOnLoad());
		await page.locator('#submit').click();
		expect(await sent(page, posts)).toEqual({ username: 'Ada', submit: 'Submit' });
	});

	test('is a normal form when Google\'s script is blocked', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await page.locator('#submit').click();
		expect(await sent(page, posts)).toEqual({ username: 'Ada', submit: 'Submit' });
	});
});

test.describe('reCAPTCHA v3', () => {
	const form = token => ({ username: 'Ada', recaptcha_action: 'register', recaptcha_token: token, submit: 'Submit' });

	test('sends the token with the form', async({ page }) => {
		await google(page, 'token');
		const { posts } = await board(page, PAGE, V3);
		await activate(page.locator('#submit'));
		expect(await sent(page, posts)).toEqual(form('token'));
	});

	test('asks Google for this action', async({ page }) => {
		await google(page, 'hangs');
		await board(page, PAGE, V3);
		await page.locator('#submit').click();
		await expect.poll(() => checks(page)).toEqual([['key', { action: 'register' }]]);
	});

	for (const kind of ['fails', 'throws']) {
		test(`submits without a token when the check ${kind}`, async({ page }) => {
			await google(page, kind);
			const { posts } = await board(page, PAGE, V3);
			await page.locator('#submit').click();
			expect(await sent(page, posts)).toEqual(form(''));
		});
	}

	test('submits without a token when Google hasn\'t answered after ten seconds', async({ page }) => {
		await google(page, 'hangs');
		const { visits, posts } = await board(page, PAGE, V3);
		await page.locator('#submit').click();
		await expect.poll(() => checks(page)).toHaveLength(1);
		await advance(page, 8000);
		expect(visits).toEqual([]);
		// Not advance(): the page goes away on the way
		await page.clock.fastForward(3000);
		expect(await sent(page, posts)).toEqual(form(''));
	});

	test('is a normal form when Google\'s script is blocked', async({ page }) => {
		const { posts } = await board(page, PAGE, V3);
		await page.locator('#submit').click();
		expect(await sent(page, posts)).toEqual(form(''));
	});
});
