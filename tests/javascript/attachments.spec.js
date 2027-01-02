import { test, expect } from './test';
import { activate, advance, alertBox, board, expectAlert, hang, html, json, later, networkError } from './helpers';

const PAGE = 'attachments.html';
const URL_ = '/posting.php?mode=reply&t=7';

/** The two files the page starts with, newest first, as the server keeps them */
const TWO = { attach_id: 12, real_filename: 'two &amp; more.txt', filesize: 2048, attach_comment: '', is_orphan: 1 };
const ONE = { attach_id: 11, real_filename: 'one.txt', filesize: 10, attach_comment: '', is_orphan: 1 };
const entry = (id, name, filesize = 5) => ({ attach_id: id, real_filename: name, filesize, attach_comment: '', is_orphan: 1 });

/** message_parser::parse_attachments() */
const uploaded = (...data) => json({ data, download_url: `/download/file.php?mode=view&amp;id=${data[0].attach_id}` });
const refused = message => json({ jsonrpc: '2.0', id: 'id', error: { code: 105, message } });

const text = (name, content = 'hello') => ({ name, mimeType: 'text/plain', buffer: Buffer.from(content) });
const rows = page => page.locator('[data-attach-row]');
const rowOf = (page, name) => rows(page).filter({ hasText: name });
const remove = row => row.locator('[data-attach-delete]');
const status = page => page.locator('[data-attach-status]');
const message = page => page.locator('#message');
const browse = page => page.locator('[data-attach-browse]');

const start = async(page, answers = [], edit) => {
	// Browsers don't hand out a request body with files in it, so keep what goes into it
	await page.addInitScript(() => {
		window.sent = [];
		window.uploads = [];
		const { send } = XMLHttpRequest.prototype;
		XMLHttpRequest.prototype.send = function(body) {
			window.sent.push([...body]);
			window.uploads.push(this.upload);
			return send.call(this, body);
		};
	});
	const mock = await board(page, PAGE, edit);
	mock.answer(...answers);
	return mock;
};
const add = (page, ...files) => page.locator('[data-attach-input]').setInputFiles(files);
/** The fields of each request; a file as { name, text } */
const sent = page => page.evaluate(() => Promise.all(window.sent.map(async(fields) => Object.fromEntries(await Promise.all(
	fields.map(async([key, value]) => [key, value instanceof Blob ? { name: value.name, text: await value.text() } : value]),
)))));
const setting = (name, value) => markup => markup.replace(new RegExp(`data-attach-${name}="[^"]*"`), `data-attach-${name}="${value}"`);

test.describe('attachments', () => {
	test('replaces the plain form with the uploader', async({ page }) => {
		await start(page);
		await expect(page.locator('#attach-panel-basic')).toHaveCount(0);
		await expect(browse(page)).toBeVisible();
		await expect(browse(page)).toHaveAttribute('aria-disabled', 'false');
		await expect(rows(page)).toHaveCount(2);
	});

	test('uploads a file and turns its row into a normal one', async({ page }) => {
		const { requests, visits } = await start(page, [uploaded(entry(13, 'new &lt;1&gt;.txt', 1536), TWO, ONE)]);
		await page.locator('#comment_list_1').fill('My comment');
		await add(page, text('new <1>.txt'));

		const row = rows(page).first();
		await expect(row).toHaveAttribute('data-attach-id', '13');
		await expect(row.locator('[data-attach-name] a')).toHaveText('new <1>.txt');
		await expect(row.locator('[data-attach-name] a')).toHaveAttribute('href', '/download/file.php?mode=view&id=13');
		await expect(row.locator('[data-attach-size]')).toHaveText('1.5 KiB');
		await expect(row.locator('[data-attach-progress]')).toHaveCount(0);
		await expect(row.locator('[data-attach-inline]')).toBeVisible();
		await expect(row.getByLabel('File comment: new <1>.txt')).toHaveAttribute('name', 'comment_list[0]');
		await expect(status(page)).toHaveText('Uploaded 1/1 files');

		// The others moved down by one, fields included
		await expect(rowOf(page, 'one.txt').locator('[data-attach-comment]')).toHaveAttribute('name', 'comment_list[2]');
		await expect(rowOf(page, 'one.txt').locator('[name="attachment_data[2][attach_id]"]')).toHaveValue('11');
		await expect(remove(rowOf(page, 'one.txt'))).toHaveAttribute('name', 'delete_file[2]');
		await expect(rowOf(page, 'two & more').locator('[name="attachment_data[1][real_filename]"]')).toHaveValue('two & more.txt');

		expect(requests).toHaveLength(1);
		expect(requests[0]).toMatchObject({ method: 'POST', url: URL_ });
		expect(requests[0].headers).toMatchObject({ 'x-phpbb-using-plupload': '1', 'x-requested-with': 'XMLHttpRequest' });
		const [fields] = await sent(page);
		expect(fields).toMatchObject({
			'attachment_data[0][attach_id]': '12',
			'attachment_data[0][real_filename]': 'two & more.txt',
			'attachment_data[1][attach_id]': '11',
			'attachment_data[1][attach_comment]': 'My comment',
			'comment_list[1]': 'My comment',
			creation_time: '100',
			form_token: 'TOKEN',
			add_file: 'Add the file',
			real_filename: 'new <1>.txt',
			fileupload: { name: 'new <1>.txt', text: 'hello' },
		});
		expect(fields.name).toMatch(/^o_[a-z0-9]+\.txt$/i);
		expect(fields).not.toHaveProperty('chunk');
		expect(visits).toEqual([]);
	});

	test('adds new files at the end in ascending order', async({ page }) => {
		await start(page, [uploaded(entry(13, 'new.txt'), TWO, ONE)], setting('order', 'asc'));
		await add(page, text('new.txt'));
		await expect(rows(page).last()).toHaveAttribute('data-attach-id', '13');
		await expect(rows(page).last().locator('[data-attach-comment]')).toHaveAttribute('name', 'comment_list[0]');
	});

	test('uploads several files one after the other', async({ page }) => {
		const first = later(uploaded(entry(13, 'a.txt'), TWO, ONE));
		const { requests } = await start(page, [first, uploaded(entry(14, 'b.txt'), entry(13, 'a.txt'), TWO, ONE)]);
		await add(page, text('a.txt'), text('b.txt'));

		await expect(rows(page)).toHaveCount(4);
		await expect(rowOf(page, 'b.txt').getByRole('progressbar', { name: 'b.txt' })).toHaveCount(1);
		await expect.poll(() => requests.length).toBe(1);
		await advance(page, 2000);
		expect(requests).toHaveLength(1);

		first.release();
		await expect(rowOf(page, 'b.txt')).toHaveAttribute('data-attach-id', '14');
		await expect(status(page)).toHaveText('Uploaded 2/2 files');
		// The second request continues from the first one's list
		expect((await sent(page))[1]).toMatchObject({ 'attachment_data[0][attach_id]': '13', 'attachment_data[2][attach_id]': '11' });
	});

	test('sends a large file in slices', async({ page }) => {
		const { requests } = await start(page, [json({ result: null }), json({ result: null }), uploaded(entry(13, 'big.txt'), TWO, ONE)], setting('chunk-size', 10));
		await add(page, text('big.txt', 'abcdefghijABCDEFGHIJ12345'));
		await expect(rowOf(page, 'big.txt')).toHaveAttribute('data-attach-id', '13');

		expect(requests).toHaveLength(3);
		const parts = await sent(page);
		expect(parts.map(({ chunk, chunks, fileupload }) => [chunk, chunks, fileupload.text])).toEqual([
			['0', '3', 'abcdefghij'], ['1', '3', 'ABCDEFGHIJ'], ['2', '3', '12345'],
		]);
		expect(new Set(parts.map(({ name }) => name)).size).toBe(1);
		expect(parts[1].real_filename).toBe('big.txt');
	});

	test('shows the progress over all slices, and progress keeps the request alive', async({ page }) => {
		const { requests } = await start(page, [json({ result: null }), hang()], setting('chunk-size', 10));
		const bar = page.getByRole('progressbar', { name: 'big.txt' });
		// A mocked request sends no progress events of its own in every browser
		const progress = loaded => page.evaluate((bytes) => {
			window.uploads.at(-1).dispatchEvent(new ProgressEvent('progress', { lengthComputable: true, loaded: bytes, total: 10 }));
		}, loaded);
		await add(page, text('big.txt', 'abcdefghijABCDEFGHIJ'));
		await expect.poll(() => requests.length).toBe(2);

		await progress(5);
		await expect(bar).toHaveAttribute('aria-valuenow', '75');
		expect(await bar.locator('[data-attach-progress-bar]').evaluate(element => element.style.width)).toBe('75%');
		await advance(page, 50000);
		await progress(8);
		await expect(bar).toHaveAttribute('aria-valuenow', '90');
		await advance(page, 50000);
		await expect(bar).toHaveCount(1);
		await advance(page, 11000);
		await expect(rowOf(page, 'big.txt').locator('[data-attach-error]')).toHaveText('Request timed out.');
	});

	test('shows the name as text when core sends no address for the file', async({ page }) => {
		await start(page, [json({ data: [entry(13, 'new.txt'), TWO, ONE] })]);
		await add(page, text('new.txt'));
		await expect(rows(page).first()).toHaveAttribute('data-attach-id', '13');
		await expect(rows(page).first().locator('[data-attach-name]')).toHaveText('new.txt');
		await expect(rows(page).first().locator('[data-attach-name] a')).toHaveCount(0);
	});

	test('stops after a slice that failed', async({ page }) => {
		const { requests } = await start(page, [json({ result: null }), refused('Disk full.')], setting('chunk-size', 10));
		await add(page, text('big.txt', 'abcdefghijABCDEFGHIJ12345'));
		await expect(rowOf(page, 'big.txt').locator('[data-attach-error]')).toHaveText('Disk full.');
		await advance(page, 2000);
		expect(requests).toHaveLength(2);
	});
});

test.describe('attachments, scaled images', () => {
	const RESIZE = setting('resize', 'resize: {width: 80, height: 60, quality: 85, preserve_headers: false},');
	const picture = async(page, width, height) => {
		const url = await page.evaluate(([w, h]) => {
			const canvas = Object.assign(document.createElement('canvas'), { width: w, height: h });
			canvas.getContext('2d').fillRect(0, 0, w, h);
			return canvas.toDataURL('image/png');
		}, [width, height]);
		return { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from(url.split(',')[1], 'base64') };
	};
	const sentSize = page => page.evaluate(async() => {
		const [, file] = window.sent[0].find(([key]) => key === 'fileupload');
		const { width, height } = await createImageBitmap(file);
		return [file.name, file.type, width, height];
	});

	for (const [name, from, to] of [['a large one is scaled to fit', [160, 40], [80, 20]], ['a small one goes as it is', [40, 40], [40, 40]]]) {
		test(name, async({ page }) => {
			await start(page, [uploaded(entry(13, 'photo.png'), TWO, ONE)], RESIZE);
			await add(page, await picture(page, ...from));
			await expect(rowOf(page, 'photo.png')).toHaveAttribute('data-attach-id', '13');
			expect(await sentSize(page)).toEqual(['photo.png', 'image/png', ...to]);
		});
	}

	test('a broken one is left to the server', async({ page }) => {
		await start(page, [refused('Not an image.')], RESIZE);
		await add(page, { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('nonsense') });
		await expect(rowOf(page, 'photo.png').locator('[data-attach-error]')).toHaveText('Not an image.');
		expect((await sent(page))[0].fileupload.text).toBe('nonsense');
	});
});

test.describe('attachments, limits', () => {
	test('refuses other file types and still takes the good ones', async({ page }) => {
		const { requests } = await start(page, [uploaded(entry(13, 'good.TXT'), TWO, ONE)]);
		await add(page, text('bad<b>.exe'), text('good.TXT'), text('noextension'));
		await expectAlert(page, 'Error', 'Error: Invalid file extension: bad<b>.exeError: Invalid file extension: noextension');
		await expect(rowOf(page, 'good.TXT')).toHaveAttribute('data-attach-id', '13');
		await expect(rows(page)).toHaveCount(3);
		expect(requests).toHaveLength(1);
	});

	for (const [name, file, size] of [['the board', 'photo.gif', 2001], ['its type', 'long.txt', 1001]]) {
		test(`does not send a file over the limit of ${name}`, async({ page }) => {
			const { requests } = await start(page);
			await add(page, text(file, 'x'.repeat(size)));
			await expect(rowOf(page, file).locator('[data-attach-error]')).toHaveText(`Error: File too large: ${file}`);
			await expect(rowOf(page, file).locator('[data-attach-progress]')).toHaveCount(0);
			await expect(status(page)).toHaveText(`${file}: Error: File too large: ${file}`);
			expect(requests).toEqual([]);

			await remove(rowOf(page, file)).click();
			await expect(rows(page)).toHaveCount(2);
		});
	}

	test('stops at the number of files, and says so on the button', async({ page }) => {
		const { requests } = await start(page, [uploaded(entry(13, 'a.txt'), TWO, ONE), uploaded(entry(14, 'b.txt'), entry(13, 'a.txt'), TWO, ONE)]);
		await add(page, text('a.txt'), text('b.txt'), text('c.txt'));
		await expectAlert(page, 'Error', 'No more than 4 attachments.');
		await page.keyboard.press('Escape');
		await expect(alertBox(page)).toHaveCount(0);
		await expect(rowOf(page, 'b.txt')).toHaveAttribute('data-attach-id', '14');
		await expect(rows(page)).toHaveCount(4);
		expect(requests).toHaveLength(2);

		await expect(browse(page)).toHaveAttribute('aria-disabled', 'true');
		await activate(browse(page));
		await expectAlert(page, 'Error', 'No more than 4 attachments.');
	});

	test('a waiting file is not sent once another tab has used up the number of files', async({ page }) => {
		const { requests } = await start(page, [uploaded(entry(14, 'a.txt'), entry(13, 'other.txt'), TWO, ONE)]);
		await add(page, text('a.txt'), text('b.txt'));
		await expect(rowOf(page, 'b.txt').locator('[data-attach-error]')).toHaveText('No more than 4 attachments.');
		await expect(rowOf(page, 'a.txt')).toHaveAttribute('data-attach-id', '14');
		expect(requests).toHaveLength(1);
	});

	test('the button opens the file picker', async({ page }) => {
		await start(page);
		const chooser = page.waitForEvent('filechooser');
		await browse(page).click();
		expect((await chooser).isMultiple()).toBe(true);
	});
});

test.describe('attachments, failed uploads', () => {
	for (const [name, response, error] of [
		['core refuses the file', refused('The file is <strong>empty</strong>.'), 'The file is empty.'],
		['core answers with trigger_error()', json({ title: 'Information', message: 'Not authorised.' }), 'Not authorised.'],
		['the answer has no file', json({ data: [] }), 'Generic Error.'],
		['the answer is an HTML page', html('<title>Login</title>'), 'Generic Error.'],
		['the server fails', html('Oops', 500), 'HTTP Error.'],
		['the network fails', networkError(), 'HTTP Error.'],
	]) {
		test(`shows it when ${name}, and goes on with the next file`, async({ page }) => {
			const { visits } = await start(page, [response, uploaded(entry(14, 'next.txt'), TWO, ONE)]);
			await message(page).fill('[attachment=0]two & more.txt[/attachment]');
			await add(page, text('bad.txt'), text('next.txt'));

			await expect(rowOf(page, 'bad.txt').locator('[data-attach-error]')).toHaveText(error);
			await expect(rowOf(page, 'bad.txt').locator('[data-attach-progress]')).toHaveCount(0);
			await expect(rowOf(page, 'next.txt')).toHaveAttribute('data-attach-id', '14');
			// Only the upload that worked moves the numbers
			await expect(message(page)).toHaveValue('[attachment=1]two & more.txt[/attachment]');
			expect(visits).toEqual([]);
		});
	}

	test('gives up after 60 seconds without progress', async({ page }) => {
		const { requests } = await start(page, [hang(), uploaded(entry(14, 'next.txt'), TWO, ONE)]);
		await add(page, text('stuck.txt'), text('next.txt'));
		await expect.poll(() => requests.length).toBe(1);
		await advance(page, 50000);
		await expect(rowOf(page, 'stuck.txt').locator('[data-attach-error]')).toBeHidden();
		await advance(page, 11000);
		await expect(rowOf(page, 'stuck.txt').locator('[data-attach-error]')).toHaveText('Request timed out.');
		await expect(rowOf(page, 'next.txt')).toHaveAttribute('data-attach-id', '14');
	});
});

test.describe('attachments, cancelling', () => {
	test('a file being sent is aborted and the next one goes', async({ page }) => {
		const { requests } = await start(page, [hang(), uploaded(entry(14, 'next.txt'), TWO, ONE)]);
		await add(page, text('stuck.txt'), text('next.txt'));
		await expect.poll(() => requests.length).toBe(1);
		await activate(remove(rowOf(page, 'stuck.txt')));
		await expect(rowOf(page, 'stuck.txt')).toHaveCount(0);
		await expect(rowOf(page, 'next.txt')).toHaveAttribute('data-attach-id', '14');
		await expect(status(page)).toHaveText('Uploaded 1/1 files');
		await expect(alertBox(page)).toHaveCount(0);
	});

	test('a waiting file is never sent', async({ page }) => {
		const first = later(uploaded(entry(13, 'a.txt'), TWO, ONE));
		const { requests } = await start(page, [first]);
		await add(page, text('a.txt'), text('b.txt'));
		await expect.poll(() => requests.length).toBe(1);
		await expect(browse(page)).toHaveAttribute('aria-disabled', 'true');
		await remove(rowOf(page, 'b.txt')).click();
		await expect(browse(page)).toHaveAttribute('aria-disabled', 'false');
		first.release();
		await expect(rowOf(page, 'a.txt')).toHaveAttribute('data-attach-id', '13');
		await expect(status(page)).toHaveText('Uploaded 1/1 files');
		await advance(page, 2000);
		expect(requests).toHaveLength(1);
	});
});

test.describe('attachments, deleting', () => {
	test('asks the server, then drops the row and moves the focus to the next one', async({ page }) => {
		const answer = later(json([ONE]));
		const { requests, visits } = await start(page, [answer, json([])]);
		const row = rowOf(page, 'two & more');
		await activate(remove(row));
		await expect(row).toHaveAttribute('aria-busy', 'true');
		await expect(remove(row)).toHaveAttribute('aria-disabled', 'true');
		await expect(remove(row)).toBeFocused();
		await remove(row).press('Enter');

		answer.release();
		await expect(row).toHaveCount(0);
		await expect(remove(rowOf(page, 'one.txt'))).toBeFocused();
		await expect(remove(rowOf(page, 'one.txt'))).toHaveAttribute('name', 'delete_file[0]');
		expect(requests).toHaveLength(1);
		expect((await sent(page))[0]).toMatchObject({ 'delete_file[0]': '1', 'attachment_data[1][attach_id]': '11', form_token: 'TOKEN' });

		// The last one takes the list with it
		await page.keyboard.press('Enter');
		await expect(rows(page)).toHaveCount(0);
		await expect(page.locator('[data-attach-list-container]')).toBeHidden();
		await expect(browse(page)).toBeFocused();
		expect(visits).toEqual([]);
	});

	test('keeps the row when it fails', async({ page }) => {
		await start(page, [refused('Not yours.'), json([ONE])]);
		const row = rowOf(page, 'two & more');
		await message(page).fill('[attachment=0]two & more.txt[/attachment]');
		await activate(remove(row));
		await expectAlert(page, 'Error', 'Not yours.');
		await page.keyboard.press('Escape');
		await expect(alertBox(page)).toHaveCount(0);
		await expect(remove(row)).toBeFocused();
		await expect(row).not.toHaveAttribute('aria-busy');
		await expect(message(page)).toHaveValue('[attachment=0]two & more.txt[/attachment]');

		await page.keyboard.press('Enter');
		await expect(row).toHaveCount(0);
	});

	test('does not take the focus back from somewhere else', async({ page }) => {
		const answer = later(json([ONE]));
		await start(page, [answer]);
		await activate(remove(rowOf(page, 'two & more')));
		await message(page).focus();
		answer.release();
		await expect(rows(page)).toHaveCount(1);
		await expect(message(page)).toBeFocused();
	});
});

test.describe('attachments in the message', () => {
	const MESSAGE = 'A [attachment=0]two & more.txt[/attachment] B [attachment=1]one.txt[/attachment] C [attachment=0]two & more.txt[/attachment]';

	test('an upload moves the numbers up', async({ page }) => {
		await start(page, [uploaded(entry(13, 'new.txt'), TWO, ONE)]);
		await message(page).fill(MESSAGE);
		await add(page, text('new.txt'));
		await expect(message(page)).toHaveValue('A [attachment=1]two & more.txt[/attachment] B [attachment=2]one.txt[/attachment] C [attachment=1]two & more.txt[/attachment]');
	});

	test('a delete takes its BBCode out and moves the others down', async({ page }) => {
		await start(page, [json([ONE])]);
		await message(page).fill(MESSAGE);
		await remove(rowOf(page, 'two & more')).click();
		await expect(message(page)).toHaveValue('A  B [attachment=0]one.txt[/attachment] C ');
	});

	test('"Place inline" uses the current number', async({ page }) => {
		await start(page, [uploaded(entry(13, 'new.txt'), TWO, ONE)]);
		await add(page, text('new.txt'));
		await expect(rowOf(page, 'new.txt')).toHaveAttribute('data-attach-id', '13');
		await expect(rowOf(page, 'one.txt').locator('[data-attach-inline]')).toHaveAttribute('data-attach-inline', '2');
		await expect(rowOf(page, 'one.txt').locator('[data-attach-inline]')).toHaveAttribute('data-attach-filename', 'one.txt');
	});
});

test.describe('attachments and submitting', () => {
	test('a submit waits for the upload and keeps its button', async({ page }) => {
		const answer = later(uploaded(entry(13, 'new.txt'), TWO, ONE));
		const { requests, visits, posts } = await start(page, [answer]);
		await add(page, text('new.txt'));
		await expect.poll(() => requests.length).toBe(1);
		await activate(page.locator('[name="preview"]'));
		await page.locator('[name="preview"]').press('Enter');
		await advance(page, 2000);
		expect(visits).toEqual([]);

		answer.release();
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual([URL_]);
		expect(posts[0]).toMatch(/name="preview"\r\n\r\nPreview\r\n/);
		expect(posts[0]).toMatch(/name="attachment_data\[0\]\[attach_id\]"\r\n\r\n13\r\n/);
		expect(posts[0]).not.toContain('name="post"');
	});

	test('a submit with nothing running goes at once', async({ page }) => {
		const { visits } = await start(page);
		await activate(page.locator('[name="post"]'));
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual([URL_]);
	});
});

test.describe('attachments, drag and drop', () => {
	/** Send a drag event with files (or text) and report whether the page took it */
	const drag = (page, selector, type, files) => page.locator(selector).evaluate((element, [eventType, names]) => {
		const dataTransfer = new DataTransfer();
		if (names) {
			names.forEach(name => dataTransfer.items.add(new File(['hello'], name, { type: 'text/plain' })));
		} else {
			dataTransfer.setData('text/plain', 'some text');
		}
		return !element.dispatchEvent(new DragEvent(eventType, { bubbles: true, cancelable: true, dataTransfer }));
	}, [type, files]);

	for (const [name, selector] of [['the drop zone', '[data-attach-dropzone]'], ['the message', '#message']]) {
		test(`files dropped on ${name} are uploaded`, async({ page }) => {
			await start(page, [uploaded(entry(13, 'new.txt'), TWO, ONE)]);
			const zone = page.locator(selector);
			const expectHighlight = on => expect.poll(() => zone.evaluate(element => element.matches('[data-drag-over], .ring-brand-500'))).toBe(on);

			expect(await drag(page, selector, 'dragover', ['new.txt'])).toBe(true);
			await expectHighlight(true);
			await drag(page, selector, 'dragleave', ['new.txt']);
			await expectHighlight(false);
			await drag(page, selector, 'dragenter', ['new.txt']);
			expect(await drag(page, selector, 'drop', ['new.txt'])).toBe(true);
			await expectHighlight(false);
			await expect(rowOf(page, 'new.txt')).toHaveAttribute('data-attach-id', '13');
		});
	}

	test('dragged text is left to the browser', async({ page }) => {
		const { requests } = await start(page);
		expect(await drag(page, '#message', 'dragover')).toBe(false);
		expect(await drag(page, '#message', 'drop')).toBe(false);
		expect(requests).toEqual([]);
	});

	test('a file dropped elsewhere does not make the browser open it', async({ page }) => {
		const { requests } = await start(page);
		expect(await drag(page, '#outside', 'dragover', ['new.txt'])).toBe(true);
		expect(await drag(page, '#outside', 'drop', ['new.txt'])).toBe(true);
		await expect(rows(page)).toHaveCount(2);
		expect(requests).toEqual([]);
	});

	test('a drop over the number of files says so', async({ page }) => {
		const { requests } = await start(page, [], setting('max-files', 2));
		await drag(page, '#message', 'drop', ['new.txt']);
		await expectAlert(page, 'Error', 'No more than 4 attachments.');
		expect(requests).toEqual([]);
	});

	test('from another posting tab it shows the attachments', async({ page }) => {
		await start(page, [uploaded(entry(13, 'new.txt'), TWO, ONE)], markup => markup
			.replace('<div class="flex flex-col gap-5" data-attach-panel', '<div data-tabs><div id="attach-panel" hidden><div data-attach-panel')
			.replace('data-attach-status></p>\n\t\t</div>', 'data-attach-status></p>\n\t\t</div></div></div>'));
		await page.evaluate(() => {
			document.querySelector('[data-tabs]').addEventListener('tabs:show', (event) => {
				window.shown = event.detail;
			});
		});
		await drag(page, '#message', 'drop', ['new.txt']);
		expect(await page.evaluate(() => window.shown)).toBe('attach-panel');
		await expect(rows(page).first()).toHaveAttribute('data-attach-id', '13');
	});
});
