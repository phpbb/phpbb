#!/usr/bin/env node

const path = require('path');
const { spawnSync } = require('child_process');

// postcss lives in node_modules/.bin, which is only on PATH under `npm run`; add it so `node scripts/…` works too
const binPath = path.join(__dirname, '..', 'node_modules', '.bin') + path.delimiter + process.env.PATH;

// Minify CSS: run postcss with MINIFY=1 on stylesheet.css -> stylesheet.min.css
const input = 'phpBB/styles/neptune/theme/stylesheet.css';
const output = 'phpBB/styles/neptune/theme/stylesheet.min.css';

const env = { ...process.env, PATH: binPath, MINIFY: '1' };
const res = spawnSync('postcss', [input, '-o', output, '--map'], { stdio: 'inherit', shell: true, env });
process.exit(res.status === null ? 1 : res.status);
