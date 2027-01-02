import { expect } from '@playwright/test';
import { activate, alertBox } from './helpers';

// Shared by the data-ajax specs: the links on fixtures/data-ajax.html and what they may change

export const PAGE = 'data-ajax.html';
export const CONFIRM_ACTION = '/mcp.php?t=1&quickmod=1&action=delete_topic&confirm_key=KEY';
export const DELETE_URL = '/mcp.php?t=1&quickmod=1&action=delete_topic';

/** One link per data-ajax type. menu: the button that opens its panel, which gets the focus back */
export const LINKS = [
	{ type: 'toggle_link', url: '/viewtopic.php?t=1&watch=topic&hash=aaaa' },
	{ type: 'alt_text', url: '/viewtopic.php?t=1&bookmark=1&hash=aaaa' },
	{ type: 'true', url: '/viewtopic.php?t=1&bump=topic&hash=aaaa', menu: '#topic-tools-button' },
	{ type: 'true with data-refresh', url: DELETE_URL, menu: '#quickmod-button' },
	{ type: 'zebra', url: '/ucp.php?i=zebra&add=someone' },
	{ type: 'notification.mark_all_read', url: '/ucp.php?i=ucp_notifications&mode=notification_list&mark=all&token=aaaa', menu: '#notification-button' },
];

export const run = async(page, { url, menu }) => {
	if (menu) {
		await activate(page.locator(menu));
	}
	await activate(page.locator(`a[data-ajax][href="${url}"]`));
};

/** Everything a data-ajax callback may change; a failed action must leave it as it was */
export const pageState = page => page.evaluate(() => JSON.stringify([
	document.title,
	document.querySelector('main').innerHTML.replace(/ (aria-expanded|style)="[^"]*"/g, ''),
	document.querySelector('.notification-list').innerHTML,
	document.querySelector('#notification-button').innerHTML,
]));

/** The panels open and close on the way, which is not a change made by the action */
export const closedState = async(page, menu) => {
	if (menu) {
		await expect(page.locator(menu)).toHaveAttribute('aria-expanded', 'false');
	}
	return pageState(page);
};

export const closeAlert = async(page) => {
	await page.keyboard.press('Escape');
	await expect(alertBox(page)).toHaveCount(0);
};
