import { test, expect } from './test';
import { activate, advance, alertBox, board, coreException, coreMessage, expectAlert, hang, html, json, later, networkError } from './helpers';

const PAGE = 'avatars.html';
const URL_ = '/ucp.php?i=ucp_profile&mode=avatar';
const FAILED = 'Something went wrong when processing your request.';
/** ucp_profile.php */
const saved = json({
	success: true,
	MESSAGE_TITLE: 'Information',
	MESSAGE_TEXT: 'Your profile has been updated.',
	REFRESH_DATA: { time: 3, url: '/ucp.php?i=ucp_profile&amp;mode=avatar', text: 'Return to the User Control Panel' },
});
const refused = (...messages) => json({ success: false, error: { title: 'Information', messages } });

const input = page => page.locator('#avatar_upload_file');
const dialog = page => page.locator('#avatar-cropper');
const save = page => page.locator('#avatar-cropper-save');
const error = page => page.locator('#avatar-cropper-error');
const zoom = page => page.locator('#avatar-cropper-zoom');
const tool = (page, name) => dialog(page).getByRole('button', { name, exact: true });
const current = page => page.locator('.c-avatar-box img');

const start = async(page, answers = [], edit) => {
	// Browsers don't hand out a request body with files in it, so keep what goes into it
	await page.addInitScript(() => {
		const { fetch } = window;
		window.sent = [];
		window.fetch = (url, options) => {
			window.sent.push([...options.body]);
			return fetch(url, options);
		};
	});
	const mock = await board(page, PAGE, edit);
	mock.answer(...answers);
	return mock;
};

/** A picture with a red left half and a blue right half */
const picture = async(page, width, height, type = 'image/png', name = 'me.photo.png') => {
	const url = await page.evaluate(([w, h, mime]) => {
		const canvas = Object.assign(document.createElement('canvas'), { width: w, height: h });
		const context = canvas.getContext('2d');
		context.fillStyle = '#f00';
		context.fillRect(0, 0, w, h);
		context.fillStyle = '#00f';
		context.fillRect(w / 2, 0, w / 2, h);
		return canvas.toDataURL(mime);
	}, [width, height, type]);
	return { name, mimeType: type, buffer: Buffer.from(url.split(',')[1], 'base64') };
};
/** The same as a WebP, 100 by 50: not every browser can write one */
const WEBP = 'UklGRioAAABXRUJQVlA4TB4AAAAvY0AMAA8Q87//8x8OyKRtAvOvuR52RfQ/qmrA+QA=';
const choose = async(page, ...args) => {
	await input(page).setInputFiles(await picture(page, ...args));
	await expect(dialog(page)).toBeVisible();
	await expect(page.locator('.cropper-crop-box')).toBeVisible();
};
/** The uploaded picture: its size, and its colour (r or b) at a point given as fractions */
const examine = (page, find, points = []) => page.evaluate(async([source, spots]) => {
	const file = source === 'fetch' ? window.sent.at(-1).find(([key]) => key === 'avatar_upload_file')[1] : window.submitted.file;
	const bitmap = await createImageBitmap(file);
	const canvas = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height });
	const context = canvas.getContext('2d');
	context.drawImage(bitmap, 0, 0);
	return {
		name: file.name,
		type: file.type,
		size: [bitmap.width, bitmap.height],
		colours: spots.map(([x, y]) => {
			const [r, , b] = context.getImageData(Math.floor(x * bitmap.width), Math.floor(y * bitmap.height), 1, 1).data;
			return r > b ? 'r' : 'b';
		}).join(''),
	};
}, [find, points]);
const fields = page => page.evaluate(() => Object.fromEntries(window.sent.at(-1).filter(([, value]) => typeof value === 'string')));
const LEFT_RIGHT = [[0.1, 0.5], [0.9, 0.5]];
const TOP_BOTTOM = [[0.5, 0.1], [0.5, 0.9]];

test.describe('avatars', () => {
	test('crops, scales and saves in one step, then opens the profile', async({ page }) => {
		const { requests, visits } = await start(page, [saved]);
		await page.locator('#avatar_delete').check();
		await choose(page, 200, 100);
		await save(page).click();
		await expectAlert(page, 'Information', 'Your profile has been updated.');
		await expect(dialog(page)).toBeHidden();

		expect(requests).toHaveLength(1);
		expect(requests[0]).toMatchObject({ method: 'POST', url: URL_ });
		expect(requests[0].headers['x-requested-with']).toBe('XMLHttpRequest');
		expect(await examine(page, 'fetch', LEFT_RIGHT)).toEqual({ name: 'me.photo.png', type: 'image/png', size: [90, 90], colours: 'rb' });
		const sent = await fields(page);
		expect(sent).toMatchObject({ submit: 'Submit', avatar_driver: 'avatar_driver_upload', form_token: 'TOKEN', creation_time: '100' });
		// Or core would ask to confirm the deletion
		expect(sent).not.toHaveProperty('avatar_delete');
		await expect(page.locator('#avatar_delete')).not.toBeChecked();

		await expect(current(page)).toHaveAttribute('src', /^data:image\/png/);
		await expect(current(page)).toHaveAttribute('width', '90');
		await expect(page).toHaveTitle('Plain page', { timeout: 10000 });
		expect(visits).toEqual([URL_]);
	});

	for (const [name, from, to] of [['a small one keeps its size', [50, 50], [50, 50]], ['one below the minimum is enlarged', [10, 10], [20, 20]]]) {
		test(name, async({ page }) => {
			await start(page, [saved]);
			await choose(page, ...from);
			await save(page).click();
			await expect(alertBox(page)).toBeVisible();
			expect((await examine(page, 'fetch')).size).toEqual(to);
		});
	}

	test('a photo stays a JPEG', async({ page }) => {
		await start(page, [saved]);
		await choose(page, 200, 100, 'image/jpeg', 'me.jpeg');
		await save(page).click();
		await expect(alertBox(page)).toBeVisible();
		expect(await examine(page, 'fetch', LEFT_RIGHT)).toEqual({ name: 'me.jpg', type: 'image/jpeg', size: [90, 90], colours: 'rb' });
	});

	test('or becomes a PNG on a board that takes no JPEG', async({ page }) => {
		await start(page, [saved], markup => markup.replace('data-allowed-extensions=".gif,.jpg,.jpeg,.png"', 'data-allowed-extensions=".gif,.png"'));
		await choose(page, 200, 100, 'image/jpeg', 'me.jpeg');
		await save(page).click();
		await expect(alertBox(page)).toBeVisible();
		expect(await examine(page, 'fetch')).toMatchObject({ name: 'me.png', type: 'image/png' });
	});

	test('a WebP stays one on a board that takes them', async({ page }) => {
		await start(page, [saved], markup => markup.replaceAll('.jpeg,.png"', '.jpeg,.png,.webp"'));
		await input(page).setInputFiles({ name: 'me.webp', mimeType: 'image/webp', buffer: Buffer.from(WEBP, 'base64') });
		await expect(page.locator('.cropper-crop-box')).toBeVisible();
		await save(page).click();
		await expect(alertBox(page)).toBeVisible();
		expect(await examine(page, 'fetch', LEFT_RIGHT)).toMatchObject({ name: 'me.webp', type: 'image/webp', colours: 'rb' });
		// The script sets the name and type itself, but phpBB looks at the content
		const content = await page.evaluate(() => window.sent.at(-1).find(([key]) => key === 'avatar_upload_file')[1].slice(8, 12).text());
		expect(content).toBe('WEBP');
	});

	test('a group\'s goes with the group form', async({ page }) => {
		const { requests } = await start(page, [], markup => markup.replace('name="submit" value="Submit"', 'name="update" value="Submit"'));
		await page.locator('#avatar_delete').check();
		await page.evaluate(() => {
			document.getElementById('ucp').addEventListener('submit', (event) => {
				event.preventDefault();
				const data = new FormData(event.target);
				window.submitted = { button: event.submitter?.name, file: data.get('avatar_upload_file'), remove: data.has('avatar_delete') };
			});
		});
		await choose(page, 200, 100);
		await save(page).click();
		await expect(dialog(page)).toBeHidden();
		await page.waitForFunction(() => window.submitted);
		expect(await page.evaluate(() => [window.submitted.button, window.submitted.remove])).toEqual(['update', false]);
		expect(await examine(page, 'form')).toMatchObject({ name: 'me.photo.png', size: [90, 90] });
		expect(requests).toEqual([]);
	});
});

test.describe('avatars, tools', () => {
	const shot = async(page, points) => {
		await save(page).click();
		await expect(alertBox(page)).toBeVisible();
		return (await examine(page, 'fetch', points)).colours;
	};

	test('flips', async({ page }) => {
		await start(page, [saved]);
		await choose(page, 200, 100);
		await tool(page, 'Flip horizontally').click();
		expect(await shot(page, LEFT_RIGHT)).toBe('br');
	});

	for (const [name, colours] of [['Rotate right', 'rb'], ['Rotate left', 'br']]) {
		test(name, async({ page }) => {
			await start(page, [saved]);
			await choose(page, 100, 100);
			await tool(page, name).click();
			expect(await shot(page, TOP_BOTTOM)).toBe(colours);
		});
	}

	test('reset takes everything back', async({ page }) => {
		await start(page, [saved]);
		await choose(page, 200, 100);
		await tool(page, 'Flip horizontally').click();
		await zoom(page).fill('50');
		await tool(page, 'Reset').click();
		await expect(zoom(page)).toHaveValue('0');
		expect(await shot(page, LEFT_RIGHT)).toBe('rb');
	});

	test('the slider and the buttons zoom, and the slider follows', async({ page }) => {
		await start(page);
		await choose(page, 200, 100);
		const width = () => page.locator('.cropper-canvas').evaluate(element => element.getBoundingClientRect().width);
		const whole = await width();
		await zoom(page).fill('100');
		await expect.poll(async() => Math.round(await width() / whole)).toBe(4);
		await zoom(page).fill('0');
		await expect.poll(async() => Math.round(await width() / whole * 10)).toBe(10);
		await tool(page, 'Zoom in').click();
		await expect(zoom(page)).toHaveValue(/^[1-9]/);
		await tool(page, 'Zoom out').click();
		await expect(zoom(page)).toHaveValue(/^[0-3]$/);
	});

	test('arrow keys move the picture', async({ page }) => {
		await start(page, [saved]);
		await choose(page, 200, 100);
		await page.locator('.c-avatar-cropper-stage').focus();
		for (let i = 0; i < 40; i++) {
			await page.keyboard.press('ArrowRight');
		}
		// Only the left half is left in the frame
		expect(await shot(page, LEFT_RIGHT)).toBe('rr');
	});

	test('the frame cannot get smaller than the minimum', async({ page }) => {
		await start(page, [saved]);
		await choose(page, 200, 100);
		const box = await page.locator('.cropper-crop-box').boundingBox();
		await page.mouse.move(box.x + box.width - 1, box.y + box.height - 1);
		await page.mouse.down();
		await page.mouse.move(box.x + 100, box.y + 100, { steps: 4 });
		await page.mouse.move(box.x + 6, box.y + 6, { steps: 4 });
		await page.mouse.up();
		// 20 of the picture's 200 pixels, which fill the stage
		const [frame, whole] = await Promise.all(['.cropper-crop-box', '.cropper-canvas'].map(part => page.locator(part).boundingBox()));
		expect(Math.round(frame.width / whole.width * 200)).toBe(20);
		await save(page).click();
		await expect(alertBox(page)).toBeVisible();
		expect((await examine(page, 'fetch')).size).toEqual([20, 20]);
	});
});

test.describe('avatars, closing', () => {
	for (const [name, close] of [
		['Cancel', page => tool(page, 'Cancel').click()],
		['the cross', page => tool(page, 'Close window').click()],
		['Escape', page => page.keyboard.press('Escape')],
	]) {
		test(`${name} forgets the file`, async({ page }) => {
			const { requests } = await start(page);
			await choose(page, 200, 100);
			await close(page);
			await expect(dialog(page)).toBeHidden();
			await expect(input(page)).toHaveValue('');
			await expect(page.locator('.cropper-container')).toHaveCount(0);
			await expect(page.locator('#avatar-cropper-image')).not.toHaveAttribute('src');
			expect(requests).toEqual([]);

			// The same one can be chosen again
			await choose(page, 200, 100);
		});
	}

	test('another avatar type forgets the file', async({ page }) => {
		await start(page);
		await input(page).setInputFiles({ name: 'me.txt', mimeType: 'text/plain', buffer: Buffer.from('x') });
		await expect(dialog(page)).toBeHidden();
		await expect(input(page)).not.toHaveValue('');
		await page.locator('#avatar_driver').selectOption('avatar_driver_gravatar');
		await expect(input(page)).toHaveValue('');
	});
});

test.describe('avatars, failed uploads', () => {
	for (const [name, response, text] of [
		['core refuses the picture', refused('The file is too big.', 'Try <strong>another</strong>.'), 'The file is too big.Try another.'],
		['the answer is an HTML page', html('<title>Login</title>'), FAILED],
		['core throws an exception', coreException('No avatars for you.', 403), 'No avatars for you.'],
		['the server fails', html('Oops', 500), FAILED],
		['the network fails', networkError(), FAILED],
	]) {
		test(`says so in the dialog when ${name}, and can try again`, async({ page }) => {
			const { requests, visits } = await start(page, [response, saved]);
			await choose(page, 200, 100);
			await activate(save(page));
			await expect(error(page)).toBeVisible();
			await expect(error(page)).toHaveText(text);
			await expect(error(page)).toBeInViewport();
			await expect(dialog(page)).toBeVisible();
			await expect(save(page)).toBeFocused();
			await expect(current(page)).toHaveAttribute('src', '/download/file.php?avatar=2.png');
			expect(visits).toEqual([]);

			await page.keyboard.press('Enter');
			await expect(alertBox(page)).toBeVisible();
			expect(requests).toHaveLength(2);
		});
	}

	test('a message from core instead of an answer is not a saved avatar', async({ page }) => {
		// trigger_error(): the board was disabled, or the account banned, since the page was opened
		await start(page, [coreMessage('Sorry but this board is currently unavailable.', { S_USER_WARNING: true, S_USER_NOTICE: false })]);
		await choose(page, 200, 100);
		await save(page).click();
		await expect(error(page)).toHaveText('Sorry but this board is currently unavailable.');
		await expect(dialog(page)).toBeVisible();
		await expect(alertBox(page)).toHaveCount(0);
		await expect(current(page)).toHaveAttribute('src', '/download/file.php?avatar=2.png');
	});

	test('scrolls the error into view on a small screen', async({ page }) => {
		await page.setViewportSize({ width: 360, height: 480 });
		await start(page, [refused('No.')]);
		await choose(page, 200, 100);
		await save(page).click();
		await expect(error(page)).toHaveText('No.');
		await expect(error(page)).toBeInViewport({ ratio: 0.9 });
	});

	test('gives up after 60 seconds', async({ page }) => {
		const { requests } = await start(page, [hang()]);
		await choose(page, 200, 100);
		await save(page).click();
		await expect.poll(() => requests.length).toBe(1);
		await advance(page, 50000);
		await expect(error(page)).toBeHidden();
		await advance(page, 11000);
		await expect(error(page)).toHaveText(FAILED);
		await expect(save(page)).toBeEnabled();
	});

	test('nothing works while it is being sent, Escape included', async({ page }) => {
		const answer = later(refused('No.'));
		const { requests } = await start(page, [answer]);
		await choose(page, 200, 100);
		await activate(save(page));
		await expect.poll(() => requests.length).toBe(1);
		await expect(dialog(page)).toHaveAttribute('aria-busy', 'true');
		await expect(save(page)).toHaveAttribute('aria-disabled', 'true');
		await expect(save(page)).toBeFocused();
		await expect(tool(page, 'Cancel')).toBeDisabled();
		await expect(zoom(page)).toBeDisabled();
		await page.keyboard.press('Enter');
		await page.keyboard.press('Escape');
		await expect(dialog(page)).toBeVisible();
		expect(requests).toHaveLength(1);

		answer.release();
		await expect(error(page)).toHaveText('No.');
		await expect(dialog(page)).toHaveAttribute('aria-busy', 'false');
		await expect(tool(page, 'Cancel')).toBeEnabled();
		await expect(save(page)).not.toHaveAttribute('aria-disabled');
	});

	test('a picture the browser cannot read is left to the server', async({ page }) => {
		const { posts } = await start(page);
		// Every address made for a file is given back once the picture was tried
		await page.evaluate(() => {
			const { revokeObjectURL } = URL;
			URL.revokeObjectURL = (url) => {
				window.tried = true;
				revokeObjectURL.call(URL, url);
			};
		});
		await input(page).setInputFiles({ name: 'me.png', mimeType: 'image/png', buffer: Buffer.from('nonsense') });
		await page.waitForFunction(() => window.tried);
		await expect(dialog(page)).toBeHidden();
		expect(await input(page).evaluate(element => element.files[0].name)).toBe('me.png');
		await page.locator('input[name="submit"]').click();
		await expect(page).toHaveTitle('Plain page');
		expect(posts).toHaveLength(1);
	});

	test('a type changed before the picture was read opens nothing', async({ page }) => {
		await start(page);
		const file = await picture(page, 200, 100);
		await page.evaluate(() => {
			document.getElementById('avatar_upload_file').addEventListener('change', () => {
				const select = document.getElementById('avatar_driver');
				select.value = 'avatar_driver_gravatar';
				select.dispatchEvent(new Event('change', { bubbles: true }));
			});
			const { revokeObjectURL } = URL;
			URL.revokeObjectURL = (url) => {
				window.tried = true;
				revokeObjectURL.call(URL, url);
			};
		});
		await input(page).setInputFiles(file);
		await page.waitForFunction(() => window.tried);
		await expect(dialog(page)).toBeHidden();
	});
});
