#!/usr/bin/env node
import { createHash } from 'node:crypto';
import { readdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const frontendDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const development = process.argv.includes('--development');
const configuredApiBase = process.env.SWK_API_BASE_URL?.trim() || '';
let apiOrigin = '';
if (configuredApiBase) {
  try {
    const parsed = new URL(configuredApiBase);
    if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error();
    if (!development && ['localhost', '127.0.0.1', '::1', '[::1]'].includes(parsed.hostname)) throw new Error();
    apiOrigin = parsed.origin;
  }
  catch { throw new Error('SWK_API_BASE_URL must be an absolute URL, such as https://api.example.com/api'); }
}

const htmlFiles = [];
async function collectHtml(directory) {
  for (const entry of await readdir(directory, { withFileTypes: true })) {
    const fullPath = path.join(directory, entry.name);
    if (entry.isDirectory()) await collectHtml(fullPath);
    else if (entry.isFile() && entry.name.endsWith('.html')) htmlFiles.push(fullPath);
  }
}

function hashSource(source) {
  return `'sha256-${createHash('sha256').update(source, 'utf8').digest('base64')}'`;
}

function decodeEntities(value) {
  return value
    .replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(Number(n)))
    .replace(/&#x([\da-f]+);/gi, (_, n) => String.fromCodePoint(parseInt(n, 16)))
    .replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#39;|&apos;/g, "'")
    .replace(/&lt;/g, '<').replace(/&gt;/g, '>');
}

function policyFor(html) {
  const scriptHashes = new Set();
  const handlerHashes = new Set();
  for (const match of html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script\s*>/gi)) {
    if (!/\bsrc\s*=/i.test(match[1]) && match[2].trim()) scriptHashes.add(hashSource(match[2]));
  }
  for (const match of html.matchAll(/\bon[a-z]+\s*=\s*(["'])([\s\S]*?)\1/gi)) {
    handlerHashes.add(hashSource(decodeEntities(match[2])));
  }

  const localDevOrigins = development ? ' http://localhost:8000 http://127.0.0.1:8000' : '';
  const apiSource = apiOrigin ? ` ${apiOrigin}` : '';
  const scriptSources = development
    ? "'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com"
    : `'self' ${[...scriptHashes, ...(handlerHashes.size ? ["'unsafe-hashes'", ...handlerHashes] : [])].join(' ')} https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com`;

  return [
    "default-src 'self'",
    "base-uri 'self'",
    "form-action 'self'",
    `script-src ${scriptSources}`,
    "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com https://fonts.googleapis.com",
    "font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com",
    `img-src 'self' data: blob: https://*.tile.openstreetmap.org${apiSource}${localDevOrigins} https://unpkg.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net`,
    `connect-src 'self'${apiSource}${localDevOrigins}`,
    "object-src 'none'",
    "frame-ancestors 'none'",
  ].join('; ');
}

await collectHtml(frontendDir);
for (const file of htmlFiles) {
  let html = await readFile(file, 'utf8');
  const apiMeta = configuredApiBase
    ? `<meta name="api-base" content="${configuredApiBase.replace(/&/g, '&amp;').replace(/"/g, '&quot;')}" />\n  `
    : '';
  if (/<meta\s+name=["']api-base["'][^>]*>/i.test(html)) {
    html = html.replace(/<meta\s+name=["']api-base["'][^>]*>/i, apiMeta.trim());
  } else if (apiMeta) {
    html = html.replace(/(<meta\s+http-equiv=["']Content-Security-Policy["'][^>]*>)/i, `$1\n  ${apiMeta.trim()}`);
  }
  const policy = policyFor(html).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
  html = html.replace(/(<meta\s+http-equiv=["']Content-Security-Policy["']\s+content=)["'][\s\S]*?["'](\s*\/?\s*>)/i, `$1"${policy}"$2`);
  await writeFile(file, html, 'utf8');
}

console.log(`Configured CSP for ${htmlFiles.length} HTML pages (${development ? 'development' : 'production'} mode).`);
