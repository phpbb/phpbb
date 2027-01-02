// Tailwind keeps the source whitespace of rules written inside @layer (tabs), which ends up
// mixed with its own 2-space output; indent the whole file with tabs, as phpBB does.
const spacesToTabs = (str) => str.replace(/\n((?:  )+)/g, (m, spaces) => '\n' + '\t'.repeat(spaces.length / 2));

const normalizeWhitespace = () => ({
	postcssPlugin: 'normalize-whitespace',
	OnceExit(root) {
		root.walk((node) => {
			let depth = 0;
			for (let p = node.parent; p && p.type !== 'root'; p = p.parent) {
				depth++;
			}
			const indent = '\t'.repeat(depth);

			// generated nodes carry no whitespace and would get PostCSS's default 2-space indent
			if (node.raws.before === undefined && node !== root.first) {
				node.raws.before = '\n' + indent;
			}
			if (node.nodes && node.raws.after === undefined) {
				node.raws.after = '\n' + indent;
			}

			// Tailwind's own output: 2-space runs become tabs; anything holding source tabs is rebuilt below
			for (const key of ['before', 'after', 'left', 'right']) {
				if (node.raws[key] && !node.raws[key].includes('\t')) {
					node.raws[key] = spacesToTabs(node.raws[key]);
				}
			}
			if (node.type === 'comment' && !node.text.includes('\t')) {
				node.text = spacesToTabs(node.text);
			}
			if (node.type === 'rule' && !node.selector.includes('\t')) {
				node.selector = spacesToTabs(node.selector);
				delete node.raws.selector;
			}

			if (node.type === 'comment' && node.text.includes('\t')) {
				// continuation lines of block comments carry the source indentation
				node.text = node.text.split('\n').map((line, i) => (i === 0 ? line : line.replace(/^[\t ]+/, ' '))).join('\n' + indent);
			}

			if (node.raws.before && node.raws.before.includes('\t')) {
				// keep blank lines, drop the source indentation
				node.raws.before = node === root.first ? '' : '\n'.repeat(node.raws.before.split('\n').length - 1 || 1) + indent;
			}

			if (node.type === 'rule' && node.selector.includes('\t')) {
				node.selector = node.selector.replace(/\n[\t ]*/g, '\n' + indent);
				delete node.raws.selector;
			}

			if (node.type === 'comment') {
				for (const key of ['left', 'right']) {
					if (node.raws[key] && node.raws[key].includes('\t')) {
						node.raws[key] = node.raws[key].replace(/\n[\t ]*/, '\n' + indent + ' ');
					}
				}
			}

			if (node.raws.after && node.raws.after.includes('\t')) {
				node.raws.after = '\n' + indent;
			}
		});
	},
});
normalizeWhitespace.postcss = true;

module.exports = {
	plugins: [
		require('tailwindcss'),
		require('autoprefixer'),
		normalizeWhitespace(),
		...(process.env.MINIFY === '1' ? [require('cssnano')] : []),
	],
};
