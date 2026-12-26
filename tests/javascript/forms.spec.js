import { test, expect } from './test';
import { activate, board, confirmBox } from './helpers';

const PAGE = 'forms.html';

test.describe('data-confirm', () => {
	const ask = async(page, id = '#del-all') => {
		const mock = await board(page, PAGE);
		await page.locator('#usernote').fill('kept');
		await activate(page.locator(id));
		await expect(confirmBox(page)).toBeVisible();
		await expect(confirmBox(page).getByRole('button', { name: 'Cancel' })).toBeFocused();
		return mock;
	};
	const accept = page => confirmBox(page).locator('[data-confirm-accept]');

	test('asks first, then submits with the pressed button', async({ page }) => {
		const { visits, posts } = await ask(page);

		const dialog = page.getByRole('alertdialog', { name: 'Delete all' });
		await expect(dialog).toHaveAccessibleDescription('Are you sure you wish to carry out this operation?');
		await expect(accept(page)).toHaveText('Delete all');
		expect(visits).toEqual([]);

		await activate(accept(page));
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/mcp.php?i=notes']);
		expect([...new URLSearchParams(posts[0])]).toEqual([['usernote', 'kept'], ['action[del_all]', 'Delete all']]);
	});

	test('data-confirm-title gives the question a heading of its own', async({ page }) => {
		await ask(page, '#titled');
		await expect(page.getByRole('alertdialog', { name: 'Remove notes' })).toBeVisible();
		await expect(accept(page)).toHaveText('Remove');
	});

	for (const [name, dismiss] of [
		['Cancel', page => page.keyboard.press('Enter')],
		['Escape', page => page.keyboard.press('Escape')],
		['a click on the backdrop', page => page.mouse.click(5, 5)],
	]) {
		test(`${name} sends nothing, and the next press asks again`, async({ page }) => {
			const { visits } = await ask(page);

			await dismiss(page);
			await expect(confirmBox(page)).toBeHidden();
			await expect(page.locator('#del-all')).toBeFocused();
			await page.locator('#del-all').press('Enter');
			await expect(confirmBox(page)).toBeVisible();
			expect(visits).toEqual([]);
		});
	}

	test('a button without it submits at once', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await activate(page.locator('#del-marked'));
		await expect(page).toHaveTitle('Plain page');
		expect([...new URLSearchParams(posts[0])]).toEqual([['usernote', ''], ['action[del_marked]', 'Delete marked']]);
	});

	test('does not ask about a submit that something else cancelled', async({ page }) => {
		const { visits } = await board(page, PAGE);
		await page.locator('#notes').evaluate(form => form.addEventListener('submit', event => event.preventDefault()));
		await activate(page.locator('#del-all'));
		await expect(confirmBox(page)).toHaveCount(0);
		expect(visits).toEqual([]);
	});

	test('a submit cancelled after the question does not skip the next one', async({ page }) => {
		const { visits } = await ask(page);
		await page.locator('#notes').evaluate(form => form.addEventListener('submit', (event) => {
			event.preventDefault();
			window.cancelled = true;
		}, { once: true }));
		await activate(accept(page));
		// The dialog is hidden a moment before its close event submits the form
		await page.waitForFunction(() => window.cancelled);
		await page.locator('#del-all').press('Enter');
		await expect(confirmBox(page)).toBeVisible();
		expect(visits).toEqual([]);
	});

	// Safari before 16
	test('submits with the pressed button without requestSubmit()', async({ page }) => {
		await page.addInitScript(() => {
			delete HTMLFormElement.prototype.requestSubmit;
		});
		const { posts } = await ask(page);
		await activate(accept(page));
		await expect(page).toHaveTitle('Plain page');
		expect([...new URLSearchParams(posts[0])]).toEqual([['usernote', 'kept'], ['action[del_all]', 'Delete all']]);
	});

	test('uses the browser\'s confirm without its template', async({ page }) => {
		const { visits } = await board(page, PAGE);
		// Not a real dialog: WebKit can hang when its page closes after one
		const answer = accept => page.evaluate((value) => {
			document.getElementById('phpbb_confirm')?.remove();
			window.questions = [];
			window.confirm = (text) => {
				window.questions.push(text);
				return value;
			};
		}, accept);

		await answer(false);
		await activate(page.locator('#del-all'));
		expect(await page.evaluate(() => window.questions)).toEqual(['Are you sure you wish to carry out this operation?']);
		expect(visits).toEqual([]);
		await answer(true);
		await page.locator('#del-all').press('Enter');
		await expect(page).toHaveTitle('Plain page');
		expect(visits).toEqual(['/mcp.php?i=notes']);
	});
});

test.describe('data-mark-count', () => {
	test('counts the ticked boxes and is disabled without any', async({ page }) => {
		await board(page, PAGE);
		const button = page.locator('#mark-read');
		await expect(button).toBeDisabled();
		await expect(button).toHaveText('Mark read');

		await page.locator('#other').check();
		await expect(button).toBeDisabled();
		await page.locator('#mark-1').check();
		await expect(button).toBeEnabled();
		await expect(button).toHaveText('Mark read (1)');
		await page.locator('#mark-2').check();
		await expect(button).toHaveText('Mark read (2)');

		await page.locator('#reset').click();
		await expect(button).toBeDisabled();
		await expect(button).toHaveText('Mark read');
	});
});
