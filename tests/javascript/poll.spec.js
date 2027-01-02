import { test, expect } from './test';
import { activate, advance, board, coreMessage, expectAlert, hang, html, json, networkError, scrim } from './helpers';

const PAGE = 'poll.html';
const ACTION = '/viewtopic.php?t=1';

/** viewtopic.php's answer to a vote */
const voted = extra => json({
	success: true, total_votes: 4, vote_counts: { 1: 1, 2: 3, 3: 0 }, user_votes: { 2: 1 }, can_vote: false, NO_VOTES: 'No votes', ...extra,
});
const option = (page, id) => page.locator(`[data-poll-option-id="${id}"]`);
const vote = async(page) => {
	await page.locator('#vote_2').check();
	await activate(page.locator('.poll_vote'));
};
const fill = (page, id) => option(page, id).locator('.poll-fill').evaluate(element => element.style.width);

test.describe('poll', () => {
	test('a vote shows the results in place', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		answer(voted());

		await vote(page);
		await expect(page.locator('form')).toHaveAttribute('data-results', 'true');
		await expect(scrim(page)).toHaveCount(0);
		await expect(page.locator('.poll_option_percent')).toHaveText(['25%', '75%', 'No votes']);
		await expect(page.locator('.poll_option_result')).toHaveText(['1', '3', '0']);
		expect([await fill(page, 1), await fill(page, 2), await fill(page, 3)]).toEqual(['25%', '75%', '0%']);
		await expect(page.locator('.poll_total_vote_cnt')).toHaveText('4');

		await expect(page.locator('[data-voted="true"]')).toHaveAttribute('data-poll-option-id', '2');
		await expect(page.locator('[data-most="true"]')).toHaveAttribute('data-poll-option-id', '2');
		await expect(option(page, 2)).toHaveAttribute('title', 'You voted for this option');
		await expect(page.locator('.poll-voted-icon:not(.hidden)')).toHaveCount(1);
		await expect(option(page, 2).locator('.poll-voted-icon')).not.toHaveClass(/hidden/);

		// The vote is final: the controls go, and the focus with the button moves to the question
		await expect(page.locator('.poll_option_select, .poll_vote, .poll_max_votes, .poll_view_results')).toHaveCount(0);
		await expect(page.locator('h2')).toBeFocused();

		await expect(page.getByRole('status').filter({ hasText: 'Your vote has been cast.' })).toHaveCount(1);
		await advance(page, 6000);
		await expect(page.locator('.vote-submitted')).toHaveText('');

		expect(requests).toHaveLength(1);
		expect(requests[0]).toMatchObject({ method: 'POST', url: ACTION });
		for (const [name, value] of [['vote_id[]', '2'], ['update', 'Submit vote'], ['form_token', 'TOKEN']]) {
			expect(requests[0].body).toContain(`name="${name}"\r\n\r\n${value}\r\n`);
		}
		expect(visits).toEqual([]);
	});

	test('a vote that can be changed keeps the controls', async({ page }) => {
		const { answer } = await board(page, PAGE);
		answer(voted({ can_vote: true }), voted({ can_vote: true, user_votes: { 1: 1 }, vote_counts: { 1: 2, 2: 2, 3: 0 } }));

		await vote(page);
		await expect(option(page, 2)).toHaveAttribute('data-voted', 'true');
		await expect(page.locator('.poll_option_select')).toHaveCount(3);
		await expect(page.locator('.poll_vote')).toBeFocused();
		await expect(page.locator('.poll_view_results')).toHaveCount(0);
		await expect(page.locator('.poll-voted-icon:not(.hidden)')).toHaveCount(0);
		await expect(scrim(page)).toHaveCount(0);

		await page.locator('#vote_1').check();
		await activate(page.locator('.poll_vote'));
		await expect(option(page, 1)).toHaveAttribute('data-voted', 'true');
		await expect(option(page, 2)).toHaveAttribute('data-voted', 'false');
		await expect(option(page, 2)).toHaveAttribute('title', '');
		await expect(page.locator('[data-most="true"]')).toHaveCount(2);
	});

	test('without any votes left nothing leads', async({ page }) => {
		const { answer } = await board(page, PAGE);
		answer(voted({ can_vote: true, total_votes: 0, vote_counts: {}, user_votes: [] }));

		await vote(page);
		await expect(page.locator('form')).toHaveAttribute('data-results', 'true');
		await expect(page.locator('.poll_option_percent')).toHaveText(['No votes', 'No votes', 'No votes']);
		await expect(page.locator('[data-most="true"], [data-voted="true"]')).toHaveCount(0);
	});

	test('a message from core leaves the poll as it was', async({ page }) => {
		const { answer, visits } = await board(page, PAGE);
		answer(coreMessage('You must specify an option when voting.'));

		await activate(page.locator('.poll_vote'));
		await expectAlert(page, 'Information', 'You must specify an option when voting.');
		await expect(page.locator('form')).toHaveAttribute('data-results', 'false');
		await expect(page.locator('.poll_option_select')).toHaveCount(3);
		expect(visits).toEqual([]);
	});

	for (const [name, response] of [
		['an HTML page', html('<title>Login</title>')],
		['JSON without a result', json({})],
		['a network failure', networkError()],
	]) {
		test(`submits the form normally after ${name}`, async({ page }) => {
			const { answer, visits, posts } = await board(page, PAGE);
			answer(response);

			await vote(page);
			await expect(page).toHaveTitle('Plain page');
			expect(visits).toEqual([ACTION]);
			// The button too: core only counts a vote that has it
			expect([...new URLSearchParams(posts[0])]).toEqual([['vote_id[]', '2'], ['form_token', 'TOKEN'], ['update', 'Submit vote']]);
		});
	}

	test('times out with a message and is sent once', async({ page }) => {
		const { answer, requests, visits } = await board(page, PAGE);
		answer(hang());

		await vote(page);
		await expect(scrim(page)).toHaveCount(1);
		await page.locator('.poll_vote').press('Enter');
		await advance(page, 60000);
		await expectAlert(page, 'Error', 'Request timed out.');
		await expect(page.locator('form')).toHaveAttribute('data-results', 'false');
		expect(requests).toHaveLength(1);
		expect(visits).toEqual([]);
	});

	test.describe('with motion', () => {
		test.use({ contextOptions: { reducedMotion: 'no-preference' } });

		test('ends on the same results', async({ page }) => {
			const { answer } = await board(page, PAGE);
			answer(voted());

			await vote(page);
			await expect(page.locator('.poll_option_percent')).toHaveText(['25%', '75%', 'No votes']);
			expect([await fill(page, 1), await fill(page, 2), await fill(page, 3)]).toEqual(['25%', '75%', '0%']);
		});
	});
});
