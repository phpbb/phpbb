#!/usr/bin/env node

/**
 * Run the browser tests in tests/javascript and report which code of Neptune's scripts they ran:
 * a table on the console and build/coverage/js/lcov.info. Arguments go to Playwright, for example
 * `npm run test:js:coverage -- --project=chromium`. Coverage comes from Chromium alone.
 */
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');
// Installed with ESLint
const acorn = require('acorn');

const root = path.join(__dirname, '..');
const folders = ['phpBB/styles/neptune/theme', 'phpBB/styles/neptune/template'];
const rawDir = path.join(root, 'tests', 'tmp', 'js-coverage');
const output = path.join(root, 'build', 'coverage', 'js', 'lcov.info');

/** One flag per character of a script: did it run in this test? */
const ranIn = (functions, length) => {
	const ran = new Uint8Array(length);
	// Inner ranges are more precise, so they go on top of the outer ones
	functions.flatMap(({ ranges }) => ranges)
		.sort((a, b) => a.startOffset - b.startOffset || b.endOffset - a.endOffset)
		.forEach(({ count, startOffset, endOffset }) => ran.fill(count ? 1 : 0, startOffset, endOffset));
	return ran;
};

/** Every statement and function body in a script */
const parse = (source) => {
	const statements = [];
	const functions = [];
	const visit = (node) => {
		if (!node || typeof node !== 'object') {
			return;
		}
		if (/(Statement|^VariableDeclaration)$/.test(node.type) && node.type !== 'BlockStatement') {
			statements.push(node);
		} else if (/Function/.test(node.type)) {
			functions.push(node.body);
		}
		Object.values(node).forEach(visit);
	};
	visit(acorn.parse(source, { ecmaVersion: 'latest', locations: true }));
	return { statements, functions };
};

const ratio = (part, all) => `${part}/${all} (${(all ? part / all * 100 : 100).toFixed(1)}%)`;

fs.rmSync(rawDir, { recursive: true, force: true });
fs.rmSync(output, { force: true });
fs.mkdirSync(rawDir, { recursive: true });

const tests = spawnSync(process.execPath, [
	require.resolve('@playwright/test/cli'), 'test', '--config=tests/javascript/playwright.config.js', ...process.argv.slice(2),
], { cwd: root, stdio: 'inherit', env: { ...process.env, JS_COVERAGE_DIR: rawDir } });

const scripts = new Map();
fs.readdirSync(rawDir).forEach((file) => {
	JSON.parse(fs.readFileSync(path.join(rawDir, file), 'utf8')).forEach(({ url, functions }) => {
		const name = folders.map(folder => `${folder}/${path.posix.basename(new URL(url).pathname)}`)
			.find(file => fs.existsSync(path.join(root, file)));
		// Core's libraries on the test pages aren't Neptune's
		if (!name) {
			return;
		}
		if (!scripts.has(name)) {
			const source = fs.readFileSync(path.join(root, name), 'utf8');
			scripts.set(name, { source, ran: new Uint8Array(source.length) });
		}
		const { ran } = scripts.get(name);
		ranIn(functions, ran.length).forEach((flag, index) => {
			ran[index] |= flag;
		});
	});
});

if (!scripts.size) {
	console.error('No coverage recorded: no test ran in Chromium.');
	process.exit(tests.status || 1);
}

const table = {};
const records = [...scripts].sort(([a], [b]) => a.localeCompare(b)).map(([name, { source, ran }]) => {
	const { statements, functions } = parse(source);

	// A line counts as covered when every statement that starts on it ran
	const lines = new Map();
	statements.forEach(({ start, loc }) => {
		lines.set(loc.start.line, (lines.get(loc.start.line) ?? true) && !!ran[start]);
	});
	const covered = [...lines.values()].filter(Boolean).length;

	table[path.posix.basename(name)] = {
		Statements: ratio(statements.filter(({ start }) => ran[start]).length, statements.length),
		Functions: ratio(functions.filter(({ start }) => ran[start]).length, functions.length),
		Lines: ratio(covered, lines.size),
	};

	return [
		'TN:',
		`SF:${name}`,
		...[...lines].sort(([a], [b]) => a - b).map(([line, hit]) => `DA:${line},${hit ? 1 : 0}`),
		`LF:${lines.size}`,
		`LH:${covered}`,
		'end_of_record',
		'',
	].join('\n');
});

fs.mkdirSync(path.dirname(output), { recursive: true });
fs.writeFileSync(output, records.join(''));
console.table(table);
console.log(`LCOV report: ${path.relative(root, output)}`);

process.exit(tests.status === null ? 1 : tests.status);
