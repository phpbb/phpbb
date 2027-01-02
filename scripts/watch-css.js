#!/usr/bin/env node

const path = require('path');
const { spawn } = require('child_process');

// postcss lives in node_modules/.bin, which is only on PATH under `npm run`; add it so `node scripts/…` works too
const binPath = path.join(__dirname, '..', 'node_modules', '.bin') + path.delimiter + process.env.PATH;

// Watch CSS: watch source main.css and output stylesheet.css
const input = 'phpBB/styles/neptune/theme/main.css';
const output = 'phpBB/styles/neptune/theme/stylesheet.css';

const ps = spawn('postcss', [input, '-o', output, '--watch', '--map', '--verbose'], { stdio: 'inherit', shell: true, env: { ...process.env, PATH: binPath } });

ps.on('close', (code) => process.exit(code));
ps.on('error', (err) => {
	console.error(err);
	process.exit(1);
});

