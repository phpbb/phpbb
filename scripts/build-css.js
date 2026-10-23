#!/usr/bin/env node

const path = require('path');
const { spawnSync } = require('child_process');

// postcss lives in node_modules/.bin, which is only on PATH under `npm run`; add it so `node scripts/…` works too
const binPath = path.join(__dirname, '..', 'node_modules', '.bin') + path.delimiter + process.env.PATH;

// Build CSS: phpBB/styles/neptune/theme/main.css -> stylesheet.css
const input = 'phpBB/styles/neptune/theme/main.css';
const output = 'phpBB/styles/neptune/theme/stylesheet.css';

const res = spawnSync('postcss', [input, '-o', output, '--map'], { stdio: 'inherit', shell: true, env: { ...process.env, PATH: binPath } });
process.exit(res.status === null ? 1 : res.status);

