// Builds the static documentation site from docs/*.md, CHANGELOG.md, releases.json and the git history.
//
//   cd tools/docs-site && npm install && node build.mjs
//
// Writes dist/docs-site/. Upload what is inside it to the web folder of the docs site, which needs PHP: like the
// Fossasoft starter kit, every address goes to index.php, which serves the page for a clean address such as
// /languages or /releases/v1.8.0 from pages/, and sends old .html addresses there.

import { execFileSync } from 'node:child_process';
import { copyFileSync, cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Marked } from 'marked';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../..');
const out = join(root, 'dist/docs-site');
const repo = 'https://github.com/fossasoft/f-commerce';
const site = 'https://docs.f-commerce.io';
const demo = 'https://demo.f-commerce.io';
const emptyTree = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';

const releases = JSON.parse(readFileSync(join(here, 'releases.json'), 'utf8'));
const latest = releases[0];

const git = (...args) => execFileSync('git', ['-C', root, ...args], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const slug = (s) => s.toLowerCase().replace(/<[^>]+>/g, '').replace(/&[a-z]+;/g, '').replace(/[^\p{L}\p{N}\s_-]/gu, '').trim().replace(/\s/g, '-');
const num = (n) => Number(n).toLocaleString('en-GB');
// The clean address of a page: index.html is /, languages.html is /languages, releases/v1.8.0.html is /releases/v1.8.0
const clean = (path) => (path === 'index.html' ? '/' : '/' + path.replace(/\.html$/, ''));
const date = (iso) => new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'UTC' }) + ' UTC';

// Markdown: GitHub-style heading ids, .md links become pages (write() makes them clean addresses), outside links open as normal links.
function markdown(src, toc) {
	const md = new Marked({ gfm: true });
	const used = new Map();
	md.use({
		renderer: {
			heading({ tokens, depth }) {
				const text = this.parser.parseInline(tokens);
				let id = slug(text);
				const n = used.get(id) || 0;
				used.set(id, n + 1);
				if (n) id += '-' + n;
				if (toc && (depth === 2 || depth === 3)) toc.push({ depth, id, text: text.replace(/<[^>]+>/g, '') });
				return `<h${depth} id="${id}"><a class="anchor" href="#${id}" aria-hidden="true">#</a>${text}</h${depth}>\n`;
			},
			link({ href, title, tokens }) {
				const text = this.parser.parseInline(tokens);
				let h = href;
				if (/^docs\/[\w-]+\.md(#.*)?$/.test(h)) h = h.slice(5); // links in CHANGELOG.md
				if (/^README\.md(#.*)?$/.test(h)) h = h.replace('README.md', 'docs.html');
				else if (/^[\w-]+\.md(#.*)?$/.test(h)) h = h.replace(/\.md/, '.html');
				const ext = /^https?:/.test(h) && !h.startsWith(site);
				return `<a href="${esc(h)}"${title ? ` title="${esc(title)}"` : ''}${ext ? ' rel="noopener"' : ''}>${text}</a>`;
			},
		},
	});
	// Wrap tables so they scroll on small screens.
	md.use({ hooks: { postprocess: (html) => html.replace(/<table>/g, '<div class="table-wrap"><table>').replace(/<\/table>/g, '</table></div>') } });
	return md.parse(src);
}

const nav = [
	['Start', [
		['index.html', 'Home'],
		['docs.html', 'Overview'],
		['install.html', 'Install'],
		['demo.html', 'Live demo'],
	]],
	['Shop owners', [
		['admin.html', 'The admin'],
		['languages.html', 'Languages and flags'],
		['themes.html', 'Themes'],
		['theme-builder.html', 'Theme builder'],
		['storefront.html', 'Storefront'],
		['invoices.html', 'Invoices'],
		['shop-tools.html', 'Shop tools'],
		['seo.html', 'SEO'],
		['extensions.html', 'Extensions'],
		['updates.html', 'Updates'],
		['security.html', 'Security'],
	]],
	['Developers', [
		['themes.html#make-a-theme', 'Make a theme'],
		['rest-api.html', 'REST API'],
		['development.html', 'Development'],
	]],
	['Releases', [
		['changelog.html', 'Changelog'],
		...releases.map((r) => [`releases/v${r.version}.html`, `${r.version} release log`]),
		['github.html', 'GitHub references'],
	]],
];

function page({ path, title, description, body, toc = [], source }) {
	const depth = path.split('/').length - 1;
	const up = '../'.repeat(depth);
	const side = nav.map(([group, items]) => `<div class="nav-group"><div class="nav-title">${group}</div>${items.map(([href, label]) =>
		`<a href="${up}${href}"${href === path ? ' aria-current="page"' : ''}>${esc(label)}</a>`).join('')}</div>`).join('');
	const onThis = toc.length ? `<aside class="toc"><div class="nav-title">On this page</div>${toc.map((t) =>
		`<a class="d${t.depth}" href="#${t.id}">${esc(t.text)}</a>`).join('')}${source ? `<div class="toc-links"><a href="${repo}/blob/main/${source}" rel="noopener">View source on GitHub</a><a href="${repo}/edit/main/${source}" rel="noopener">Suggest a change</a></div>` : ''}</aside>` : '';
	const canonical = site + clean(path);
	return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(title)}${path === 'index.html' ? '' : ' · f-commerce docs'}</title>
<meta name="description" content="${esc(description)}">
<link rel="canonical" href="${canonical}">
<meta property="og:title" content="${esc(title)}">
<meta property="og:description" content="${esc(description)}">
<meta property="og:image" content="${site}/assets/img/shop.png">
<link rel="icon" href="${up}assets/mark.svg" type="image/svg+xml">
<link rel="stylesheet" href="${up}assets/site.css">
<script>try{var t=localStorage.getItem('fc-theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');document.documentElement.dataset.bsTheme=t}catch(e){}</script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <button class="icon-btn menu" type="button" aria-label="Menu" aria-expanded="false" data-menu><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
  <a class="brand" href="${up}index.html"><img src="${up}assets/mark.svg" alt="" width="28" height="28"><span>f-commerce</span><span class="badge">docs</span></a>
  <nav class="top-links">
    <a href="${up}docs.html">Docs</a>
    <a href="${up}changelog.html">Changelog</a>
    <a href="${demo}" rel="noopener">Demo</a>
    <a href="${repo}" rel="noopener">GitHub</a>
  </nav>
  <a class="btn btn-sm" href="${repo}/releases/latest" rel="noopener">Download ${latest.version}</a>
  <button class="icon-btn" type="button" aria-label="Light or dark" data-theme><svg viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg></button>
</header>
<div class="layout">
  <nav class="side" aria-label="Documentation">${side}</nav>
  <main id="main" class="content">${body}
    <footer class="foot">
      <p>f-commerce is free, open source software under the <a href="${repo}/blob/main/LICENSE.md" rel="noopener">GNU GPL version 3</a>. Made by <a href="https://fossasoft.com" rel="noopener">Fossasoft</a>.</p>
      <p><a href="${repo}" rel="noopener">GitHub</a> · <a href="${repo}/releases" rel="noopener">Releases</a> · <a href="${repo}/issues" rel="noopener">Issues</a> · <a href="${up}changelog.html">Changelog</a></p>
    </footer>
  </main>
  ${onThis}
</div>
<script src="${up}assets/site.js"></script>
</body>
</html>
`;
}

// Every page goes to pages/, with its links made absolute and clean: index.php serves it at clean(path)
function write(path, html) {
	html = html.replace(/(href|src)="([^"]*)"/g, (all, attr, value) => {
		if (/^(https?:|mailto:|#|\/|data:)/.test(value) || value === '') return all;
		// From the site root: pages in releases/ link with ../ to the top, and the changelog's links are written for the top
		const url = new URL(value.replace(/&amp;/g, '&'), 'https://docs.invalid/');
		const target = url.pathname.slice(1);
		return `${attr}="${esc((target.endsWith('.html') ? clean(target) : '/' + target) + url.search + url.hash)}"`;
	});
	const file = join(out, 'pages', path);
	mkdirSync(dirname(file), { recursive: true });
	writeFileSync(file, html);
}

rmSync(out, { recursive: true, force: true });
mkdirSync(join(out, 'assets/img'), { recursive: true });

// Assets
cpSync(join(root, 'design/fonts'), join(out, 'assets/fonts'), { recursive: true });
copyFileSync(join(root, 'design/f-commerce-mark.svg'), join(out, 'assets/mark.svg'));
for (const img of ['admin.png', 'admin-dark.png', 'installer.png', 'product.png', 'shop.png']) copyFileSync(join(root, 'docs', img), join(out, 'assets/img', img));
const tokens = readFileSync(join(root, 'design/tokens.css'), 'utf8').replace(/url\(fonts\//g, 'url(fonts/');
writeFileSync(join(out, 'assets/site.css'), tokens + '\n' + readFileSync(join(here, 'site.css'), 'utf8'));
copyFileSync(join(here, 'site.js'), join(out, 'assets/site.js'));

// Official language pack, downloaded from /packs/
let greekPackQuery = '';
{
	const pack = join(root, 'dist/greek.fcmod.zip');
	const checksum = pack + '.sha256';

	if (existsSync(pack) && existsSync(checksum)) {
		mkdirSync(join(out, 'packs'), { recursive: true });
		copyFileSync(pack, join(out, 'packs/greek.fcmod.zip'));
		copyFileSync(checksum, join(out, 'packs/greek.fcmod.zip.sha256'));

		const sha256 = readFileSync(checksum, 'utf8').trim().split(/\s+/)[0];
		const zip = execFileSync('unzip', ['-p', pack, 'install.json'], { encoding: 'utf8' });
		const info = JSON.parse(zip);
		greekPackQuery = '?v=' + sha256.slice(0, 12);

		writeFileSync(join(out, 'packs/greek.json'), JSON.stringify({
			version: info.version,
			download: site + '/packs/greek.fcmod.zip' + greekPackQuery,
			sha256,
			url: site + '/languages',
			notes: 'Greek language pack for f-commerce.'
		}, null, 2) + '\n');
	}
}

// Documentation pages
const docs = {
	'README.md': ['docs.html', 'Documentation', 'Everything about installing, running, extending and updating f-commerce.'],
	'install.md': ['install.html', 'Install', 'What you need, the browser installer, the command line installer, and what to do after you install.'],
	'admin.md': ['admin.html', 'The admin', 'Where things are in the f-commerce admin.'],
	'languages.md': ['languages.html', 'Languages and flags', 'Shop and admin languages, SVG flags, and how to add a language.'],
	'themes.md': ['themes.html', 'Themes', 'Install and switch store themes in Design > Themes, and make your own theme.'],
	'theme-builder.md': ['theme-builder.html', 'Theme builder', 'Colours, corners, font, dark mode and custom CSS, with a live preview.'],
	'storefront.md': ['storefront.html', 'Storefront', 'The cart panel, free shipping bar, search while typing, filters and badges.'],
	'invoices.md': ['invoices.html', 'Invoices', 'Business details at the checkout, VAT number checks and orders without tax.'],
	'shop-tools.md': ['shop-tools.html', 'Shop tools', 'Sale campaigns, availability colours, custom code, live carts, customer flags, Excel export and postcodes.'],
	'seo.md': ['seo.html', 'SEO', 'Clean page addresses, titles, redirects, structured data, sitemaps, robots.txt and llms.txt.'],
	'extensions.md': ['extensions.html', 'Extensions', 'Install plugins and themes by hand, keep them up to date, and build your own.'],
	'updates.md': ['updates.html', 'Updates', 'Update f-commerce from GitHub releases, with checksums, backups and restore.'],
	'captcha.md': ['captcha.html', 'Captcha', 'Google reCAPTCHA and Cloudflare Turnstile for shop forms and the admin login.'],
	'cli.md': ['cli.html', 'Command line', 'php fc: updates, backups, users, settings, extensions and shop data from the command line.'],
	'security.md': ['security.html', 'Security', 'What f-commerce does to keep your shop safe, and what you should do.'],
	'rest-api.md': ['rest-api.html', 'REST API', 'Keys, scopes, endpoints, filters, errors, the explorer and the OpenAPI file.'],
	'development.md': ['development.html', 'Development', 'Code layout, the design system, building a release and writing upgrade scripts.'],
};
const shots = {
	'admin.md': '<figure><img src="assets/img/admin.png" alt="The f-commerce admin dashboard" loading="lazy"><figcaption>The admin in light mode. It also has a <a href="assets/img/admin-dark.png">dark mode</a>.</figcaption></figure>',
	'install.md': '<figure><img src="assets/img/installer.png" alt="The f-commerce installer" loading="lazy"><figcaption>The browser installer.</figcaption></figure>',
	'theme-builder.md': '<figure><img src="assets/img/product.png" alt="A product page in the shop" loading="lazy"><figcaption>A product page with the default theme.</figcaption></figure>',
};
for (const [file, [path, title, description]] of Object.entries(docs)) {
	const toc = [];
	let html = markdown(readFileSync(join(root, 'docs', file), 'utf8'), toc);
	if (shots[file]) html = html.replace(/(<\/h1>\n(?:<p>[\s\S]*?<\/p>\n)?)/, `$1${shots[file]}\n`);
	write(path, page({ path, title, description, body: `<article class="prose">${html}</article>`, toc, source: `docs/${file}` }));
}

// Changelog
{
	const toc = [];
	const html = markdown(readFileSync(join(root, 'CHANGELOG.md'), 'utf8'), toc);
	write('changelog.html', page({ path: 'changelog.html', title: 'Changelog', description: 'Every f-commerce release with what was added, changed, removed and fixed.', body: `<article class="prose">${html}</article>`, toc: toc.filter((t) => t.depth === 2), source: 'CHANGELOG.md' }));
}

// The changelog section of one version
function changelogSection(version) {
	const src = readFileSync(join(root, 'CHANGELOG.md'), 'utf8');
	const parts = src.split(/^## /m).slice(1);
	const part = parts.find((p) => p.startsWith(version + ':'));
	return part ? part.replace(/^.*\n/, '').replace(/^### /gm, '### ') : '';
}

// Release logs from git
const statusName = { A: 'Added', M: 'Changed', D: 'Removed', R: 'Renamed', C: 'Copied', T: 'Type changed' };
for (const r of releases) {
	const tag = 'v' + r.version;
	const prevTag = r.previous ? 'v' + r.previous : null;
	const base = prevTag || emptyTree;
	const sha = git('rev-list', '-n1', tag).trim();
	const msg = git('log', '-1', '--format=%B', tag).replace(/\n*Co-Authored-By:.*$/gim, '').trim();
	const commitDate = git('log', '-1', '--format=%aI', tag).trim();
	const parent = prevTag ? git('rev-list', '-n1', prevTag).trim() : null;

	const status = new Map();
	for (const line of git('diff', '--name-status', '-M', base, tag).trim().split('\n')) {
		const [s, a, b] = line.split('\t');
		status.set(b || a, { s: s[0], from: b ? a : null });
	}
	const files = [];
	for (const line of git('diff', '--numstat', '-M', base, tag).trim().split('\n')) {
		const [add, del, ...rest] = line.split('\t');
		let name = rest.join('\t');
		const m = name.match(/^(.*)\{(.*) => (.*)\}(.*)$/);
		if (m) name = (m[1] + m[3] + m[4]).replace(/\/\//g, '/');
		else if (name.includes(' => ')) name = name.split(' => ')[1];
		const st = status.get(name) || { s: 'M', from: null };
		files.push({ name, add: add === '-' ? 0 : +add, del: del === '-' ? 0 : +del, bin: add === '-', ...st });
	}
	files.sort((a, b) => a.name.localeCompare(b.name));
	const totals = files.reduce((t, f) => ({ add: t.add + f.add, del: t.del + f.del }), { add: 0, del: 0 });
	const counts = {};
	for (const f of files) counts[f.s] = (counts[f.s] || 0) + 1;

	// By area: the first two folders under upload/, or the top folder elsewhere
	const area = (n) => {
		const p = n.split('/');
		if (p[0] === 'upload') return p.length > 3 ? p.slice(0, 3).join('/') + '/' : p.slice(0, -1).join('/') + '/' || 'upload/';
		return p.length > 1 ? p[0] + '/' : '(root)';
	};
	const areas = new Map();
	for (const f of files) {
		const a = area(f.name);
		const x = areas.get(a) || { n: 0, add: 0, del: 0, s: {} };
		x.n++; x.add += f.add; x.del += f.del; x.s[f.s] = (x.s[f.s] || 0) + 1;
		areas.set(a, x);
	}

	const link = (f) => {
		const ref = f.s === 'D' ? prevTag : tag;
		return `<a href="${repo}/blob/${ref}/${encodeURI(f.name)}" rel="noopener">${esc(f.name)}</a>`;
	};

	const toc = [];
	const notes = markdown(r.notes);
	const cl = markdown(changelogSection(r.version).replace(/^Released[^\n]*\n/, ''), toc);
	const tocAll = [
		{ depth: 2, id: 'summary', text: 'Summary' },
		{ depth: 2, id: 'downloads', text: 'Downloads and checksums' },
		{ depth: 2, id: 'release-notes', text: 'Release notes' },
		{ depth: 2, id: 'changes', text: 'Changes in detail' },
		...toc.filter((t) => t.depth === 3).map((t) => ({ ...t, depth: 3 })),
		{ depth: 2, id: 'commit', text: 'Commit' },
		{ depth: 2, id: 'areas', text: 'Changes by area' },
		{ depth: 2, id: 'files', text: 'Every file' },
		{ depth: 2, id: 'github', text: 'On GitHub' },
	];
	// Avoid clashing ids between the changelog part and the fixed sections
	const clFixed = cl.replace(/id="files"/, 'id="files-table"').replace(/href="#files"/, 'href="#files-table"');

	const body = `<article class="prose">
<p class="eyebrow">Release log</p>
<h1>f-commerce ${r.version}: ${esc(r.title)}</h1>
<p class="lead">Published ${date(r.published)}. Tag <a href="${repo}/tree/${tag}" rel="noopener"><code>${tag}</code></a>, commit <a href="${repo}/commit/${sha}" rel="noopener"><code>${sha.slice(0, 7)}</code></a>.</p>
<h2 id="summary"><a class="anchor" href="#summary">#</a>Summary</h2>
<div class="stats">
  <div class="stat"><div class="stat-v">${num(files.length)}</div><div class="stat-l">files ${prevTag ? 'changed' : 'in the release'}</div></div>
  <div class="stat"><div class="stat-v plus">+${num(totals.add)}</div><div class="stat-l">lines added</div></div>
  <div class="stat"><div class="stat-v minus">−${num(totals.del)}</div><div class="stat-l">lines removed</div></div>
  <div class="stat"><div class="stat-v">${(r.assets[0].size / 1048576).toFixed(1)} MB</div><div class="stat-l">zip size</div></div>
</div>
<div class="table-wrap"><table>
<tr><th>Version</th><td>${r.version}</td></tr>
<tr><th>Published on GitHub</th><td>${r.published}</td></tr>
<tr><th>Commit date</th><td>${commitDate}</td></tr>
<tr><th>Tag</th><td><a href="${repo}/releases/tag/${tag}" rel="noopener">${tag}</a></td></tr>
<tr><th>Commit</th><td><a href="${repo}/commit/${sha}" rel="noopener"><code>${sha}</code></a></td></tr>
<tr><th>Parent</th><td>${parent ? `<a href="${repo}/commit/${parent}" rel="noopener"><code>${parent}</code></a> (${prevTag})` : 'none: first commit'}</td></tr>
<tr><th>Compare</th><td>${prevTag ? `<a href="${repo}/compare/${prevTag}...${tag}" rel="noopener">${prevTag}...${tag}</a>` : `<a href="${repo}/tree/${tag}" rel="noopener">Browse the code at ${tag}</a>`}</td></tr>
<tr><th>Files by kind</th><td>${Object.entries(counts).map(([k, v]) => `${num(v)} ${statusName[k].toLowerCase()}`).join(', ')}</td></tr>
</table></div>

<h2 id="downloads"><a class="anchor" href="#downloads">#</a>Downloads and checksums</h2>
<div class="table-wrap"><table><thead><tr><th>File</th><th>Size</th><th>SHA-256</th></tr></thead><tbody>
${r.assets.map((a) => `<tr><td><a href="${repo}/releases/download/${tag}/${a.name}" rel="noopener">${a.name}</a></td><td>${num(a.size)}&nbsp;bytes</td><td><code class="hash">${a.sha256}</code></td></tr>`).join('\n')}
</tbody></table></div>
<p>Check the zip after you download it:</p>
<pre><code>${r.assets.some((a) => a.name.endsWith('.sha256'))
		? `sha256sum -c f-commerce-${r.version}.zip.sha256`
		: `echo "${r.assets[0].sha256}  f-commerce-${r.version}.zip" | sha256sum -c`}</code></pre>
<p>Or with the GitHub CLI: <code>gh release download ${tag} -R fossasoft/f-commerce</code></p>

<h2 id="release-notes"><a class="anchor" href="#release-notes">#</a>Release notes</h2>
<p class="muted">As published on the <a href="${repo}/releases/tag/${tag}" rel="noopener">GitHub release</a>.</p>
<blockquote class="notes">${notes}</blockquote>

<h2 id="changes"><a class="anchor" href="#changes">#</a>Changes in detail</h2>
${clFixed}

<h2 id="commit"><a class="anchor" href="#commit">#</a>Commit</h2>
<p><a href="${repo}/commit/${sha}" rel="noopener"><code>${sha}</code></a> on <code>main</code>, ${commitDate}.</p>
<pre class="commit"><code>${esc(msg)}</code></pre>

<h2 id="areas"><a class="anchor" href="#areas">#</a>Changes by area</h2>
<p class="muted">Lines counted by <code>git diff --numstat ${prevTag || '(empty tree)'} ${tag}</code>. Code is under <code>upload/</code>, which is what the zip installs.</p>
<div class="table-wrap"><table><thead><tr><th>Folder</th><th class="r">Files</th><th>Kinds</th><th class="r">Added</th><th class="r">Removed</th></tr></thead><tbody>
${[...areas.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([a, x]) => `<tr><td><a href="${repo}/tree/${x.s.D === x.n ? prevTag : tag}/${encodeURI(a.replace(/\/$/, '').replace('(root)', ''))}" rel="noopener"><code>${esc(a)}</code></a></td><td class="r">${num(x.n)}</td><td>${Object.entries(x.s).map(([k, v]) => `<span class="pill s${k}">${v} ${statusName[k].toLowerCase()}</span>`).join(' ')}</td><td class="r plus">+${num(x.add)}</td><td class="r minus">−${num(x.del)}</td></tr>`).join('\n')}
</tbody></table></div>

<h2 id="files"><a class="anchor" href="#files">#</a>Every file</h2>
<p class="muted">${num(files.length)} files. Each name links to the file on GitHub at <code>${tag}</code> (removed files at <code>${prevTag}</code>).</p>
<input class="filter" type="search" placeholder="Filter files" aria-label="Filter files" data-filter="files-${r.version}">
<details${files.length < 400 ? ' open' : ''}><summary>Show all ${num(files.length)} files</summary>
<div class="table-wrap"><table class="files" id="files-${r.version}"><thead><tr><th>Kind</th><th>File</th><th class="r">Added</th><th class="r">Removed</th></tr></thead><tbody>
${files.map((f) => `<tr><td><span class="pill s${f.s}">${statusName[f.s]}</span></td><td>${link(f)}${f.from ? `<div class="from">from ${esc(f.from)}</div>` : ''}</td><td class="r plus">${f.bin ? 'binary' : '+' + num(f.add)}</td><td class="r minus">${f.bin ? '' : '−' + num(f.del)}</td></tr>`).join('\n')}
</tbody></table></div></details>

<h2 id="github"><a class="anchor" href="#github">#</a>On GitHub</h2>
<ul>
<li><a href="${repo}/releases/tag/${tag}" rel="noopener">Release ${tag}</a></li>
<li><a href="${repo}/commit/${sha}" rel="noopener">Commit ${sha.slice(0, 7)}</a></li>
<li><a href="${repo}/tree/${tag}" rel="noopener">Code at ${tag}</a></li>
${prevTag ? `<li><a href="${repo}/compare/${prevTag}...${tag}" rel="noopener">Compare ${prevTag}...${tag}</a></li>` : ''}
<li><a href="${repo}/archive/refs/tags/${tag}.zip" rel="noopener">Source code (zip)</a> · <a href="${repo}/archive/refs/tags/${tag}.tar.gz" rel="noopener">Source code (tar.gz)</a></li>
<li><a href="${repo}/blob/${tag}/README.md" rel="noopener">README at ${tag}</a></li>
</ul>
</article>`;
	write(`releases/v${r.version}.html`, page({ path: `releases/v${r.version}.html`, title: `${r.version} release log`, description: `Full release log for f-commerce ${r.version}: notes, checksums, the commit and every file changed.`, body, toc: tocAll }));
}

// GitHub references
{
	const key = [
		['README.md', 'What f-commerce is and how to install it'],
		['CHANGELOG.md', 'Every release'],
		['LICENSE.md', 'GNU GPL version 3'],
		['build.sh', 'Builds the design and the release zip'],
		['tools/manifest.py', 'Writes system/manifest.json, which the updater uses to remove old files'],
		['tools/docs-site/build.mjs', 'Builds this documentation site'],
		['design/tokens.css', 'Colours, radius, shadows and fonts for light and dark'],
		['design/components.css', 'Buttons, cards, tables, forms and the rest'],
		['design/build.mjs', 'Builds shadcn.css for the shop, the admin and the installer'],
		['design/icons.mjs', 'Builds the Lucide icon font'],
		['upload/install/cli_install.php', 'Command line installer'],
		['upload/admin/model/tool/update.php', 'Core updater: check, download, checksum, backup, copy, restore'],
		['upload/admin/controller/tool/update.php', 'Updates page and its steps'],
		['upload/admin/model/plugin/update.php', 'Update sources for plugins and themes'],
		['upload/admin/controller/plugin/installer.php', 'Extensions > Installer'],
		['upload/system/library/theme_builder.php', 'Theme builder presets and CSS'],
		['upload/admin/controller/design/theme_builder.php', 'Design > Theme Builder'],
		['upload/admin/rest.php', 'REST API entry point'],
		['upload/admin/controller/rest/api.php', 'REST API: keys, scopes, rate limit, CORS, errors'],
		['upload/admin/model/rest/spec.php', 'OpenAPI file'],
		['upload/admin/controller/tool/rest.php', 'System > REST API'],
		['upload/system/upgrade/1.2.0.php', 'Upgrade script for 1.2.0'],
		['upload/system/manifest.json', 'Every file in the release with its hash'],
		['upload/.htaccess.txt', 'Apache rules'],
	];
	const body = `<article class="prose">
<h1 id="github-references">GitHub references</h1>
<p class="lead">f-commerce is developed in the open at <a href="${repo}" rel="noopener">github.com/fossasoft/f-commerce</a>.</p>
<h2 id="repository"><a class="anchor" href="#repository">#</a>Repository</h2>
<div class="cards">
<a class="card" href="${repo}" rel="noopener"><strong>Code</strong><span>The <code>main</code> branch</span></a>
<a class="card" href="${repo}/releases" rel="noopener"><strong>Releases</strong><span>Zips and checksums</span></a>
<a class="card" href="${repo}/tags" rel="noopener"><strong>Tags</strong><span>One per version</span></a>
<a class="card" href="${repo}/commits/main" rel="noopener"><strong>Commits</strong><span>Every change</span></a>
<a class="card" href="${repo}/issues" rel="noopener"><strong>Issues</strong><span>Report a bug or ask for a feature</span></a>
<a class="card" href="${repo}/pulls" rel="noopener"><strong>Pull requests</strong><span>Send a change</span></a>
</div>
<h2 id="releases"><a class="anchor" href="#releases">#</a>Releases</h2>
<div class="table-wrap"><table><thead><tr><th>Version</th><th>Published</th><th>Tag</th><th>Commit</th><th>Compare</th><th>Download</th><th>Log</th></tr></thead><tbody>
${releases.map((r) => { const tag = 'v' + r.version; const sha = git('rev-list', '-n1', tag).trim(); return `<tr><td><strong>${r.version}</strong></td><td>${r.published.slice(0, 10)}</td><td><a href="${repo}/releases/tag/${tag}" rel="noopener">${tag}</a></td><td><a href="${repo}/commit/${sha}" rel="noopener"><code>${sha.slice(0, 7)}</code></a></td><td>${r.previous ? `<a href="${repo}/compare/v${r.previous}...${tag}" rel="noopener">v${r.previous}...${tag}</a>` : '—'}</td><td><a href="${repo}/releases/download/${tag}/${r.assets[0].name}" rel="noopener">${r.assets[0].name}</a></td><td><a href="releases/${tag}.html">Release log</a></td></tr>`; }).join('\n')}
</tbody></table></div>
<h2 id="api"><a class="anchor" href="#api">#</a>What the updater reads</h2>
<p>Shops check <a href="https://api.github.com/repos/fossasoft/f-commerce/releases/latest" rel="noopener"><code>api.github.com/repos/fossasoft/f-commerce/releases/latest</code></a> at most twice a day, download the zip asset and compare it with the SHA-256 digest GitHub publishes for it. See <a href="updates.html">Updates</a>.</p>
<h2 id="key-files"><a class="anchor" href="#key-files">#</a>Key files</h2>
<div class="table-wrap"><table><thead><tr><th>File</th><th>What it is</th></tr></thead><tbody>
${key.filter(([f]) => existsSync(join(root, f)) || f === 'tools/docs-site/build.mjs').map(([f, d]) => `<tr><td><a href="${repo}/blob/main/${f}" rel="noopener"><code>${f}</code></a></td><td>${esc(d)}</td></tr>`).join('\n')}
</tbody></table></div>
<h2 id="docs-source"><a class="anchor" href="#docs-source">#</a>Documentation source</h2>
<p>Every page here is built from Markdown in the repository. Change a page on GitHub and the next build of this site picks it up.</p>
<ul>${Object.entries(docs).map(([f, [p, t]]) => `<li><a href="${p}">${t}</a>: <a href="${repo}/blob/main/docs/${f}" rel="noopener"><code>docs/${f}</code></a></li>`).join('')}</ul>
</article>`;
	write('github.html', page({ path: 'github.html', title: 'GitHub references', description: 'Links to the f-commerce repository, releases, tags, commits and key files.', body, toc: [
		{ depth: 2, id: 'repository', text: 'Repository' }, { depth: 2, id: 'releases', text: 'Releases' }, { depth: 2, id: 'api', text: 'What the updater reads' },
		{ depth: 2, id: 'key-files', text: 'Key files' }, { depth: 2, id: 'docs-source', text: 'Documentation source' }] }));
}

// Demo
write('demo.html', page({ path: 'demo.html', title: 'Live demo', description: 'Try f-commerce in your browser.', body: `<article class="prose">
<h1 id="live-demo">Live demo</h1>
<p class="lead">See f-commerce ${latest.version} running at <a href="${demo}" rel="noopener">demo.f-commerce.io</a>.</p>
<p><a class="btn" href="${demo}" rel="noopener">Open the demo</a></p>
<figure><img src="assets/img/shop.png" alt="The f-commerce shop" loading="lazy"><figcaption>The shop front.</figcaption></figure>
<p>The demo runs the same zip you can <a href="${repo}/releases/latest" rel="noopener">download from GitHub</a>. Anything you change there may be reset at any time.</p>
</article>` }));

// Home
{
	const body = `<section class="hero">
  <img src="assets/mark.svg" alt="" width="72" height="72">
  <h1>f-commerce documentation</h1>
  <p class="lead">Free, open source shop software that you install on your own hosting, in a few minutes, like WordPress.</p>
  <div class="hero-actions">
    <a class="btn" href="install.html">Install</a>
    <a class="btn btn-outline" href="${repo}/releases/latest" rel="noopener">Download ${latest.version}</a>
    <a class="btn btn-ghost" href="${demo}" rel="noopener">Live demo</a>
  </div>
</section>
<a class="release-card" href="releases/v${latest.version}.html">
  <span class="badge">Latest</span>
  <strong>${latest.version}: ${esc(latest.title)}</strong>
  <span>Published ${date(latest.published)} · Read the full release log</span>
</a>
<h2 class="section">Shop owners</h2>
<div class="cards">
<a class="card" href="install.html"><strong>Install</strong><span>Requirements, browser and command line installer, nginx and Apache</span></a>
<a class="card" href="admin.html"><strong>The admin</strong><span>Where things are</span></a>
<a class="card" href="languages.html"><strong>Languages and flags</strong><span>English by default, the Greek pack, and adding your own</span></a>
<a class="card" href="theme-builder.html"><strong>Theme builder</strong><span>Colours, corners, font, dark mode, custom CSS</span></a>
<a class="card" href="extensions.html"><strong>Extensions</strong><span>Install by hand and update from their own source</span></a>
<a class="card" href="updates.html"><strong>Updates</strong><span>One-click updates from GitHub, with backups</span></a>
<a class="card" href="security.html"><strong>Security</strong><span>What f-commerce does and what you should do</span></a>
</div>
<h2 class="section">Developers</h2>
<div class="cards">
<a class="card" href="rest-api.html"><strong>REST API</strong><span>Keys, scopes, endpoints, errors, OpenAPI</span></a>
<a class="card" href="extensions.html#build-an-extension"><strong>Build an extension</strong><span>Package format and update sources</span></a>
<a class="card" href="development.html"><strong>Development</strong><span>Code layout, design system, releases</span></a>
<a class="card" href="github.html"><strong>GitHub references</strong><span>Repository, releases, commits, key files</span></a>
</div>
<h2 class="section">Releases</h2>
<div class="table-wrap"><table><thead><tr><th>Version</th><th>Published</th><th>What's new</th><th></th></tr></thead><tbody>
${releases.map((r) => `<tr><td><strong>${r.version}</strong></td><td>${r.published.slice(0, 10)}</td><td>${esc(r.title)}</td><td><a href="releases/v${r.version}.html">Log</a> · <a href="changelog.html#${slug(r.version + ': ' + r.title)}">Changelog</a> · <a href="${repo}/releases/tag/v${r.version}" rel="noopener">GitHub</a></td></tr>`).join('\n')}
</tbody></table></div>
<figure class="shot"><img src="assets/img/admin.png" alt="The f-commerce admin" loading="lazy"></figure>`;
	write('index.html', page({ path: 'index.html', title: 'f-commerce documentation', description: 'Install, run, extend and update f-commerce, the free, open source shop software.', body }));
}

// 404, robots, sitemap
write('404.html', page({ path: '404.html', title: 'Page not found', description: 'This page does not exist.', body: '<article class="prose"><h1>Page not found</h1><p>This page does not exist. Start from the <a href="/">documentation home</a>.</p></article>' }));
const pages = ['index.html', 'docs.html', ...Object.values(docs).map(([p]) => p).filter((p) => p !== 'docs.html'), 'demo.html', 'changelog.html', 'github.html', ...releases.map((r) => `releases/v${r.version}.html`)];
writeFileSync(join(out, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${pages.map((p) => `  <url><loc>${site}${clean(p)}</loc></url>`).join('\n')}\n</urlset>\n`);
copyFileSync(join(here, 'index.php'), join(out, 'index.php'));
writeFileSync(join(out, '.htaccess'), 'RewriteEngine On\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteRule ^ index.php [L]\n');
writeFileSync(join(out, 'robots.txt'), `User-agent: *\nAllow: /\nSitemap: ${site}/sitemap.xml\n`);

if (greekPackQuery) {
	const languages = join(out, 'pages/languages.html');
	writeFileSync(languages, readFileSync(languages, 'utf8').replaceAll(site + '/packs/greek.fcmod.zip"', site + '/packs/greek.fcmod.zip' + greekPackQuery + '"'));
}

console.log(`Wrote ${pages.length} pages to ${out}`);
