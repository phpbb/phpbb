import { test, expect } from './test';
import { board } from './helpers';

const PAGE = 'timezone.html';
const date = page => page.locator('#tz_date');
const zone = page => page.locator('#timezone');
const suggest = page => page.locator('#tz_select_date_suggest');
const zones = page => zone(page).locator('option').evaluateAll(options => options.map(({ value }) => value));

const ALL = ['', 'America/Hermosillo', 'America/Phoenix', 'Africa/Abidjan', 'UTC', 'Africa/Nairobi', 'Asia/Qatar', 'Asia/Colombo', 'Asia/Kolkata', 'Asia/Kathmandu'];
const PRESELECT = markup => markup.replace('timezone-preselect="false"', 'timezone-preselect="true"');
const pick = (page, offset) => date(page).selectOption({ label: offset });
const KOLKATA = 'UTC+05:30 - 25 Dec 2026, 17:30';
const QATAR = 'UTC+03:00 - 25 Dec 2026, 15:00';

// Zones without summer time, or the result would depend on the date

test.describe('timezone, same as the browser\'s', () => {
	test.use({ timezoneId: 'Asia/Qatar' });

	test('shows the time select and only the zones with that time', async({ page }) => {
		await board(page, PAGE);
		await expect(date(page)).toBeVisible();
		await expect(zone(page)).toHaveValue('Asia/Qatar');
		expect(await zones(page)).toEqual(['', 'Africa/Nairobi', 'Asia/Qatar']);
		await expect(suggest(page)).toBeHidden();
	});

	test('another time brings its zones, and offers the browser\'s time again', async({ page }) => {
		await board(page, PAGE);
		await pick(page, KOLKATA);
		expect(await zones(page)).toEqual(['', 'Asia/Colombo', 'Asia/Kolkata']);
		await expect(suggest(page)).toBeVisible();

		await pick(page, QATAR);
		expect(await zones(page)).toEqual(['', 'Africa/Nairobi', 'Asia/Qatar']);
		await expect(zone(page)).toHaveValue('Asia/Qatar');
		await expect(suggest(page)).toBeHidden();
	});

	test('picks the only zone of a time', async({ page }) => {
		await board(page, PAGE);
		await pick(page, 'UTC+05:45 - 25 Dec 2026, 17:45');
		await expect(zone(page)).toHaveValue('Asia/Kathmandu');
	});

	test('no time brings every zone back', async({ page }) => {
		await board(page, PAGE);
		await pick(page, 'Select current time');
		expect(await zones(page)).toEqual(ALL);
	});

	test('the hidden copy of the list is out of the way', async({ page }) => {
		const { posts } = await board(page, PAGE);
		await pick(page, KOLKATA);
		await zone(page).selectOption('Asia/Kolkata');
		await expect(page.locator('#timezone_copy')).toHaveCount(1);
		await expect(page.locator('#timezone_copy')).toBeHidden();
		await page.locator('[name="submit"]').click();
		await expect(page).toHaveTitle('Plain page');
		expect(new URLSearchParams(posts[0]).getAll('tz')).toEqual(['Asia/Kolkata']);
	});
});

test.describe('timezone, another than the browser\'s', () => {
	test.use({ timezoneId: 'Asia/Kolkata' });

	test('keeps the setting and offers the browser\'s', async({ page }) => {
		await board(page, PAGE);
		await expect(zone(page)).toHaveValue('Asia/Qatar');
		await expect(date(page).locator('option:checked')).toHaveText(QATAR);
		await expect(suggest(page)).toBeVisible();
		await expect(suggest(page)).toHaveValue('Suggestion: UTC+05:30');
		await expect(suggest(page)).toHaveAttribute('title', `Suggestion: ${KOLKATA}`);
	});

	test('taking the offer narrows the zones, moves the focus there and says the time', async({ page }) => {
		await board(page, PAGE);
		await suggest(page).focus();
		await page.keyboard.press('Enter');
		await expect(date(page).locator('option:checked')).toHaveText(KOLKATA);
		expect(await zones(page)).toEqual(['', 'Asia/Colombo', 'Asia/Kolkata']);
		await expect(zone(page)).toHaveValue('Asia/Colombo');
		await expect(zone(page)).toBeFocused();
		await expect(suggest(page)).toBeHidden();
		await expect(page.locator('#c-announcer')).toHaveText(KOLKATA);
	});

	test('someone without a setting starts with the browser\'s', async({ page }) => {
		await board(page, PAGE, PRESELECT);
		await expect(date(page).locator('option:checked')).toHaveText(KOLKATA);
		expect(await zones(page)).toEqual(['', 'Asia/Colombo', 'Asia/Kolkata']);
		await expect(suggest(page)).toBeHidden();
	});
});

for (const [timezoneId, offset] of [['America/Phoenix', 'UTC-07:00'], ['UTC', 'UTC+00:00'], ['Asia/Kathmandu', 'UTC+05:45']]) {
	test.describe(`timezone, browser in ${timezoneId}`, () => {
		test.use({ timezoneId });

		test(`offers ${offset}`, async({ page }) => {
			await board(page, PAGE);
			await expect(suggest(page)).toHaveValue(`Suggestion: ${offset}`);
		});
	});
}

test.describe('timezone, unknown to the board', () => {
	test.use({ timezoneId: 'Pacific/Marquesas' });

	test('offers nothing and lists every zone', async({ page }) => {
		await board(page, PAGE);
		await expect(date(page)).toBeVisible();
		await expect(suggest(page)).toBeHidden();
		expect(await zones(page)).toEqual(ALL);
	});
});
