import fs from 'fs';
import path from 'path';
import * as acorn from 'acorn';
// Not ./test: these need no browser
import { test, expect } from '@playwright/test';

/**
 * The other tests run on fixtures, so they would not notice a template that no longer has what a
 * script looks for. This checks that every data-* attribute and id in Neptune's scripts is still in
 * some template. It can't tell whether it is in the right one.
 */
const ROOT = path.join(__dirname, '..', '..', 'phpBB');
const NEPTUNE = path.join(ROOT, 'styles', 'neptune');
const SCRIPTS = ['theme/theme.js', 'theme/attachments.js', 'theme/mentions.js', 'theme/emoji-picker.js', 'theme/avatars.js', 'template/timezone.js'];

/** Not in a template, as the scripts add them to the page themselves */
const ADDED = {
	'theme/theme.js': [
		'data-closing', 'data-confirmed', 'data-filled', 'data-group-colour', 'data-has-checked', 'data-has-focus',
		'data-sort-current', 'data-submitter-field', 'data-value', 'data-visible', '#c-announcer', '#loading_indicator',
		// prosilver's, for markup that extensions bring along
		'#message-box', 'data-subpanel',
	],
	'theme/attachments.js': ['data-drag-over'],
	'theme/emoji-picker.js': ['data-ch'],
	'template/timezone.js': ['data-suggested-tz', 'data-suggested-tz-value'],
};

const read = (...parts) => fs.readFileSync(path.join(...parts), 'utf8');

/** The attributes (data-name) and ids (#name) a script uses, leaving out its comments */
const hooksIn = (source) => {
	const hooks = new Set();
	const tokens = [...acorn.tokenizer(source, { ecmaVersion: 'latest' })];
	tokens.forEach(({ type, value }, i) => {
		if (type === acorn.tokTypes.name && value === 'dataset' && ['.', '?.'].includes(tokens[i + 1]?.type.label) && tokens[i + 2]) {
			hooks.add('data-' + tokens[i + 2].value.replace(/[A-Z]/g, letter => '-' + letter.toLowerCase()));
		}
		if (type !== acorn.tokTypes.string && type !== acorn.tokTypes.template) {
			return;
		}
		if (tokens[i - 2]?.value === 'getElementById') {
			hooks.add('#' + value);
		}
		if (/^data-[\w-]+$/.test(value)) {
			hooks.add(value);
		}
		for (const [, name] of value.matchAll(/\[(data-[\w-]+)/g)) {
			hooks.add(name);
		}
		// Ids in selectors, but not colours
		for (const [, name] of value.matchAll(/(?:^|[\s,(>+~])#([a-z][\w-]*)/gi)) {
			if (!/^([\da-f]{3}|[\da-f]{6})$/i.test(name)) {
				hooks.add('#' + name);
			}
		}
	});
	return hooks;
};

const markup = ['neptune', 'all']
	.flatMap(style => fs.readdirSync(path.join(ROOT, 'styles', style, 'template'), { recursive: true })
		.filter(file => /\.(html|twig)$/.test(file))
		.map(file => read(ROOT, 'styles', style, 'template', file)))
	.join('\n')
	.replace(/\{#[\s\S]*?#\}|<!--[\s\S]*?-->/g, '');
/** The attributes and ids in the templates, also an id with a default: id="{{ X ?? 'name' }}" */
const available = new Set([
	...(markup.match(/\bdata-[a-z][\w-]*/g) || []),
	...[...markup.matchAll(/\bid="([^"]*)"/g)].flatMap(([, id]) => (id.match(/[a-z][\w-]*/gi) || []).map(name => '#' + name)),
	// The time zone groups: phpbb_timezone_select()
	...[...read(ROOT, 'includes', 'functions.php').matchAll(/'data'\s*=>\s*\['([\w-]+)'/g)].map(([, name]) => 'data-' + name),
]);

test.describe('the templates still have what is looked for by', () => {
	for (const script of SCRIPTS) {
		test(path.basename(script), () => {
			const hooks = hooksIn(read(NEPTUNE, script));
			expect(hooks.size).toBeGreaterThan(0);
			// Also fails for an entry in ADDED that is no longer needed
			expect([...hooks].filter(hook => !available.has(hook)).sort()).toEqual([...ADDED[script] || []].sort());
		});
	}
});
