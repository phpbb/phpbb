import path from 'path';
import { defineConfig, devices } from '@playwright/test';

// Browser tests for Neptune's scripts. They need no phpBB install and no web server: helpers.js
// answers every request from fixtures/ and the style's own files.
export default defineConfig({
	testDir: __dirname,
	testMatch: '**/*.spec.js',
	// Playwright empties this folder on every run, so it must not be tests/tmp itself
	outputDir: path.join(__dirname, '..', 'tmp', 'playwright'),
	fullyParallel: true,
	forbidOnly: !!process.env.CI,
	// Once in a few thousand tests, Firefox or WebKit gets stuck closing the page of a test that is done
	// ("Tearing down "context" exceeded the test timeout"). A retry starts a new browser, and the
	// report lists the test as flaky.
	retries: 1,
	reporter: 'list',
	use: {
		contextOptions: { reducedMotion: 'reduce' },
		trace: 'retain-on-failure',
	},
	projects: [
		{ name: 'chromium', use: { ...devices['Desktop Chrome'] } },
		{ name: 'firefox', use: { ...devices['Desktop Firefox'] } },
		{ name: 'webkit', use: { ...devices['Desktop Safari'] } },
	],
});
