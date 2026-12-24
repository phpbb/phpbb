import fs from 'fs';
import path from 'path';
import { test as base } from '@playwright/test';

export { expect } from '@playwright/test';

/** Set by scripts/js-coverage.js: the folder for the raw coverage, one file per test */
const COVERAGE_DIR = process.env.JS_COVERAGE_DIR;

/** Playwright's test(), which also records coverage when asked to. Only Chromium can. */
export const test = base.extend({
	coverage: [async({ page, browserName }, use, testInfo) => {
		const record = COVERAGE_DIR && browserName === 'chromium';
		if (record) {
			// Several tests end on another page, so keep what ran before it
			await page.coverage.startJSCoverage({ resetOnNavigation: false });
		}
		await use();
		if (record) {
			const scripts = (await page.coverage.stopJSCoverage()).map(({ url, functions }) => ({ url, functions }));
			const file = `${testInfo.testId}-${testInfo.repeatEachIndex}-${testInfo.retry}.json`;
			fs.writeFileSync(path.join(COVERAGE_DIR, file), JSON.stringify(scripts));
		}
	}, { auto: true }],
});
