// Postbuild script: copy dist/assets/* -> ./assets/ and dist/index.html -> root index.html backup.
// This guarantees built assets are reachable at /assets/* without any .htaccess rewrites,
// which is the simplest and most reliable layout for shared hosting.

import { existsSync, mkdirSync, readdirSync, copyFileSync, statSync, rmSync } from 'node:fs';
import { join, resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const projectRoot = resolve(__dirname, '..');
const distDir = join(projectRoot, 'dist');
const distAssets = join(distDir, 'assets');
const rootAssets = join(projectRoot, 'assets');

function copyDirRecursive(src, dest) {
  if (!existsSync(src)) return;
  if (!existsSync(dest)) mkdirSync(dest, { recursive: true });
  for (const entry of readdirSync(src)) {
    const s = join(src, entry);
    const d = join(dest, entry);
    if (statSync(s).isDirectory()) copyDirRecursive(s, d);
    else copyFileSync(s, d);
  }
}

function cleanDir(dir, keep = []) {
  if (!existsSync(dir)) return;
  for (const entry of readdirSync(dir)) {
    if (keep.includes(entry)) continue;
    rmSync(join(dir, entry), { recursive: true, force: true });
  }
}

if (!existsSync(distAssets)) {
  console.warn('[postbuild] No dist/assets/ found — did vite build run?');
  process.exit(0);
}

// Wipe stale hashed files in /assets but preserve curated subdirectories
cleanDir(rootAssets, ['Payment-icon', 'branding', 'img']);
copyDirRecursive(distAssets, rootAssets);

// We DO NOT copy dist/index.html to ./index.html anymore.
// index.php already handles serving dist/index.html in production.
// Overwriting the root index.html breaks the Vite dev server!

console.log('[postbuild] Copied dist/assets/* → /assets/');
