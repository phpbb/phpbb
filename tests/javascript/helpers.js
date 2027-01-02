import fs from 'fs';
import path from 'path';
import { expect } from '@playwright/test';

/** Never reached: board() answers every request to it */
const ORIGIN = 'http://board.test';

const NEPTUNE = path.join(__dirname, '..', '..', 'phpBB', 'styles', 'neptune');
const ASSETS = path.join(__dirname, '..', '..', 'phpBB', 'assets', 'javascript');
const FIXTURES = path.join(__dirname, 'fixtures');

/** The scripts and styles a fixture page can load from / */
const FILES = {
	'stylesheet.css': path.join(NEPTUNE, 'theme', 'stylesheet.css'),
	'theme.js': path.join(NEPTUNE, 'js', 'theme.js'),
	'attachments.js': path.join(NEPTUNE, 'js', 'attachments.js'),
	'mentions.js': path.join(NEPTUNE, 'js', 'mentions.js'),
	'emoji-picker.js': path.join(NEPTUNE, 'js', 'emoji-picker.js'),
	'avatars.js': path.join(NEPTUNE, 'js', 'avatars.js'),
	'timezone.js': path.join(NEPTUNE, 'js', 'timezone.js'),
	'tribute.min.js': path.join(ASSETS, 'tribute.min.js'),
	'cropper.min.js': path.join(ASSETS, 'cropper.min.js'),
	'hermite.js': path.join(ASSETS, 'hermite.js'),
	'cropper.min.css': path.join(ASSETS, '..', 'css', 'cropper.min.css'),
};

export const fixture = name => fs.readFileSync(path.join(FIXTURES, name), 'utf8');

/** Answers for board(): what core, PHP or the network can send back */
export const json = (body, status = 200) => route => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
export const html = (body, status = 200) => route => route.fulfill({ status, contentType: 'text/html', body });
export const networkError = () => route => route.abort('failed');
/** The request stays open until the page aborts it */
export const hang = () => () => {};

/** Hold an answer back until release() is called */
export const later = (response) => {
	let release;
	const released = new Promise((resolve) => {
		release = resolve;
	});
	return Object.assign(async(route) => {
		await released;
		await response(route);
	}, { release });
};

/** trigger_error() for an AJAX request (msg_handler() in includes/functions.php) */
export const coreMessage = (text, extra = {}) => json({
	MESSAGE_TITLE: 'Information',
	MESSAGE_TEXT: text,
	S_USER_WARNING: false,
	S_USER_NOTICE: true,
	REFRESH_DATA: null,
	...extra,
});

/** An exception for an AJAX request (phpbb\event\kernel_exception_subscriber) */
export const coreException = (message, status) => json({ message }, status);

/** confirm_box() for an AJAX request */
export const coreConfirm = (body, action) => json({
	MESSAGE_BODY: body,
	MESSAGE_TITLE: 'Delete topic',
	MESSAGE_TEXT: 'Are you sure you want to delete this topic?',
	YES_VALUE: 'Yes',
	S_CONFIRM_ACTION: action,
	S_HIDDEN_FIELDS: '',
});

/**
 * Open a fixture page with the style's real scripts and stylesheet.css.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} name File in fixtures/, with a query or fragment if the test needs one
 * @param {function(string): string} edit Changes the page's markup, for a test that needs other settings
 * @param {Object<string, string>} pages Fixtures for further pages, by path: for an iframe or a tab
 * @returns {Promise<{answer: function(...function): void, requests: object[], visits: string[], posts: string[]}>}
 *   answer() queues one answer per script request, requests lists those requests, and visits the
 *   pages the browser was sent to after the fixture, with their form data in posts
 */
export const board = async(page, name, edit = markup => markup, pages = {}) => {
	const queue = [];
	const requests = [];
	const visits = [];
	const posts = [];
	const start = ORIGIN + '/' + name;
	const files = { ['/' + name.replace(/#.*/, '')]: name.replace(/[?#].*/, ''), ...pages };
	const markup = file => fixture(file).replace('\t<!-- footer.html -->\n', () => fixture('footer.html'));

	// Runs at normal speed; advance() moves it forward
	await page.clock.install();

	// The whole context, for tabs the page opens. WebKit reads the contents of a File through a blob:
	// request, which must reach the browser.
	await page.context().route(url => url.protocol !== 'blob:', (route) => {
		const request = route.request();
		const url = request.url();

		const document = request.isNavigationRequest() && files[url.slice(ORIGIN.length).replace(/#.*/, '')];
		if (document) {
			return route.fulfill({ contentType: 'text/html', body: edit(markup(document)) });
		}
		const file = FILES[url.slice(ORIGIN.length + 1)];
		if (file) {
			return route.fulfill({ path: file });
		}
		if (request.isNavigationRequest()) {
			visits.push(url.slice(ORIGIN.length));
			posts.push(request.postData() || '');
			return route.fulfill({ contentType: 'text/html', body: '<title>Plain page</title>' });
		}
		if (['fetch', 'xhr'].includes(request.resourceType())) {
			requests.push({
				url: url.slice(ORIGIN.length),
				method: request.method(),
				headers: request.headers(),
				body: request.postData() || '',
			});
			const next = queue.shift();
			return next ? next(route) : route.fulfill({ status: 500, body: 'No answer queued for ' + url });
		}
		// Fonts and the like
		return route.fulfill({ status: 404, body: '' });
	});

	await page.goto(start);

	return {
		answer: (...answers) => queue.push(...answers),
		requests,
		visits,
		posts,
	};
};

/**
 * Move the page's clock forward. A timer that is running during the jump makes Playwright's clock
 * (1.49) set the time back afterwards, so this pauses it and checks that the time was reached.
 *
 * @param {import('@playwright/test').Page} page
 * @param {number} ms More than 1000
 */
export const advance = async(page, ms) => {
	const now = () => page.evaluate(() => Date.now());
	const target = await now() + ms;
	await page.clock.pauseAt(target - ms + 1000);
	for (let left = target - await now(); left > 0; left = target - await now()) {
		await page.clock.fastForward(left);
	}
	await page.clock.resume();
};

/**
 * Do something while the page's clock stands still, for steps that have to fit in a script's short
 * wait: a busy machine can take longer than that for a single key.
 *
 * @param {import('@playwright/test').Page} page
 * @param {function(): Promise<void>} steps
 */
export const atOnce = async(page, steps) => {
	await page.clock.pauseAt(await page.evaluate(() => Date.now()) + 1000);
	await steps();
	await page.clock.resume();
};

/** Type into the focused field without a pause, so a script that waits for one asks the server once */
export const type = (page, text) => atOnce(page, () => page.keyboard.type(text));

/** Activate a link with the keyboard: Safari doesn't focus a link on click */
export const activate = async(link) => {
	await link.focus();
	await link.press('Enter');
};

export const alertBox = page => page.locator('dialog.phpbb-alert');
export const confirmBox = page => page.locator('dialog.c-confirm-dialog');
export const scrim = page => page.locator('#loading_indicator');

export const expectAlert = async(page, title, text) => {
	await expect(alertBox(page)).toHaveCount(1);
	await expect(alertBox(page)).toBeVisible();
	await expect(alertBox(page).locator('.alert_title')).toHaveText(title);
	await expect(alertBox(page).locator('.alert_text')).toHaveText(text);
};
