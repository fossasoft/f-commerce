/*
 * Design > Page Builder: the editor.
 *
 * The page in the middle is the real shop page in a frame, made by the shop itself. This script keeps the page as data
 * (a tree of blocks), asks the shop for the HTML of the sections that changed, and draws what belongs to the editor on
 * top of the frame. Nothing of it is loaded in the shop.
 */
(function() {
'use strict';

const E = JSON.parse(document.getElementById('pb-data').textContent);
const DEFAULT = E.languages[0] ? E.languages[0].code : 'en-gb';
const WIDTHS = {desktop: 1280, tablet: 820, phone: 390};

const byId = (id) => document.getElementById(id);
const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const copy = (value) => JSON.parse(JSON.stringify(value));
const frame = byId('pb-frame');
const over = byId('pb-over');
const shield = byId('pb-shield');
const stage = byId('pb-stage');

let doc = normalize(E.document);
let page = E.page;
let version = page.version;
let readonly = !E.user.modify;
let lost = false;            // somebody else has the page now
let out = false;             // logged out: this browser keeps the changes until the next visit
let lang = DEFAULT;
let device = innerWidth < 768 ? 'phone' : 'desktop';
let selected = null;
let hovered = null;
let target = null;          // the place the next block goes to, chosen with a + button
let leftTab = 'blocks';
let rightTab = 'content';
let undoList = [];
let redoList = [];
let lastKey = '';
let lastTime = 0;
let dirty = false;
let saving = null;
let saveTimer = 0;
let saveState = 'saved';
let inline = null;          // the text that is being changed in the page itself
let drag = null;
let scale = 1;
let shown = '';             // the page as the frame loaded it
let ready = false;
const rendered = new Map(); // section id -> the data its HTML was made from
const failed = new Map();    // sections the shop could not draw
const token = Array.from(crypto.getRandomValues(new Uint8Array(12)), (n) => n.toString(16).padStart(2, '0')).join('');
const backupStart = 'fc_builder_' + page.page_id + '_';
const backupKey = backupStart + token;

/* ---------- Small helpers ---------- */

function t(key, ...args) {
	let text = E.text[key] || key;

	args.forEach((arg) => { text = text.replace('%s', () => arg); });

	return text;
}

function h(tag, props, ...children) {
	const node = document.createElement(tag);

	for (const [key, value] of Object.entries(props || {})) {
		if (value === null || value === undefined || value === false) {
			continue;
		}

		if (key === 'on') {
			for (const [name, handler] of Object.entries(value)) {
				node.addEventListener(name, handler);
			}
		} else if (key === 'data') {
			Object.assign(node.dataset, value);
		} else if (key === 'value' || key === 'checked' || key === 'disabled' || key === 'hidden' || key === 'open' || key === 'indeterminate') {
			node[key] = value;
		} else {
			node.setAttribute(key, value === true ? '' : value);
		}
	}

	children.flat(Infinity).forEach((child) => {
		if (child !== null && child !== undefined && child !== false) {
			node.append(child);
		}
	});

	return node;
}

// Icons come from the shop's own list, never from texts
function icon(name) {
	return svg(E.icons.own[name] || E.icons.shop[name] || E.icons.own.square);
}

function svg(body) {
	const holder = document.createElement('template');

	holder.innerHTML = body.startsWith('<svg') ? body : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + '</svg>';

	return holder.content.firstChild;
}

function button(name, label, action, props) {
	return h('button', Object.assign({type: 'button', class: 'pb-icon', title: label, 'aria-label': label, on: {click: action}}, props), icon(name));
}

function say(text) {
	byId('pb-say').textContent = text;
}

function toast(type, text) {
	const box = h('div', {class: 'alert alert-' + type + ' alert-dismissible', role: type === 'danger' ? 'alert' : 'status'}, text, ' ', h('button', {type: 'button', class: 'btn-close', 'aria-label': t('close'), on: {click: () => box.remove()}}));

	// Good news about the last step is old news by now
	byId('alert').querySelectorAll('.alert-success').forEach((old) => old.remove());
	byId('alert').prepend(box);

	setTimeout(() => box.remove(), type === 'danger' ? 12000 : 5000);
}

const languageName = (code) => (E.languages.find((language) => language.code === code) || {name: code}).name;
const isSmall = () => innerWidth < 992;

function plain(html) {
	return new DOMParser().parseFromString(String(html).replace(/<\/(p|li|h[1-6])>|<br>/g, ' $&'), 'text/html').body.textContent.replace(/\s+/g, ' ').trim();
}

/* ---------- The page as data ---------- */

const def = (type) => E.blocks[type] || null;

function uid() {
	return 'b' + Array.from(crypto.getRandomValues(new Uint8Array(4)), (n) => n.toString(16).padStart(2, '0')).join('');
}

// PHP writes an empty object as an empty list
function normalize(page) {
	page.settings = isObject(page.settings) ? page.settings : {};
	page.blocks = Array.isArray(page.blocks) ? page.blocks : [];

	(function each(list) {
		list.forEach((block) => {
			block.props = isObject(block.props) ? block.props : {};
			block.set = isObject(block.set) ? block.set : {};

			const type = E.blocks[block.type];

			if (type) {
				texts(type.fields, block.props);
			}

			if (type && type.container && !Array.isArray(block.blocks)) {
				block.blocks = [];
			}

			each(block.blocks || []);
		});
	})(page.blocks);

	return page;
}

function texts(fields, props) {
	for (const [name, field] of Object.entries(fields)) {
		if (field.translate) {
			props[name] = isObject(props[name]) ? props[name] : {};
		} else if (field.type === 'items') {
			props[name] = Array.isArray(props[name]) ? props[name] : [];
			props[name].forEach((item) => texts(field.fields, item));
		} else if (field.type === 'order') {
			props[name] = Array.isArray(props[name]) ? props[name] : order(field);
		}
	}
}

function order(field) {
	return copy(field.default || field.options.map((option) => option[0]));
}

function pick(value, code) {
	if (!isObject(value)) {
		return typeof value === 'string' ? value : '';
	}

	return value[code] || value['*'] || value[DEFAULT] || Object.values(value).find(Boolean) || '';
}

function* walk(list, parent, depth) {
	for (const block of list) {
		yield {block: block, parent: parent || null, list: list, depth: depth || 1};

		if (block.blocks) {
			yield* walk(block.blocks, block, (depth || 1) + 1);
		}
	}
}

function find(id) {
	for (const found of walk(doc.blocks)) {
		if (found.block.id === id) {
			found.index = found.list.indexOf(found.block);

			return found;
		}
	}

	return null;
}

function parents(id) {
	const list = [];
	let found = find(id);

	while (found && found.parent) {
		list.unshift(found.parent);
		found = find(found.parent.id);
	}

	return list;
}

function rootOf(id) {
	const list = parents(id);

	return list.length ? list[0] : (find(id) || {}).block;
}

function fits(parent, type) {
	if (parent === '') {
		return type === 'section';
	}

	const into = def(parent);

	if (into && into.child) {
		return type === into.child;
	}

	return type !== 'section' && !isPart(type) && !!into && into.container;
}

// A column or a tab: it can only be in the block it belongs to
const isPart = (type) => !!def(type) && def(type).part;

// Their parts are next to each other
const across = (block) => !!block && ['columns', 'tabs'].includes(block.type);

// The block a page cannot do without, when it is this one or in it
function needed(block) {
	const found = Array.from(walk([block])).find((item) => def(item.block.type) && def(item.block.type).keep && !def(item.block.type).foreign);

	return found ? found.block : null;
}

// Types of blocks that a visitor sees, as the shop counts them: without a language those that everybody sees
function seen(list, code, tabs) {
	const types = new Set();

	list.forEach((block) => {
		if ((block.set.hide || []).length || ((block.set.languages || []).length && !block.set.languages.includes(code))) {
			return;
		}

		types.add(block.type);

		if (block.blocks && (tabs || !['tabs', 'accordion'].includes(block.type))) {
			seen(block.blocks, code, tabs).forEach((type) => types.add(type));
		}
	});

	return Array.from(types).sort();
}

// Blocks of other pages, and those the page has already and can have only once, do not come along
function strip(block) {
	const has = new Set(Array.from(walk(doc.blocks)).map((found) => found.block.type));
	let out = 0;

	(function each(item) {
		if (!item.blocks) {
			return;
		}

		item.blocks = item.blocks.filter((child) => {
			const type = def(child.type);
			const full = !!child.blocks && child.blocks.length > 0;

			if (type && (type.foreign || (type.once && has.has(child.type)))) {
				out++;

				return false;
			}

			if (type && type.once) {
				has.add(child.type);
			}

			each(child);

			// A tab with nothing left in it goes too
			return !(full && !child.blocks.length && type && (type.child || type.part) && child.type !== 'column');
		});
	})(block);

	return out;
}

function height(block) {
	return 1 + Math.max(0, ...(block.blocks || []).map(height));
}

function count(list) {
	return Array.from(walk(list)).length;
}

function defaults(fields) {
	const props = {};

	for (const [name, field] of Object.entries(fields)) {
		if (field.translate) {
			props[name] = isObject(field.default) ? copy(field.default) : {};
		} else if (field.type === 'items') {
			props[name] = Array.from({length: field.new || 0}, () => defaults(field.fields));
		} else if (field.type === 'ids') {
			props[name] = [];
		} else if (field.type === 'link') {
			props[name] = {kind: '', id: 0, url: '', blank: false};
		} else if (field.type === 'toggle') {
			props[name] = !!field.default;
		} else if (field.type === 'number') {
			props[name] = field.default !== undefined ? field.default : field.min || 0;
		} else if (field.type === 'select') {
			props[name] = field.default !== undefined ? field.default : field.options[0][0];
		} else if (field.type === 'focus') {
			props[name] = '50 50';
		} else if (field.type === 'order') {
			props[name] = order(field);
		} else {
			props[name] = field.default || '';
		}
	}

	return props;
}

function create(type) {
	const block = {id: uid(), type: type, v: 1, props: defaults(def(type).fields), set: {}};

	if (def(type).container) {
		block.blocks = def(type).child ? [create(def(type).child), create(def(type).child)] : [];
	}

	return block;
}

function fresh(block) {
	const clone = copy(block);

	for (const found of walk([clone])) {
		found.block.id = uid();
	}

	return clone;
}

function name(block) {
	return def(block.type) ? def(block.type).name : block.type;
}

function summary(block) {
	const type = def(block.type);

	if (!type) {
		return '';
	}

	for (const [key, field] of Object.entries(type.fields)) {
		if (field.translate && pick(block.props[key], lang)) {
			return plain(pick(block.props[key], lang)).slice(0, 60);
		}

		if (field.type === 'items' && block.props[key][0] && field.title && pick(block.props[key][0][field.title], lang)) {
			return plain(pick(block.props[key][0][field.title], lang)).slice(0, 60);
		}

		if ((key === 'source' || key === 'field') && Array.isArray(field.options)) {
			return (field.options.find((option) => option[0] === block.props[key]) || ['', ''])[1];
		}
	}

	if (block.type === 'module') {
		return (E.modules.find((module) => module.code === block.props.code) || {name: ''}).name;
	}

	return '';
}

/* ---------- Changes, undo and saving ---------- */

function change(action, options) {
	options = options || {};

	if (readonly) {
		return false;
	}

	const before = JSON.stringify(doc);
	const was = selected;

	action();

	const after = JSON.stringify(doc);

	if (before === after) {
		return false;
	}

	const total = count(doc.blocks);
	const wrong = after.length > E.limits.bytes * .98 ? 'limit_size' : (total > E.limits.blocks && total > count(JSON.parse(before).blocks) ? 'limit_blocks' : '');

	if (wrong) {
		doc = JSON.parse(before);
		selected = was;
		toast('danger', t(wrong));
		refresh();

		return false;
	}

	// Typing is one step, not one for each letter
	if (!options.key || options.key !== lastKey || Date.now() - lastTime > 2000) {
		undoList.push({doc: before, selected: was});

		let size = 0;

		for (let i = undoList.length - 1; i >= 0; i--) {
			size += undoList[i].doc.length;

			if (size > 20000000 || undoList.length - i > 100) {
				undoList.splice(0, i);

				break;
			}
		}
	}

	redoList = [];
	lastKey = options.key || '';
	lastTime = Date.now();

	changed(options);

	return true;
}

// The changes that are not saved yet stay in this browser
function keep() {
	try {
		localStorage.setItem(backupKey, JSON.stringify({doc: doc, date: Date.now(), version: version, token: out ? token : ''}));
	} catch (error) {
		// This browser keeps nothing, or its place is full: the server still does
	}
}

function changed(options) {
	options = options || {};
	dirty = true;
	page.same = false;
	saveState = 'saving';

	keep();

	clearTimeout(saveTimer);
	saveTimer = setTimeout(save, 1200);

	if (options.quiet) {
		top();
		tree();
	} else {
		refresh();
	}
}

function step(from, to) {
	if (!from.length || readonly) {
		return;
	}

	stopInline();

	const last = from.pop();

	to.push({doc: JSON.stringify(doc), selected: selected});

	const settings = JSON.stringify(doc.settings);

	doc = JSON.parse(last.doc);
	selected = find(selected) ? selected : (find(last.selected) ? last.selected : null);
	lastKey = '';

	changed();

	if (settings !== JSON.stringify(doc.settings)) {
		reload();
	}
}

const undo = () => step(undoList, redoList);
const redo = () => step(redoList, undoList);

async function post(url, data) {
	const body = new FormData();

	Object.entries(data).forEach(([key, value]) => Array.isArray(value) ? value.forEach((item) => body.append(key + '[]', item)) : body.append(key, value));

	const response = await fetch(url, {method: 'POST', body: body, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});

	return answer(response);
}

async function get(url) {
	return answer(await fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}));
}

async function answer(response) {
	const text = await response.text();

	try {
		return JSON.parse(text);
	} catch (error) {
		// The login page instead of an answer
		if (/common\/login|input-password/.test(text) || response.redirected) {
			loggedOut();
		}

		throw new Error('answer');
	}
}

function loggedOut() {
	if (!out) {
		out = true;

		if (dirty || saving) {
			keep();
		}

		notice(t('logged_out'), [{label: t('login'), action: () => location.assign(E.url.login)}]);
	}
}

function save() {
	clearTimeout(saveTimer);

	if (saving) {
		return saving.then(() => dirty ? save() : true);
	}

	if (!dirty || readonly || out) {
		saveState = out && dirty ? 'error' : saveState;
		top();

		return Promise.resolve(!dirty);
	}

	const json = JSON.stringify(doc);

	dirty = false;
	saveState = 'saving';
	top();

	saving = post(E.url.save, {document: json, version: version, token: token}).then((result) => {
		if (result.version) {
			version = result.version;
			saveState = dirty ? 'saving' : 'saved';

			if (!dirty) {
				localStorage.removeItem(backupKey);
			}

			return true;
		}

		if (result.lost) {
			return lose(result.lost).then(() => false);
		}

		dirty = true;
		saveState = 'error';
		toast('danger', result.error || t('error'));

		return false;
	}).catch(() => {
		dirty = true;
		saveState = 'error';

		if (!out) {
			saveTimer = setTimeout(save, 10000);
		}

		return false;
	}).finally(() => {
		saving = null;
		top();

		if (dirty && saveState !== 'error') {
			saveTimer = setTimeout(save, 1200);
		}
	});

	return saving;
}

// Everything is saved, also what somebody typed while the last save was on its way
async function settle() {
	for (let i = 0; i < 5 && (saving || dirty); i++) {
		if (!await save() && !saving) {
			return false;
		}
	}

	return !dirty && !saving && !lost && !out;
}

async function lose(who) {
	if (lost) {
		return;
	}

	stopInline();
	clearTimeout(saveTimer);
	readonly = true;
	lost = true;
	notice(t('lost', who), [{label: t('reload'), action: () => location.reload()}]);
	refresh();

	// The server does not take these changes into the page any more, and keeps them with the older versions
	if (dirty) {
		try {
			dirty = !(await post(E.url.save, {document: JSON.stringify(doc), version: version, token: token})).lost;
		} catch (error) {
			// They stay in this browser
		}
	}

	if (!dirty) {
		localStorage.removeItem(backupKey);
	}

	saveState = dirty ? 'error' : 'saved';
	top();
}

function notice(text, buttons) {
	const box = byId('pb-notice');

	box.replaceChildren(text, ...(buttons || []).map((item) => h('button', {type: 'button', class: 'btn btn-sm btn-light', on: {click: item.action}}, item.label)));
	box.hidden = false;
}

async function lock(force) {
	if (!E.user.modify) {
		return;
	}

	try {
		const result = await post(E.url.lock, {token: token, force: force ? 1 : ''});

		if (result.name) {
			if (!readonly) {
				await (saving || null);
				await lose(result.name);
			}

			return result.name;
		}

		// After taking over, the page is what the other one saved last
		if (force && result.version !== version) {
			location.reload();
		}
	} catch (error) {
		// The next one in half a minute tries again
	}

	return '';
}

/* ---------- The page in the frame ---------- */

function inner() {
	try {
		return frame.contentDocument;
	} catch (error) {
		return null;
	}
}

function canvas() {
	const inside = inner();

	return inside ? inside.querySelector('[data-fcb-page]') : null;
}

function element(id) {
	const root = canvas();

	return root && id ? root.querySelector('[data-fcb="' + id + '"]') : null;
}

function size() {
	const width = stage.clientWidth;
	const tall = stage.clientHeight;
	const view = byId('pb-view');
	const wide = device === 'desktop' ? Math.max(width, WIDTHS.desktop) : WIDTHS[device];
	const gap = device === 'desktop' || width < wide + 32 ? 0 : 16;

	scale = Math.min(1, width / wide);

	const left = Math.round((width - wide * scale) / 2);
	const high = tall - gap * 2;

	Object.assign(view.style, {width: wide + 'px', height: high / scale + 'px', left: left + 'px', top: gap + 'px', transform: scale === 1 ? 'none' : 'scale(' + scale + ')'});
	Object.assign(over.style, {width: wide * scale + 'px', height: high + 'px', left: left + 'px', top: gap + 'px'});
	view.classList.toggle('is-narrow', gap > 0);

	outline();
}

let scrollBack = 0;

// A page for products is shown with one of them
const sample = () => E.product ? '&product_id=' + E.product.product_id : '';

async function reload() {
	stopInline();

	if (page.kind === 'product' && !E.product) {
		loading(true, t('product_none'));

		return;
	}

	if (dirty) {
		await save();
	}

	const inside = inner();

	scrollBack = inside && inside.documentElement ? inside.documentElement.scrollTop : 0;
	ready = false;
	visit++;
	shown = JSON.stringify(doc);

	loading(true);

	frame.src = E.url.preview + sample() + '&edit=1&language=' + encodeURIComponent(lang) + '&time=' + Date.now();
}

function loading(on, text) {
	const box = byId('pb-loading');

	box.hidden = !on;
	box.replaceChildren(text ? h('p', {class: 'pb-hint', style: 'max-width:26rem'}, text) : h('div', {class: 'spinner-border', role: 'status'}, h('span', {class: 'visually-hidden'}, t('page'))));
}

frame.addEventListener('load', () => {
	if (!frame.getAttribute('src')) {
		return;
	}

	const root = canvas();

	if (!root) {
		loading(true, t('frame_error'));

		return;
	}

	const inside = inner();

	ready = true;
	rendered.clear();
	failed.clear();

	const was = JSON.parse(shown).blocks;

	was.forEach((block) => rendered.set(block.id, stamp(block, others(was))));

	inside.addEventListener('mousedown', press, true);
	inside.addEventListener('click', click, true);
	inside.addEventListener('submit', (event) => { event.preventDefault(); event.stopPropagation(); }, true);
	inside.addEventListener('mousemove', (event) => hover(event.target), {passive: true});
	inside.documentElement.addEventListener('mouseleave', () => hover(null));
	inside.addEventListener('keydown', keys);
	inside.addEventListener('scroll', outline, {passive: true});
	inside.defaultView.addEventListener('resize', outline);

	new inside.defaultView.ResizeObserver(outline).observe(inside.body);

	// Text that is not being changed has the normal cursor, blocks show that they can be clicked
	inside.head.append(Object.assign(inside.createElement('style'), {textContent: '[data-fcb]{cursor:default}[data-fcb-edit]{cursor:text}[data-fcb-edit][contenteditable]{outline:0}[data-fcb] a,[data-fcb] button{cursor:default}'}));

	loading(false);
	inside.documentElement.scrollTop = scrollBack;
	size();
	sync();
});

let syncTimer = 0;
let syncing = false;
let visit = 0;              // counts the pages the frame has loaded: an answer for an earlier one is of no use

function sync() {
	clearTimeout(syncTimer);
	syncTimer = setTimeout(render, 40);
}

// Blocks of a product look at the others: the buy box has the price in it when no other block shows it
const others = (blocks) => page.kind === 'product' ? seen(blocks, lang, false).join() + '|' + seen(blocks, lang, true).join() : '';
const stamp = (block, rest) => JSON.stringify(block) + (rest && Array.from(walk([block])).some((found) => def(found.block.type) && def(found.block.type).group === 'product') ? rest : '');

async function render() {
	const root = canvas();

	if (!root || !ready) {
		return;
	}

	arrange();

	if (syncing) {
		return;
	}

	const rest = others(doc.blocks);
	const blocks = doc.blocks.filter((block) => ![rendered.get(block.id), failed.get(block.id)].includes(stamp(block, rest)) && !(inline && rootOf(inline.id) === block));

	if (!blocks.length) {
		return;
	}

	const sent = blocks.map((block) => ({id: block.id, stamp: stamp(block, rest)}));
	const json = JSON.stringify(blocks);
	const now = visit;

	syncing = true;

	try {
		const result = await post(E.url.render + sample() + '&language=' + encodeURIComponent(lang), {document: '{"schema":1,"settings":{},"blocks":' + json + '}', visible: seen(doc.blocks, lang, false).join(), present: seen(doc.blocks, lang, true).join()});

		if (result.error === 'login') {
			loggedOut();
		} else if (now !== visit || !ready) {
			// Another language or another page is in the frame by now
		} else if (!result.html) {
			toast('danger', t('error'));
		} else {
			sent.forEach((item) => {
				// Somebody types in there now: afterwards
				if (inline && (rootOf(inline.id) || {}).id === item.id) {
					return;
				}

				rendered.set(item.id, item.stamp);
				put(item.id, result.html[item.id] || '');
			});
		}
		// Not again until they change
		if (result.error && now === visit) {
			sent.forEach((item) => failed.set(item.id, item.stamp));
		}
	} catch (error) {
		toast('danger', t('error'));
		syncing = false;

		return;
	}

	syncing = false;
	arrange();
	sync();
}

function put(id, html) {
	const root = canvas();
	const old = root.querySelector(':scope > [data-fcb="' + id + '"]');
	const jquery = frame.contentWindow.jQuery;
	const open = old ? Array.from(old.querySelectorAll('details')).map((item) => item.open) : [];
	const panes = old ? Array.from(old.querySelectorAll('.tab-pane.active')).map((item) => item.id.slice(4)) : [];
	let node;

	// The shop's own jQuery, so that scripts of modules run as they do in the shop
	if (jquery) {
		node = jquery(jquery.parseHTML(html, inner(), true)).filter('[data-fcb]')[0];
	} else {
		const holder = inner().createElement('template');

		holder.innerHTML = html;
		node = holder.content.querySelector('[data-fcb]');
	}

	if (!node) {
		if (old) {
			old.remove();
		}

		return;
	}

	if (jquery) {
		if (old) {
			jquery(old).replaceWith(node);
		} else {
			jquery(root).append(node);
		}
	} else if (old) {
		old.replaceWith(node);
	} else {
		root.append(node);
	}

	node.querySelectorAll('details').forEach((item, i) => {
		if (open[i] !== undefined) {
			item.open = open[i];
		}
	});

	panes.forEach(openTab);

	if (node.contains(element(selected))) {
		unfold(selected);
	}
}

// Tabs of the page open here, not with the script of the shop: a click on them means the block
function openTab(id) {
	const root = canvas();
	const pane = root && root.querySelector('#tab-' + id);

	if (!pane || pane.classList.contains('active')) {
		return;
	}

	Array.from(pane.parentNode.children).forEach((other) => ['show', 'active'].forEach((name) => other.classList.toggle(name, other === pane)));

	pane.parentNode.parentNode.querySelectorAll(':scope > [role=tablist] > [data-fcb-tab]').forEach((label) => {
		label.classList.toggle('active', label.dataset.fcbTab === id);
		label.setAttribute('aria-selected', String(label.dataset.fcbTab === id));
	});

	outline();
}

// A block in a closed tab, or behind a closed title, cannot be seen
function unfold(id, self) {
	const node = element(id);

	for (let above = node && node.parentElement; above; above = above.parentElement) {
		if (above.matches('.tab-pane')) {
			openTab(above.id.slice(4));
		} else if (above.matches('details')) {
			above.open = true;
		}
	}

	const own = self && node && node.querySelector(':scope > details');

	if (own) {
		own.open = true;
	}
}

// Same sections in the same order as the data
function arrange() {
	const root = canvas();

	if (!root) {
		return;
	}

	const ids = doc.blocks.map((block) => block.id);

	Array.from(root.children).forEach((node) => {
		if (!node.dataset.fcb || !ids.includes(node.dataset.fcb)) {
			rendered.delete(node.dataset.fcb);
			node.remove();
		}
	});

	const nodes = ids.map((id) => root.querySelector(':scope > [data-fcb="' + id + '"]')).filter(Boolean);

	nodes.forEach((node, i) => {
		if (root.children[i] !== node) {
			root.insertBefore(node, root.children[i] || null);
		}
	});

	// What the law wants to be seen comes after the blocks when no block shows it
	const extra = inner().querySelector('[data-fcb-extra]');

	if (extra) {
		extra.hidden = seen(doc.blocks, lang, true).includes('product_safety');
	}

	outline();
}

/* ---------- Clicks in the page ---------- */

function press(event) {
	const block = event.target.closest ? event.target.closest('[data-fcb]') : null;

	if (inline && !inline.el.contains(event.target)) {
		stopInline();
	}

	if (!block || event.button) {
		if (!block && !event.button) {
			select(null);
		}

		return;
	}

	const label = event.target.closest('[data-fcb-tab]');

	if (label) {
		event.preventDefault();
		openTab(label.dataset.fcbTab);
		select(label.dataset.fcbTab);
		frame.contentWindow.focus();

		return;
	}

	const empty = event.target.closest('.fcb-empty');

	select(block.dataset.fcb);

	if (empty) {
		event.preventDefault();
		aim(block.dataset.fcb, 0);

		return;
	}

	const text = event.target.closest('[data-fcb-edit]');

	if (text && text.closest('[data-fcb]') === block) {
		startInline(block.dataset.fcb, text);
	} else {
		event.preventDefault();
		frame.contentWindow.focus();
	}
}

function click(event) {
	// Links, buttons and forms of the page do nothing here. An answer still opens.
	const summary = event.target.closest ? event.target.closest('summary') : null;

	event.preventDefault();
	event.stopPropagation();

	if (summary && !(inline && inline.el.contains(event.target) && summary.parentNode.open)) {
		summary.parentNode.open = !summary.parentNode.open;
		outline();
	}
}

function hover(node) {
	const block = node && node.closest ? node.closest('[data-fcb]') : null;
	const id = block ? block.dataset.fcb : null;

	if (id !== hovered) {
		hovered = id;
		outline();
	}
}

/* ---------- Changing texts in the page ---------- */

function holder(props, path) {
	const parts = path.split('.');
	const last = parts.pop();

	return [parts.reduce((value, part) => value[part], props), last];
}

function setText(props, key, value) {
	if (!isObject(props[key])) {
		props[key] = {};
	}

	// One text for all languages becomes one for each when somebody changes it in one of them
	if (props[key]['*'] !== undefined) {
		E.languages.forEach((language) => { props[key][language.code] = props[key][language.code] || props[key]['*']; });

		delete props[key]['*'];
	}

	if (value === '') {
		delete props[key][lang];
	} else {
		props[key][lang] = value;
	}
}

function startInline(id, el) {
	if (readonly || (inline && inline.el === el)) {
		return;
	}

	stopInline();

	const kind = el.dataset.fcbText;
	const path = el.dataset.fcbEdit;
	const block = find(id).block;
	const [props, key] = holder(block.props, path);

	inline = {id: id, el: el, kind: kind, path: path, hold: false};

	const raw = pick(props[key], lang);

	// The page shows the name of a product where the text says {name}
	if (kind === 'text') {
		el.style.whiteSpace = 'pre-wrap';
		el.textContent = raw;
	} else if (/\{[a-z]+\}/.test(raw)) {
		if (kind === 'line') {
			el.textContent = raw;
		} else {
			el.innerHTML = tidy(raw, kind === 'inline');
		}
	}

	el.setAttribute('contenteditable', kind === 'line' || kind === 'text' ? 'plaintext-only' : 'true');

	if (!el.isContentEditable) {
		el.setAttribute('contenteditable', 'true');
	}

	el.spellcheck = true;

	inline.input = () => {
		const now = find(id);

		if (!now) {
			return;
		}

		const [props, key] = holder(now.block.props, path);
		const value = kind === 'line' ? el.textContent.replace(/\s+/g, ' ') : (kind === 'text' ? el.innerText.replace(/\u00a0/g, ' ') : tidy(el.innerHTML, kind === 'inline'));

		change(() => setText(props, key, value.trim() === '' ? '' : value), {key: 'text-' + id + path, quiet: true});

		const field = byId('pb-right').querySelector('[data-path="' + path + '"]');

		if (field && field.pbSet) {
			field.pbSet(value);
		}
	};

	inline.key = (event) => {
		if (event.key === 'Enter' && kind === 'line') {
			event.preventDefault();
		} else if (event.key === 'Enter' && (kind === 'text' || kind === 'inline')) {
			event.preventDefault();
			inner().execCommand('insertLineBreak');
		}
	};

	inline.paste = (event) => paste(event, inner(), kind);

	inline.blur = () => {
		if (inline && !inline.hold) {
			setTimeout(() => {
				if (inline && inline.el === el && !inline.hold && inner().activeElement !== el) {
					stopInline();
				}
			}, 0);
		}
	};

	el.addEventListener('input', inline.input);
	el.addEventListener('keydown', inline.key);
	el.addEventListener('paste', inline.paste);
	el.addEventListener('blur', inline.blur);

	bar();
}

function stopInline() {
	if (!inline) {
		return;
	}

	const old = inline;
	const root = rootOf(old.id);

	inline = null;

	old.el.removeEventListener('input', old.input);
	old.el.removeEventListener('keydown', old.key);
	old.el.removeEventListener('paste', old.paste);
	old.el.removeEventListener('blur', old.blur);
	old.el.removeAttribute('contenteditable');
	old.el.blur();

	bar();

	// The shop writes it once more, as visitors will get it
	if (root) {
		rendered.delete(root.id);
		sync();
	}
}

const KEEP = {P: 'p', DIV: 'p', H1: 'h2', H2: 'h2', H3: 'h3', H4: 'h4', H5: 'h4', H6: 'h4', UL: 'ul', OL: 'ol', LI: 'li', BLOCKQUOTE: 'blockquote', B: 'strong', STRONG: 'strong', I: 'em', EM: 'em', U: 'u', S: 's', DEL: 's', STRIKE: 's', SUB: 'sub', SUP: 'sup', SMALL: 'small', A: 'a', BR: 'br'};
const ONELINE = ['strong', 'em', 'u', 's', 'sub', 'sup', 'small', 'a', 'br'];
const LINK = /^(https?:|mailto:|tel:|[^:/?#]*([/?#]|$))/i;

// Only what the shop keeps as well. The server cleans it again: this is for what is seen here.
function tidy(html, oneline) {
	const from = new DOMParser().parseFromString(html, 'text/html').body;

	const write = (node) => {
		let output = '';

		node.childNodes.forEach((child) => {
			if (child.nodeType === 3) {
				output += child.data.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
			} else if (child.nodeType === 1 && !/^(SCRIPT|STYLE|TEMPLATE|IFRAME|OBJECT|SVG|MATH|TEXTAREA|TITLE|META|LINK)$/i.test(child.nodeName)) {
				const tag = KEEP[child.nodeName];
				const text = write(child);

				if (!tag || (oneline && !ONELINE.includes(tag))) {
					output += text + (oneline && tag ? ' ' : '');
				} else if (tag === 'br') {
					output += '<br>';
				} else if (tag === 'a') {
					const href = (child.getAttribute('href') || '').trim();

					output += href && LINK.test(href) ? '<a href="' + href.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '"' + (child.target === '_blank' ? ' target="_blank"' : '') + '>' + text + '</a>' : text;
				} else if (text !== '') {
					output += '<' + tag + '>' + text + '</' + tag + '>';
				}
			}
		});

		return output;
	};

	const output = write(from);

	return oneline ? output.replace(/(<br>|\s)+$/, '') : output;
}

function paste(event, where, kind) {
	const data = event.clipboardData;

	if (!data) {
		return;
	}

	event.preventDefault();

	if (kind === 'line' || kind === 'text') {
		const text = data.getData('text/plain');

		where.execCommand('insertText', false, kind === 'line' ? text.replace(/\s+/g, ' ') : text);
	} else {
		const html = data.getData('text/html');

		where.execCommand('insertHTML', false, html ? tidy(html, kind === 'inline') : data.getData('text/plain').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\n/g, '<br>'));
	}
}

// The buttons above a text: bold, italic, link, and for longer texts headings and lists
function richButtons(where, kind, hold) {
	const run = (command, value) => {
		where().execCommand('styleWithCSS', false, false);
		where().execCommand(command, false, value);
	};

	const tool = (iconName, label, action) => button(iconName, label, action, {on: {mousedown: (event) => event.preventDefault(), click: action}});

	const link = () => {
		const selection = where().getSelection();

		if (!selection.rangeCount) {
			return;
		}

		const range = selection.getRangeAt(0).cloneRange();
		const node = range.commonAncestorContainer;
		const old = (node.nodeType === 1 ? node : node.parentNode).closest('a[href]');
		const input = h('input', {type: 'text', class: 'form-control form-control-sm', style: 'width:14rem', placeholder: t('link_example'), 'aria-label': t('link'), value: old ? old.getAttribute('href') : ''});
		const form = h('form', {class: 'pb-bar', style: 'position:relative;gap:.25rem;border:0;box-shadow:none'}, input, h('button', {type: 'submit', class: 'btn btn-sm btn-primary'}, t('add')), old ? tool('unlink', t('unlink'), () => done('')) : null);
		const place = bars.closest('.pb-bar, .pb-rich > div') || bars;
		const before = Array.from(place.childNodes);

		const done = (url) => {
			place.replaceChildren(...before);
			hold(false, range);

			if (url === '') {
				if (old) {
					const all = where().createRange();

					all.selectNodeContents(old);
					selection.removeAllRanges();
					selection.addRange(all);
				}

				run('unlink');
			} else if (url !== null) {
				if (old) {
					old.setAttribute('href', url);
					old.dispatchEvent(new Event('input', {bubbles: true}));
				} else if (selection.isCollapsed) {
					run('insertHTML', '<a href="' + url.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '">' + url.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</a>');
				} else {
					run('createLink', url);
				}
			}
		};

		form.addEventListener('submit', (event) => {
			event.preventDefault();

			let url = input.value.trim();

			if (/^[^\s@/:]+@[^\s@/:]+\.[a-z]+$/i.test(url)) {
				url = 'mailto:' + url;
			} else if (/^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}(\/|$)/i.test(url) && !/\.(php|html?)$/i.test(url)) {
				url = 'https://' + url;
			}

			done(LINK.test(url) ? url : '');
		});

		input.addEventListener('keydown', (event) => {
			if (event.key === 'Escape') {
				event.preventDefault();
				event.stopPropagation();
				done(null);
			}
		});

		hold(true);
		place.replaceChildren(form);
		input.focus();
	};

	const bars = h('span', {style: 'display:contents'},
		tool('bold', t('bold'), () => run('bold')),
		tool('italic', t('italic'), () => run('italic')),
		tool('link', t('link'), link),
		kind === 'rich' ? [
			tool('heading', t('subheading'), () => run('formatBlock', /^h3$/i.test(where().queryCommandValue('formatBlock')) ? 'p' : 'h3')),
			tool('list', t('list_bullets'), () => run('insertUnorderedList')),
			tool('list-ordered', t('list_numbers'), () => run('insertOrderedList'))
		] : null,
		tool('remove-formatting', t('clear'), () => { run('removeFormat'); if (kind === 'rich') { run('formatBlock', 'p'); } })
	);

	return bars;
}

let barNode = null;

function bar() {
	if (barNode) {
		barNode.remove();
		barNode = null;
	}

	if (inline && (inline.kind === 'rich' || inline.kind === 'inline')) {
		const now = inline;

		barNode = h('div', {class: 'pb-bar', role: 'toolbar'}, richButtons(inner, inline.kind, (on, range) => {
			now.hold = on;

			if (!on) {
				frame.contentWindow.focus();
				now.el.focus();

				const selection = inner().getSelection();

				selection.removeAllRanges();
				selection.addRange(range);
			}
		}));
	}

	outline();
}

/* ---------- What is drawn over the page ---------- */

let drawing = 0;

function outline() {
	cancelAnimationFrame(drawing);
	drawing = requestAnimationFrame(draw);
}

function rect(node) {
	const box = node.getBoundingClientRect();

	return {left: box.left * scale, top: box.top * scale, width: box.width * scale, height: box.height * scale, bottom: box.bottom * scale, right: box.right * scale};
}

function boxStyle(box) {
	return 'left:' + box.left + 'px;top:' + box.top + 'px;width:' + box.width + 'px;height:' + box.height + 'px';
}

function draw() {
	const focus = over.contains(document.activeElement) ? document.activeElement.getAttribute('aria-label') : null;
	const nodes = [];
	const root = canvas();

	if (root && ready) {
		// Places without a block yet
		if (!doc.blocks.length) {
			const box = rect(root);

			nodes.push(h('div', {class: 'pb-empty', style: 'left:0;right:0;top:' + Math.max(0, box.top) + 'px;height:14rem'}, h('div', {class: 'pb-hint', style: 'pointer-events:auto;text-align:center'}, t('empty_page'), h('p', {class: 'mt-2 mb-0'}, h('button', {type: 'button', on: {click: () => { leftTab = 'blocks'; left(); panel('left'); }}}, icon('plus'), t('blocks')), ' ', h('button', {type: 'button', on: {click: () => { leftTab = 'designs'; left(); panel('left'); }}}, icon('layout-template'), t('designs'))))));
			root.style.minHeight = 14 / scale + 'rem';
		} else {
			root.style.minHeight = '';
		}

		if (!readonly && !drag) {
			root.querySelectorAll('.fcb-empty').forEach((empty) => {
				const id = empty.closest('[data-fcb]').dataset.fcb;
				const box = rect(empty);

				if (box.bottom > 0 && box.top < over.clientHeight) {
					nodes.push(h('div', {class: 'pb-empty' + (target && target.parent === id ? ' is-target' : ''), style: boxStyle(box)}, h('button', {type: 'button', on: {click: () => { select(id); aim(id, 0); }}}, icon('plus'), box.width > 130 ? t('add') : null)));
				}
			});
		}

		if (hovered && hovered !== selected && !drag && !inline) {
			const node = element(hovered);
			const found = node && find(hovered);

			if (found) {
				nodes.push(h('div', {class: 'pb-box is-hover', style: boxStyle(rect(node))}, h('span', {}, name(found.block))));
			}
		}

		const node = element(selected);

		if (node) {
			nodes.push(...tools(node));
		}
	}

	if (barNode && inline) {
		const box = rect(inline.el);

		barNode.style.left = Math.max(4, Math.min(over.clientWidth - barNode.offsetWidth - 4, box.left)) + 'px';
		barNode.style.top = (box.bottom + 8 + 40 > over.clientHeight ? Math.max(4, box.top - 44) : box.bottom + 8) + 'px';
		nodes.push(barNode);
	}

	if (drag && drag.mark) {
		nodes.push(drag.mark);
	}

	// The bar stays where it is: moving it in the page would take the cursor out of its link field
	Array.from(over.children).forEach((node) => { if (!nodes.includes(node)) { node.remove(); } });
	nodes.forEach((node) => { if (node.parentNode !== over) { over.append(node); } });

	if (focus) {
		const again = Array.from(over.querySelectorAll('button')).find((node) => node.getAttribute('aria-label') === focus);

		if (again) {
			again.focus();
		}
	}
}

function tools(node) {
	const found = find(selected);
	const box = rect(node);
	const nodes = [h('div', {class: 'pb-box', style: boxStyle(box)})];

	if (!found || drag) {
		return nodes;
	}

	const inside = box.top < 34;
	let top = inside ? Math.min(Math.max(box.top, 0) + 2, box.bottom - 34) : box.top - 32;

	// Not over the names of the tabs it is in: they are to be clicked
	const pane = node.closest('.tab-pane');
	const labels = pane && pane.parentNode.parentNode.querySelector(':scope > [role=tablist]');

	if (labels && top < rect(labels).bottom && top + 32 > rect(labels).top) {
		top = box.bottom + 36 < over.clientHeight ? box.bottom + 4 : box.top + 2;
	}

	if (box.bottom < 0 || box.top > over.clientHeight) {
		return nodes;
	}

	const bars = h('div', {class: 'pb-tools', role: 'toolbar', 'aria-label': name(found.block), style: 'top:' + Math.max(0, top) + 'px;left:' + Math.max(0, Math.min(box.left, over.clientWidth - 240)) + 'px'});

	if (readonly) {
		bars.append(h('span', {class: 'pb-grip', style: 'line-height:1.875rem;padding-inline:.5rem'}, name(found.block)));
	} else {
		bars.append(
			h('button', {type: 'button', class: 'pb-grip', title: t('drag'), 'aria-label': t('drag') + ': ' + name(found.block), on: {pointerdown: (event) => startDrag(event, {id: selected})}}, icon('grip-vertical'), name(found.block)),
			found.parent ? tool('corner', 'chevron-up', t('select_parent'), () => select(found.parent.id, true)) : '',
			tool('up', across(found.parent) ? 'arrow-left' : 'arrow-up', t('move_up'), () => move(-1), !canMove(-1)),
			tool('down', across(found.parent) ? 'arrow-right' : 'arrow-down', t('move_down'), () => move(1), !canMove(1)),
			tool('copy', 'copy', t('duplicate'), duplicate, !!def(found.block.type) && def(found.block.type).once),
			needed(found.block) ? '' : tool('delete', 'trash-2', t('delete'), remove)
		);
	}

	nodes.push(bars);

	if (!readonly && found.block.type !== 'column') {
		const part = isPart(found.block.type);
		const label = part ? t('add') + ': ' + name(found.block) : t('add_after');

		nodes.push(h('button', {type: 'button', class: 'pb-plus', title: label, 'aria-label': label, style: 'left:' + (box.left + box.width / 2) + 'px;top:' + Math.min(box.bottom, over.clientHeight - 14) + 'px', on: {click: () => part ? insert(create(found.block.type), found.parent.id, found.index + 1) : aim(found.parent ? found.parent.id : null, found.index + 1)}}, icon('plus')));
	}

	return nodes;
}

function tool(key, iconName, label, action, disabled) {
	return h('button', {type: 'button', title: label, 'aria-label': label, disabled: !!disabled, on: {click: action}}, icon(iconName));
}

/* ---------- Choosing, adding, moving ---------- */

function select(id, scroll) {
	if (id !== selected) {
		if (inline && inline.id !== id) {
			stopInline();
		}

		selected = id;
		target = null;
		rightTab = 'content';
		tree();
		left();
		right();
	}

	unfold(id);

	if (scroll) {
		reveal(id);
	}

	outline();
}

function reveal(id) {
	const node = element(id);

	unfold(id, true);

	if (node) {
		const box = node.getBoundingClientRect();
		const view = frame.contentWindow;

		if (box.top < 40 || box.bottom > view.innerHeight) {
			view.scrollTo({top: view.scrollY + box.top - Math.max(60, (view.innerHeight - box.height) / 2), behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth'});
		}
	}
}

// The next block that is chosen on the left goes here
function aim(parent, index) {
	target = {parent: parent, index: index};
	leftTab = 'blocks';
	left();
	panel('left');
	outline();

	const first = byId('pb-left').querySelector('.pb-tile:not(:disabled)');

	if (first && !isSmall()) {
		first.focus({preventScroll: true});
	}
}

function depthOf(id) {
	return id ? parents(id).length + 1 : 0;
}

function allowed(blocks, parentId) {
	const more = count(blocks);

	if (count(doc.blocks) + more > E.limits.blocks) {
		toast('danger', t('limit_blocks'));

		return false;
	}

	if (depthOf(parentId) + Math.max(...blocks.map(height)) > E.limits.depth) {
		toast('danger', t('limit_depth'));

		return false;
	}

	return true;
}

function insert(block, parentId, index, message) {
	let parent = parentId ? find(parentId) : null;

	if (parentId && !parent) {
		return false;
	}

	// Everything on the page itself is in a section
	if (!parent && block.type !== 'section') {
		const section = create('section');

		section.blocks = [block];

		if (!allowed([section], null)) {
			return false;
		}

		change(() => { doc.blocks.splice(index, 0, section); selected = block.id; });
	} else {
		if (!allowed([block], parentId)) {
			return false;
		}

		change(() => { (parent ? parent.block.blocks : doc.blocks).splice(index, 0, block); selected = block.id; });
	}

	target = null;
	rightTab = 'content';
	refresh();
	say(message || t('added', name(block)));

	setTimeout(() => reveal(block.id), 250);

	return true;
}

// Where a block goes that is chosen without saying where
function place(type) {
	if (target && (target.parent === null || fits((find(target.parent) || {block: {type: ''}}).block.type, type))) {
		return target;
	}

	if (type === 'section') {
		const root = target && target.parent ? rootOf(target.parent) : (selected ? rootOf(selected) : null);

		return {parent: null, index: root ? doc.blocks.indexOf(root) + 1 : doc.blocks.length};
	}

	let found = selected ? find(selected) : null;

	if (found && fits(found.block.type, type) && (!found.block.blocks.length || found.block.type === 'section' || isPart(found.block.type))) {
		return {parent: found.block.id, index: found.block.blocks.length};
	}

	while (found) {
		if (found.parent && fits(found.parent.type, type)) {
			return {parent: found.parent.id, index: found.index + 1};
		}

		found = found.parent ? find(found.parent.id) : null;

		if (!found) {
			const root = rootOf(selected);

			return {parent: null, index: doc.blocks.indexOf(root) + 1};
		}
	}

	const last = doc.blocks[doc.blocks.length - 1];

	return last ? {parent: last.id, index: last.blocks.length} : {parent: null, index: 0};
}

function add(type) {
	const where = place(type);

	if (insert(create(type), where.parent, where.index) && isSmall()) {
		panel('right');
	}
}

function canMove(by) {
	const found = selected ? find(selected) : null;

	if (!found) {
		return false;
	}

	if (found.list[found.index + by]) {
		return true;
	}

	// Out of what it is in, into the section before or after
	return !!found.parent && !isPart(found.block.type) && !!doc.blocks[doc.blocks.indexOf(rootOf(selected)) + by];
}

function move(by) {
	const found = selected ? find(selected) : null;

	if (!found || !canMove(by)) {
		return;
	}

	change(() => {
		found.list.splice(found.index, 1);

		if (found.index + by >= 0 && found.index + by <= found.list.length) {
			found.list.splice(found.index + by, 0, found.block);
		} else {
			const root = find(found.parent.id) ? rootOf(found.parent.id) : null;
			const next = doc.blocks[doc.blocks.indexOf(root) + by];

			next.blocks.splice(by < 0 ? next.blocks.length : 0, 0, found.block);
		}
	});

	say(t('moved', name(found.block)));
	setTimeout(() => reveal(selected), 200);
}

const equal = (total) => Array(total).fill('1').join('-');

// After a column or a tab went away: as many columns as the layout says, and no block without any part
function mend(id) {
	const found = find(id);

	if (!found || !def(found.block.type) || !def(found.block.type).child) {
		return;
	}

	const total = found.block.blocks.length;

	if (!total) {
		found.list.splice(found.index, 1);
	} else if (found.block.type === 'columns') {
		if (total === 1) {
			// One column is no columns: what is in it takes their place
			found.list.splice(found.index, 1, ...found.block.blocks[0].blocks);
		} else if (found.block.props.layout.split('-').length !== total) {
			found.block.props.layout = equal(total);
		}
	}
}

function remove() {
	const found = selected ? find(selected) : null;

	if (!found || readonly) {
		return;
	}

	const stays = needed(found.block);

	if (stays) {
		toast('warning', t('keep', name(stays)));

		return;
	}

	change(() => {
		found.list.splice(found.index, 1);

		if (found.parent) {
			mend(found.parent.id);
		}

		const next = found.list[found.index] || found.list[found.index - 1];

		selected = next && find(next.id) ? next.id : (found.parent && find(found.parent.id) ? found.parent.id : null);
	});

	say(t('deleted', name(found.block)));
}

function duplicate() {
	const found = selected ? find(selected) : null;

	if (!found || readonly) {
		return;
	}

	if (def(found.block.type) && def(found.block.type).once) {
		return;
	}

	const again = fresh(found.block);

	strip(again);

	if (found.block.type === 'column') {
		if (found.list.length > 5 || !allowed([again], found.parent.id)) {
			return;
		}

		change(() => {
			found.list.splice(found.index + 1, 0, again);
			found.parent.props.layout = equal(found.list.length);
			selected = again.id;
		});

		return;
	}

	insert(again, found.parent ? found.parent.id : null, found.index + 1);
}

function copyBlock() {
	const found = selected ? find(selected) : null;

	if (found && !isPart(found.block.type)) {
		localStorage.setItem('fc_builder_clipboard', JSON.stringify(found.block));
		toast('success', t('copied', name(found.block)));
		right();
	}
}

function pasteBlock() {
	let block;

	try {
		block = JSON.parse(localStorage.getItem('fc_builder_clipboard'));
	} catch (error) {
		return;
	}

	if (!block || !def(block.type) || readonly) {
		return;
	}

	block = fresh(block);
	normalize({blocks: [block]});

	// What is copied may come from another page
	const type = def(block.type);

	if (type.foreign || type.part || (type.once && Array.from(walk(doc.blocks)).some((found) => found.block.type === block.type))) {
		toast('warning', t(type.foreign ? 'paste_foreign' : 'paste_once', name(block)));

		return;
	}

	strip(block);

	const where = place(block.type);

	insert(block, where.parent, where.index);
}

/* ---------- Dragging ---------- */

function startDrag(event, what) {
	if (readonly || event.button) {
		return;
	}

	const from = {x: event.clientX, y: event.clientY};
	const type = what.type || find(what.id).block.type;
	const label = what.type ? def(type).name : name(find(what.id).block);

	const begin = () => {
		stopInline();
		drag = {what: what, type: type, drop: null, mark: null, ghost: h('div', {class: 'pb-ghost'}, svg(def(type) ? def(type).icon : E.icons.own.square), label)};
		document.body.append(drag.ghost);
		shield.hidden = false;
		panel(null);
		drag.timer = setInterval(roll, 30);
	};

	const roll = () => {
		const box = stage.getBoundingClientRect();
		const y = drag.y - box.top;

		if (drag.x > box.left && drag.x < box.right && y > -20 && y < box.height + 20) {
			const by = y < 60 ? y - 60 : (y > box.height - 60 ? y - box.height + 60 : 0);

			if (by) {
				frame.contentWindow.scrollBy(0, by / 4);
				seek();
			}
		}
	};

	const seek = () => {
		const drop = drag.x > stage.getBoundingClientRect().left && drag.x < stage.getBoundingClientRect().right ? dropAt(drag.x, drag.y) : dropInTree(drag.x, drag.y);

		drag.drop = drop;
		drag.mark = drop && drop.box ? h('div', {class: 'pb-drop' + (drop.inside ? ' is-inside' : ''), style: boxStyle(drop.box)}) : null;
		draw();
	};

	const moveTo = (event) => {
		if (!drag) {
			if (Math.hypot(event.clientX - from.x, event.clientY - from.y) < 6) {
				return;
			}

			begin();
		}

		event.preventDefault();
		drag.x = event.clientX;
		drag.y = event.clientY;
		drag.ghost.style.left = event.clientX + 'px';
		drag.ghost.style.top = event.clientY + 'px';
		seek();
	};

	const end = (event) => {
		document.removeEventListener('pointermove', moveTo);
		document.removeEventListener('pointerup', end);
		document.removeEventListener('pointercancel', end);
		document.removeEventListener('keydown', stop, true);

		if (!drag) {
			return;
		}

		const drop = event.type === 'pointerup' ? drag.drop : null;
		const done = drag;

		clearInterval(drag.timer);
		drag.ghost.remove();
		drag = null;
		shield.hidden = true;
		dropMarks();

		// The click that follows is not a click on a tile
		const swallow = (event) => { event.preventDefault(); event.stopPropagation(); };

		addEventListener('click', swallow, true);
		setTimeout(() => removeEventListener('click', swallow, true), 0);

		if (drop) {
			finish(done.what, drop);
		}

		outline();
	};

	const stop = (event) => {
		if (event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			end({type: 'pointercancel'});
		}
	};

	document.addEventListener('pointermove', moveTo);
	document.addEventListener('pointerup', end);
	document.addEventListener('pointercancel', end);
	document.addEventListener('keydown', stop, true);

	if (event.target.setPointerCapture && event.pointerType === 'touch') {
		event.target.releasePointerCapture(event.pointerId);
	}
}

function finish(what, drop) {
	if (what.type) {
		insert(create(what.type), drop.parent, drop.index);

		return;
	}

	const found = find(what.id);
	const same = (found.parent ? found.parent.id : null) === drop.parent;
	let index = drop.index;

	if (same && index > found.index) {
		index--;
	}

	if (same && index === found.index) {
		return;
	}

	const wrap = drop.parent === null && found.block.type !== 'section';

	if (depthOf(drop.parent) + height(found.block) + (wrap ? 1 : 0) > E.limits.depth) {
		toast('danger', t('limit_depth'));

		return;
	}

	change(() => {
		const list = drop.parent ? find(drop.parent).block.blocks : doc.blocks;
		let block = found.block;

		found.list.splice(found.index, 1);

		if (wrap) {
			block = create('section');
			block.blocks = [found.block];
		}

		list.splice(index, 0, block);
		selected = found.block.id;

		if (!same) {
			[found.parent && found.parent.id, drop.parent].filter(Boolean).forEach(mend);
		}
	});

	say(t('moved', name(found.block)));
}

// May the dragged block go into this one? Never into itself.
function takes(id) {
	const found = find(id);

	if (!found || !fits(found.block.type, drag.type)) {
		return false;
	}

	if (found.block.type === 'columns' && found.block.blocks.length > 5 && !found.block.blocks.some((block) => block.id === drag.what.id)) {
		return false;
	}

	return !drag.what.id || (id !== drag.what.id && !parents(id).some((block) => block.id === drag.what.id));
}

function dropAt(clientX, clientY) {
	const root = canvas();
	const view = byId('pb-view').getBoundingClientRect();
	const x = (clientX - view.left) / scale;
	const y = (clientY - view.top) / scale;

	if (!root) {
		return null;
	}

	const line = (box, vertical, end) => vertical
		? {left: (end ? box.right : box.left) - 2, top: box.top, width: 4, height: box.height}
		: {left: box.left, top: (end ? box.bottom : box.top) - 2, width: box.width, height: 4};

	const between = (id, nodes, vertical) => {
		let index = nodes.length;

		for (let i = 0; i < nodes.length; i++) {
			const box = nodes[i].getBoundingClientRect();

			if (vertical ? x < box.left + box.width / 2 : y < box.top + box.height / 2) {
				index = i;

				break;
			}
		}

		const at = nodes[index] || nodes[nodes.length - 1];

		return {parent: id, index: index, box: at ? line(rect(at), vertical, !nodes[index]) : null};
	};

	const sections = Array.from(root.children).filter((node) => node.dataset.fcb);

	if (drag.type === 'section' || !sections.length) {
		return sections.length ? between(null, sections, false) : {parent: null, index: 0, inside: true, box: rect(root)};
	}

	const under = inner().elementFromPoint(x, y);
	const label = under && under.closest('[data-fcb-tab]');
	let node = under && under.closest('[data-fcb]');

	// Over the name of a tab: it opens and takes the block
	if (label && !isPart(drag.type)) {
		openTab(label.dataset.fcbTab);
		node = element(label.dataset.fcbTab);
	}

	// At the edge of a section: a section of its own between the two
	const section = node && sections.find((item) => item.contains(node));
	const edge = section && section.getBoundingClientRect();

	if (!isPart(drag.type) && (!section || y - edge.top < 8 || edge.bottom - y < 8)) {
		return between(null, sections, false);
	}

	while (node && root.contains(node)) {
		const id = node.dataset.fcb;

		if (takes(id)) {
			const parent = find(id).block;
			const nodes = parent.blocks.map((block) => parent.type === 'tabs' ? root.querySelector('[data-fcb-tab="' + block.id + '"]') : element(block.id)).filter(Boolean);

			return nodes.length ? between(id, nodes, across(parent)) : {parent: id, index: 0, inside: true, box: rect(node.querySelector('.fcb-empty') || node)};
		}

		node = node.parentElement && node.parentElement.closest('[data-fcb]');
	}

	return null;
}

function dropMarks(row, mark) {
	document.querySelectorAll('.pb-row.is-before,.pb-row.is-after,.pb-row.is-inside').forEach((node) => node.classList.remove('is-before', 'is-after', 'is-inside'));

	if (row) {
		row.classList.add(mark);
	}
}

function dropInTree(clientX, clientY) {
	const node = document.elementFromPoint(clientX, clientY);
	const row = node && node.closest('.pb-row[data-id]');

	dropMarks();

	if (!row || row.dataset.id === drag.what.id) {
		return null;
	}

	const found = find(row.dataset.id);
	const box = row.getBoundingClientRect();
	const part = (clientY - box.top) / box.height;
	const parent = found.parent ? found.parent.id : null;
	const beside = found.parent ? takes(found.parent.id) : drag.type === 'section';

	if (takes(row.dataset.id) && (part > .3 && part < .7 || !beside)) {
		dropMarks(row, 'is-inside');

		return {parent: row.dataset.id, index: found.block.blocks.length};
	}

	if (!beside) {
		return null;
	}

	dropMarks(row, part < .5 ? 'is-before' : 'is-after');

	return {parent: parent, index: found.index + (part < .5 ? 0 : 1)};
}

/* ---------- The bar at the top ---------- */

function refresh() {
	if (selected && !find(selected)) {
		selected = null;
	}

	top();
	left();
	right();
	sync();
	outline();
}

function status() {
	if (page.scheduled) {
		return ['is-date', t('scheduled', date(page.scheduled))];
	}

	return page.status ? (page.same ? ['is-live', t('visible')] : ['is-changed', t('visible_changed')]) : ['', t('visible_no')];
}

// The date as it was chosen: the time of the shop, not of this computer
function date(text) {
	return new Date(text.replace(' ', 'T')).toLocaleString(document.documentElement.lang || undefined, {dateStyle: 'medium', timeStyle: 'short'});
}

function top() {
	const bar = byId('pb-top');
	const focus = bar.contains(document.activeElement) ? document.activeElement.dataset.key : null;
	const [kind, label] = status();

	const devices = h('div', {class: 'pb-group pb-devices', role: 'group'}, ['desktop', 'tablet', 'phone'].map((code) => button({desktop: 'monitor', tablet: 'tablet', phone: 'smartphone'}[code], t(code), () => { device = code; top(); size(); }, {'aria-pressed': String(device === code), data: {key: code}})));

	const languages = E.languages.length > 1 ? h('select', {class: 'form-select form-select-sm', title: t('language'), 'aria-label': t('language'), data: {key: 'language'}, on: {change: (event) => { stopInline(); lang = event.target.value; refresh(); reload(); }}}, E.languages.map((language) => h('option', {value: language.code, selected: language.code === lang}, language.name))) : null;

	const state = h('span', {class: 'pb-saved' + (saveState === 'error' ? ' is-error' : ''), role: 'status'}, readonly ? '' : t({saved: 'saved', saving: 'saving', error: 'save_error'}[saveState]));

	bar.replaceChildren(
		h('a', {href: E.url.back, class: 'pb-icon', title: t('back'), 'aria-label': t('back'), data: {key: 'back'}, on: {click: leave}}, icon('arrow-left')),
		h('div', {class: 'pb-title'}, h('strong', {}, document.title.replace('F-Commerce | ', '')), h('span', {class: 'pb-pill ' + kind}, label)),
		languages || '',
		devices,
		h('div', {class: 'pb-group', role: 'group'},
			button('undo-2', t('undo'), undo, {disabled: !undoList.length || readonly, data: {key: 'undo'}}),
			button('redo-2', t('redo'), redo, {disabled: !redoList.length || readonly, data: {key: 'redo'}})
		),
		state,
		button('eye', t('preview'), preview, {class: 'pb-icon pb-preview', data: {key: 'preview'}}),
		menu(),
		h('button', {type: 'button', class: 'btn btn-primary btn-sm', data: {key: 'publish'}, disabled: lost || (readonly && !E.user.publish), on: {click: publish}}, t(page.status && !page.same ? 'publish_changes' : 'publish'))
	);

	if (focus) {
		const again = bar.querySelector('[data-key="' + focus + '"]');

		if (again) {
			again.focus();
		}
	}
}

// The list should not say that somebody works on this page when that was the one who just left
async function leave(event) {
	if (event.ctrlKey || event.metaKey || event.shiftKey || readonly) {
		return;
	}

	event.preventDefault();
	stopInline();

	if (await settle()) {
		await post(E.url.unlock, {token: token}).catch(() => {});
	}

	location = E.url.back;
}

let menuOpen = false;

function menu() {
	const off = page.landing ? 'landing_off' : (page.kind === 'product' ? 'product_off' : 'back_old');

	const items = [
		['history', t('versions'), versions],
		readonly ? null : ['layout-template', t('start_again'), () => start(false)],
		page.status || page.scheduled ? ['external-link', t('view'), () => open(E.url.view + sample(), '_blank', 'noopener')] : ['eye', t('preview'), preview],
		E.url.details ? ['settings', t('details'), () => open(E.url.details, '_blank', 'noopener')] : null,
		['circle-question-mark', t('help'), help],
		page.scheduled && E.user.publish ? ['calendar-clock', t('cancel_date'), () => act(E.url.cancel, () => { page.scheduled = ''; })] : null,
		page.status && E.user.publish ? ['undo-2', t(off), async () => {
			if (await ask(t(off), t(off + '_confirm'), t(off))) {
				act(E.url.unpublish, () => { page.status = false; page.scheduled = ''; });
			}
		}] : null
	].filter(Boolean);

	const list = h('ul', {role: 'menu', hidden: !menuOpen}, items.map(([iconName, label, action]) => h('li', {role: 'none'}, h('button', {type: 'button', role: 'menuitem', on: {click: () => { menuOpen = false; list.hidden = true; toggle.setAttribute('aria-expanded', 'false'); action(); }}}, icon(iconName), label))));

	const toggle = button('ellipsis', t('more'), (event) => {
		event.stopPropagation();
		menuOpen = !menuOpen;
		list.hidden = !menuOpen;
		toggle.setAttribute('aria-expanded', String(menuOpen));

		if (menuOpen) {
			list.querySelector('button').focus();
		}
	}, {'aria-haspopup': 'menu', 'aria-expanded': String(menuOpen), data: {key: 'more'}});

	const box = h('div', {class: 'pb-menu', on: {keydown: (event) => {
		const buttons = Array.from(list.querySelectorAll('button'));
		const at = buttons.indexOf(document.activeElement);

		if (event.key === 'Escape' && menuOpen) {
			event.stopPropagation();
			menuOpen = false;
			list.hidden = true;
			toggle.setAttribute('aria-expanded', 'false');
			toggle.focus();
		} else if (menuOpen && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
			event.preventDefault();
			event.stopPropagation();
			buttons[(at + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length].focus();
		}
	}}}, toggle, list);

	return box;
}

document.addEventListener('click', (event) => {
	if (menuOpen && !event.target.closest('.pb-menu')) {
		menuOpen = false;
		top();
	}
});

async function act(url, done) {
	try {
		const result = await post(url, {version: version});

		if (result.error) {
			toast('danger', result.error);
		} else {
			done(result);
			toast('success', result.success);
			top();
		}
	} catch (error) {
		toast('danger', t('error'));
	}
}

async function preview() {
	const tab = open('about:blank', '_blank');

	stopInline();
	await settle();

	if (tab) {
		tab.location = E.url.preview + sample() + '&language=' + encodeURIComponent(lang);
	}
}

/* ---------- Dialogs ---------- */

function dialog(title, body, buttons, wide) {
	return new Promise((resolve) => {
		let result = null;

		const close = (value) => { result = value; box.close(); };

		const box = h('dialog', {class: 'pb-dialog' + (wide ? ' is-wide' : ''), 'aria-label': title, on: {close: () => { box.remove(); resolve(result); }}},
			h('form', {method: 'dialog', on: {submit: (event) => { event.preventDefault(); const main = buttons.find((item) => item.main); if (main) { close(main.value); } }}},
				h('header', {}, h('h2', {}, title), button('x', t('close'), () => close(null))),
				h('div', {class: 'pb-body'}, typeof body === 'function' ? body(close) : body),
				buttons.length ? h('footer', {}, buttons.map((item) => h('button', {type: item.main ? 'submit' : 'button', class: 'btn ' + (item.main ? 'btn-primary' : 'btn-light'), on: item.main ? {} : {click: () => close(item.value === undefined ? null : item.value)}}, item.label))) : null
			)
		);

		document.body.append(box);
		box.showModal();
	});
}

const ask = (title, text, label) => dialog(title, h('p', {class: 'mb-0'}, text), [{label: t('cancel')}, {label: label, value: true, main: true}]);

function help() {
	const keysOf = (...list) => h('dt', {}, list.map((key, i) => [i ? ' ' : '', h('kbd', {}, key)]));

	dialog(t('help'), h('dl', {class: 'pb-keys'},
		keysOf('Ctrl Z', 'Ctrl Shift Z'), h('dd', {}, t('key_undo')),
		keysOf('Ctrl S'), h('dd', {}, t('key_save')),
		keysOf('Ctrl C', 'Ctrl V', 'Ctrl D'), h('dd', {}, t('key_copy')),
		keysOf('Alt ↑', 'Alt ↓'), h('dd', {}, t('key_move')),
		keysOf('Delete'), h('dd', {}, t('key_delete')),
		keysOf('Esc'), h('dd', {}, t('key_parent'))
	), [{label: t('close')}]);
}

async function versions() {
	await save();

	let result;

	try {
		result = await get(E.url.versions);
	} catch (error) {
		toast('danger', t('error'));

		return;
	}

	const id = await dialog(t('versions'), (close) => (result.versions || []).length ? h('ul', {class: 'pb-list'}, result.versions.map((item) => h('li', {}, h('div', {}, item.date, ' ', item.live ? h('span', {class: 'pb-pill is-live'}, t('versions_live')) : null, h('small', {}, item.type + (item.name ? ' - ' + item.name : ''))), readonly ? null : h('button', {type: 'button', class: 'btn btn-light btn-sm', on: {click: () => close(item.revision_id)}}, t('restore'))))) : h('p', {class: 'mb-0'}, t('versions_none')), []);

	if (id) {
		const version = await get(E.url.version + '&revision_id=' + id);

		if (version.document) {
			replace(normalize(version.document));
			toast('success', t('restored'));
		} else {
			toast('danger', version.error || t('error'));
		}
	}
}

function replace(next) {
	const settings = JSON.stringify(doc.settings);

	selected = null;
	change(() => { doc = next; });
	refresh();

	if (settings !== JSON.stringify(doc.settings)) {
		reload();
	}
}

function designCard(design, action, note) {
	return h('button', {type: 'button', class: 'pb-design', disabled: readonly, on: {click: action}}, design.image ? h('img', {src: design.image, alt: '', loading: 'lazy', width: 480, height: note || 240}) : null, h('span', {}, design.name));
}

async function start(first) {
	const choice = await dialog(t('start_title'), (close) => [
		h('p', {class: 'mb-0 text-muted'}, t('start_help')),
		h('div', {class: 'pb-starts'},
			page.landing || page.kind === 'product' ? null : h('button', {type: 'button', class: 'pb-design', on: {click: () => close('now')}}, h('div', {}, icon('file-text')), h('span', {}, t('start_now'))),
			E.designs.pages.map((design) => designCard(design, () => close(design.code), 360)),
			h('button', {type: 'button', class: 'pb-design', on: {click: () => close('empty')}}, h('div', {}, icon('plus')), h('span', {}, t('start_empty')))
		)
	], [], true);

	if (!choice || (choice === 'now' && first)) {
		return;
	}

	if (choice === 'empty') {
		const needs = Object.values(E.blocks).filter((block) => block.keep && !block.foreign);
		const blocks = [];

		if (needs.length) {
			blocks.push(create('section'));
			blocks[0].blocks = needs.map((block) => create(block.type));
		}

		replace({schema: 1, settings: {title: !['home', 'product'].includes(page.kind), breadcrumb: page.kind !== 'home', columns: false}, blocks: blocks});

		return;
	}

	try {
		if (choice === 'now') {
			replace(normalize((await get(E.url.start)).document));
		} else {
			await useDesign(choice);
		}
	} catch (error) {
		toast('danger', t('error'));
	}
}

async function useDesign(code) {
	replace(normalize({schema: 1, settings: {title: false, breadcrumb: page.kind === 'product', columns: false}, blocks: (await get(E.url.design + '&of=page&code=' + code)).blocks}));
}

// What a visitor would notice
function checks() {
	const list = [];
	const missing = {};

	const look = (block, fields, props) => {
		for (const [key, field] of Object.entries(fields)) {
			if (!applies(field, props)) {
				continue;
			}

			if (field.type === 'items') {
				props[key].forEach((item) => look(block, field.fields, item));
			} else if (field.translate) {
				if (Object.values(props[key]).some(Boolean) && !props[key]['*']) {
					E.languages.forEach((language) => {
						if (!props[key][language.code] && (!block.set.languages || block.set.languages.includes(language.code))) {
							missing[language.code] = (missing[language.code] || 0) + 1;
						}
					});
				}
			} else if (field.need && field.type === 'image' && !props[key]) {
				list.push([block, t('check_image', name(block))]);
			} else if (field.need && field.type === 'link' && !props[key].kind && pick(props.button || props.text, lang)) {
				list.push([block, t('check_link', name(block))]);
			} else if (field.need && (field.type === 'ids' ? !props[key].length : field.type === 'module' && !props[key])) {
				list.push([block, t('check_need', name(block))]);
			}
		}
	};

	for (const found of walk(doc.blocks)) {
		if (def(found.block.type)) {
			look(found.block, def(found.block.type).fields, found.block.props);
		}
	}

	Object.entries(missing).forEach(([code, total]) => list.push([null, t('check_language', languageName(code), String(total), languageName(DEFAULT)), code]));

	return list;
}

async function publish() {
	stopInline();

	if (!E.user.publish) {
		dialog(t('publish'), h('p', {class: 'mb-0'}, t('publish_none')), [{label: t('close')}]);

		return;
	}

	if (!await settle()) {
		if (!lost && !out) {
			toast('danger', t('error'));
		}

		return;
	}

	// A product page on which not everybody could buy
	const everybody = seen(doc.blocks, '', false);
	const without = Object.values(E.blocks).find((block) => block.keep && !block.foreign && !everybody.includes(block.type));

	if (without) {
		dialog(t('publish'), h('p', {class: 'mb-0'}, t('keep_seen', without.name)), [{label: t('close')}]);

		return;
	}

	if (E.used && E.used.use === 'none' && !await useDialog(t('use_first'))) {
		return;
	}

	// What is published is what is on the screen now
	const looked = version;
	const list = checks();
	const when = h('input', {type: 'datetime-local', class: 'form-control mt-2', hidden: true, 'aria-label': t('publish_date')});
	const radio = (value, label, checked) => h('label', {class: 'pb-check'}, h('input', {type: 'radio', name: 'when', value: value, class: 'form-check-input', checked: checked, on: {change: () => { when.hidden = value !== 'date'; if (value === 'date') { when.focus(); } }}}), label);

	const go = await dialog(t('publish'), (close) => [
		h('p', {}, t(page.status ? 'publish_again' : (page.landing ? 'publish_landing' : (E.used ? 'publish_product' : 'publish_first')))),
		E.used ? h('ul', {}, E.used.usage.map((line) => h('li', {}, line))) : null,
		E.used && !page.status && E.used.rivals.length ? h('p', {}, t('publish_rivals', E.used.rivals.join(', '))) : null,
		radio('now', t('publish_now'), true),
		radio('date', t('publish_date')),
		when,
		list.length ? h('div', {class: 'pb-warn'}, h('strong', {}, t('checks')), h('ul', {}, list.slice(0, 12).map(([block, text, code]) => h('li', {}, h('button', {type: 'button', on: {click: () => {
			close(null);

			if (block) {
				select(block.id, true);
				panel('right');
			} else {
				lang = code;
				refresh();
				reload();
			}
		}}}, text))))) : null
	], [{label: t('cancel')}, {label: t('publish'), value: true, main: true}]);

	if (!go) {
		return;
	}

	const chosen = when.hidden ? '' : when.value.slice(0, 16);

	if (!when.hidden && !chosen) {
		toast('danger', t('publish_date'));

		return;
	}

	try {
		const result = await post(E.url.publish, {version: looked, date: chosen, state: E.used ? E.used.state : ''});

		if (result.error) {
			toast('danger', result.error);

			// Somebody chose other products for it in the list
			if (result.used) {
				E.used = result.used;
				right();
			}

			return;
		}

		if (result.scheduled) {
			page.scheduled = result.scheduled;
		} else {
			page.status = true;
			page.same = true;
			page.scheduled = '';
		}

		toast('success', result.success);
		top();
	} catch (error) {
		toast('danger', t('error'));
	}
}

/* ---------- The panel on the left: blocks, designs, structure ---------- */

function tablist(tabs, active, choose) {
	return h('div', {class: 'pb-tablist', role: 'tablist', on: {keydown: (event) => {
		if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
			const codes = tabs.map((tab) => tab[0]);
			const next = codes[(codes.indexOf(active) + (event.key === 'ArrowRight' ? 1 : -1) + codes.length) % codes.length];

			event.preventDefault();
			event.stopPropagation();
			choose(next);

			const again = document.querySelector('[data-tab="' + next + '"]');

			if (again) {
				again.focus();
			}
		}
	}}}, tabs.map(([code, label, extra]) => h('button', {type: 'button', role: 'tab', class: 'pb-tab ' + (extra || ''), 'aria-selected': String(code === active), tabindex: code === active ? 0 : -1, data: {tab: code}, on: {click: () => choose(code)}}, label)));
}

function left() {
	const side = byId('pb-left');
	const old = side.querySelector('.pb-scroll');
	const at = old && old.dataset.of === leftTab ? old.scrollTop : 0;
	const focus = side.contains(document.activeElement) ? document.activeElement.dataset.key || document.activeElement.dataset.id : null;
	const body = h('div', {class: 'pb-scroll', data: {of: leftTab}});

	if (leftTab === 'blocks') {
		if (target) {
			body.append(h('div', {class: 'pb-hint'}, t('place_help')));
		}

		Object.entries(E.groups).forEach(([group, label]) => {
			const blocks = Object.values(E.blocks).filter((block) => block.group === group && !block.hidden);

			if (!blocks.length) {
				return;
			}

			body.append(h('h3', {}, label), h('div', {class: 'pb-tiles'}, blocks.map((block) => {
				const parent = target && target.parent ? find(target.parent) : null;
				const off = readonly || (block.once && Array.from(walk(doc.blocks)).some((found) => found.block.type === block.type)) || (parent && !fits(parent.block.type, block.type) && block.type !== 'section');

				return h('button', {type: 'button', class: 'pb-tile', title: block.help || block.name, disabled: !!off, data: {key: block.type}, on: {
					click: () => add(block.type),
					pointerdown: (event) => { if (event.pointerType !== 'touch') { startDrag(event, {type: block.type}); } }
				}}, svg(block.icon), block.name);
			})));
		});
	} else if (leftTab === 'designs') {
		body.append(
			h('h3', {}, t('design_sections')),
			h('div', {class: 'pb-designs'}, E.designs.sections.map((design) => designCard(design, () => addDesign(design), 240))),
			h('h3', {}, t('design_pages')),
			h('div', {class: 'pb-designs'}, E.designs.pages.map((design) => designCard(design, async () => {
				if (!doc.blocks.length || await ask(design.name, t('design_replace'), t('choose'))) {
					try {
						await useDesign(design.code);
					} catch (error) {
						toast('danger', t('error'));
					}
				}
			}, 360)))
		);
	} else {
		body.append(treeNode());
	}

	side.replaceChildren(tablist([['blocks', t('blocks')], ['designs', t('designs')], ['tree', t('layers')]], leftTab, (code) => { leftTab = code; left(); }), body);
	body.scrollTop = at;

	if (focus) {
		const again = body.querySelector('[data-key="' + focus + '"],[data-id="' + focus + '"]');

		if (again) {
			again.focus({preventScroll: true});
		}
	}

	tabs();
}

function tree() {
	if (leftTab === 'tree') {
		left();
	}
}

async function addDesign(design) {
	try {
		const result = await get(E.url.design + '&of=section&code=' + design.code);
		const section = normalize({blocks: result.blocks}).blocks[0];
		const where = place('section');

		// Everything in it but the heading is on the page already
		if (strip(section) && !Array.from(walk([section])).some((found) => found.block.type !== 'heading' && !def(found.block.type).container)) {
			toast('warning', t('design_once', design.name));

			return;
		}

		insert(section, null, where.parent === null ? where.index : doc.blocks.length, t('added', design.name));
	} catch (error) {
		toast('danger', t('error'));
	}
}

function treeNode() {
	const list = (blocks) => h('ul', {}, blocks.map((block) => h('li', {},
		h('button', {type: 'button', class: 'pb-row' + (block.set.hide || block.set.languages ? ' is-off' : ''), data: {id: block.id}, 'aria-current': String(block.id === selected), on: {
			click: () => { select(block.id, true); },
			pointerdown: (event) => { if (event.pointerType !== 'touch') { startDrag(event, {id: block.id}); } }
		}}, svg(def(block.type) ? def(block.type).icon : E.icons.own.puzzle), h('span', {}, name(block)), h('small', {}, summary(block))),
		(block.blocks || []).length ? list(block.blocks) : null
	)));

	const node = list(doc.blocks);

	node.className = 'pb-tree';

	return h('div', {}, doc.blocks.length ? node : h('div', {class: 'pb-hint'}, t('empty_page')));
}

/* ---------- The panel on the right: settings ---------- */

function right() {
	const side = byId('pb-right');
	const active = side.contains(document.activeElement) ? document.activeElement : null;
	const holderOf = active && active.closest('[data-path]');
	const focus = holderOf ? {path: holderOf.dataset.path, index: Array.from(holderOf.querySelectorAll('button,input,select,textarea,[contenteditable]')).indexOf(active), start: active.selectionStart, end: active.selectionEnd} : (active && active.dataset.key ? {key: active.dataset.key} : null);
	const old = side.querySelector('.pb-scroll');
	const at = old && old.dataset.of === selected + rightTab ? old.scrollTop : 0;
	const opened = Array.from(side.querySelectorAll('.pb-items>details')).filter((item) => item.open).map((item) => item.dataset.item);
	const body = h('div', {class: 'pb-scroll', data: {of: selected + rightTab}});
	const found = selected ? find(selected) : null;

	if (!found) {
		side.replaceChildren(h('div', {class: 'pb-head'}, icon('settings'), h('span', {}, t('page'))), body);
		pageSettings(body);
		tabs();

		return;
	}

	const block = found.block;
	const type = def(block.type);
	const up = parents(block.id);

	const actions = readonly ? null : h('div', {class: 'pb-actions', role: 'toolbar'},
		button('arrow-up', t('move_up'), () => move(-1), {disabled: !canMove(-1), data: {key: 'up'}}),
		button('arrow-down', t('move_down'), () => move(1), {disabled: !canMove(1), data: {key: 'down'}}),
		button('copy', t('duplicate'), duplicate, {disabled: !!(type && type.once), data: {key: 'duplicate'}}),
		button('clipboard-copy', t('copy'), copyBlock, {disabled: isPart(block.type), data: {key: 'copy'}}),
		button('clipboard-paste', t('paste'), pasteBlock, {disabled: !localStorage.getItem('fc_builder_clipboard'), data: {key: 'paste'}}),
		button('trash-2', t('delete'), remove, {disabled: !!needed(block), data: {key: 'delete'}})
	);

	const crumbs = h('nav', {class: 'pb-crumbs', 'aria-label': t('select_parent')}, h('button', {type: 'button', on: {click: () => select(null)}}, t('page')), up.map((item) => [icon('chevron-right'), h('button', {type: 'button', on: {click: () => select(item.id, true)}}, name(item))]));

	const list = [['content', t('tab_content')], ['look', t('tab_look')], ['show', t('tab_show')]].filter(([code]) => code === 'show' || (type && Object.values(type.fields).some((field) => (field.tab || 'content') === code)) || (type && (type.help || hasParts(block)) && code === 'content'));

	if (!list.some(([code]) => code === rightTab)) {
		rightTab = list[0][0];
	}

	side.replaceChildren(h('div', {class: 'pb-head'}, type ? svg(type.icon) : icon('puzzle'), h('span', {}, name(block))), crumbs, actions || '', tablist(list, rightTab, (code) => { rightTab = code; right(); }), body);

	if (rightTab === 'show') {
		showSettings(body, block);
	} else {
		if (type.help && rightTab === 'content') {
			body.append(h('div', {class: 'pb-hint'}, type.help));
		}

		if (hasParts(block) && rightTab === 'content') {
			body.append(partList(block));
		}

		fields(body, type.fields, block.props, '', (field) => (field.tab || 'content') === rightTab, block);

		if (block.type === 'content' && !readonly) {
			body.append(h('button', {type: 'button', class: 'btn btn-light w-100', on: {click: contentToText}}, t('content_blocks')));
		}

		if (block.type === 'module') {
			const module = E.modules.find((module) => module.code === block.props.code);

			if (module) {
				body.append(h('a', {href: module.edit, target: '_blank', rel: 'noopener', class: 'btn btn-light w-100'}, icon('external-link'), t('module_edit')));
			}
		}
	}

	if (readonly) {
		body.querySelectorAll('input,select,textarea,button').forEach((node) => { node.disabled = true; });
		body.querySelectorAll('[contenteditable]').forEach((node) => node.removeAttribute('contenteditable'));
	}

	side.querySelectorAll('.pb-items>details').forEach((item) => { item.open = item.open || opened.includes(item.dataset.item); });

	if (old && old.dataset.of === body.dataset.of) {
		body.scrollTop = at;
	}

	if (focus) {
		const holder = focus.key ? null : side.querySelector('[data-path="' + focus.path + '"]');
		const again = focus.key ? side.querySelector('[data-key="' + focus.key + '"]') : holder && (holder.querySelectorAll('button,input,select,textarea,[contenteditable]')[focus.index] || holder);

		if (again && again.focus) {
			again.focus({preventScroll: true});

			if (focus.start !== null && focus.start !== undefined && again.setSelectionRange) {
				try {
					again.setSelectionRange(focus.start, focus.end);
				} catch (error) {
					// Not a text field
				}
			}
		}
	}

	tabs();
}

function pageSettings(body) {
	const toggle = (key, label) => switcher(label, !!doc.settings[key], (value) => { change(() => { doc.settings[key] = value; }); reload(); });

	if (readonly) {
		body.append(h('div', {class: 'pb-hint'}, t(lost ? 'look_only' : 'read_only')));

		return;
	}

	body.append(h('div', {class: 'pb-hint'}, t('select')));

	if (page.kind === 'product') {
		body.append(
			h('div', {class: 'pb-field', data: {path: 'use'}}, h('div', {class: 'pb-label'}, t('use')), h('ul', {class: 'pb-used'}, E.used.usage.map((line) => h('li', {}, line))), h('button', {type: 'button', class: 'btn btn-light w-100', on: {click: () => useDialog()}}, t('use_change'))),
			h('div', {class: 'pb-field', data: {path: 'sample'}}, h('label', {for: 'pb-sample'}, t('sample')), E.product ? h('ul', {class: 'pb-chosen'}, row('product', E.product.product_id, [])) : null, searchBox('pb-sample', 'product', showWith, '&shown=' + E.product_store), h('div', {class: 'form-text'}, t('sample_help'))),
			toggle('breadcrumb', t('breadcrumb'))
		);
	} else if (page.kind !== 'home') {
		body.append(toggle('title', t('title')), toggle('breadcrumb', t('breadcrumb')));
	}

	body.append(toggle('columns', t('columns')));

	if (E.url.details) {
		body.append(h('a', {href: E.url.details, target: '_blank', rel: 'noopener', class: 'btn btn-light w-100 mb-2'}, icon('external-link'), t('details')));
	}

	body.append(h('button', {type: 'button', class: 'btn btn-light w-100', on: {click: () => start(false)}}, icon('layout-template'), t('start_again')));
}

// The page with another product: one without a picture, with many options, on sale
function showWith(id) {
	const address = new URL(location.href);

	E.product = {product_id: id, name: ((names.product || {})[id] || {name: ''}).name};

	address.searchParams.set('product_id', id);
	history.replaceState(null, '', address);

	right();
	reload();
}

// Which products have this page. An answer is true when it is saved.
async function useDialog(intro) {
	const state = copy(E.used);
	const body = h('div', {class: 'pb-uses'});

	const radio = (value) => h('label', {class: 'pb-check'}, h('input', {type: 'radio', name: 'use', value: value, class: 'form-check-input', checked: state.use === value, on: {change: () => { state.use = value; draw(); body.querySelector('input[value="' + value + '"]').focus(); }}}), t('use_' + value));

	const list = (type) => {
		const box = h('div', {class: 'pb-field'});

		(function fill() {
			box.replaceChildren(h('label', {for: 'pb-use-' + type}, t('use_' + type)), chosen('pb-use-' + type, {of: type, max: 500}, state[type], (value) => { state[type] = value; fill(); }), type === 'category' ? h('div', {class: 'form-text'}, t('use_category_help')) : '');
		})();

		return box;
	};

	const draw = () => body.replaceChildren(...[
		state.error ? h('div', {class: 'alert alert-danger', role: 'alert'}, state.error) : null,
		intro ? h('p', {class: 'mb-0'}, intro) : null,
		h('div', {class: 'pb-field'}, h('label', {for: 'pb-use-name'}, t('use_name')), h('input', {type: 'text', id: 'pb-use-name', class: 'form-control', maxlength: 64, value: state.name, on: {input: (event) => { state.name = event.target.value; }}}), h('div', {class: 'form-text'}, t('use_name_help'))),
		E.stores.length > 1 ? h('div', {class: 'pb-field'}, h('label', {for: 'pb-use-store'}, t('use_store')), h('select', {id: 'pb-use-store', class: 'form-select', on: {change: (event) => { state.store_id = Number(event.target.value); }}}, [{store_id: -1, name: t('use_stores')}].concat(E.stores).map((store) => h('option', {value: store.store_id, selected: store.store_id === state.store_id}, store.name)))) : null,
		h('div', {class: 'pb-field', role: 'radiogroup', 'aria-label': t('use')}, h('div', {class: 'pb-label'}, t('use')), radio('all'), radio('some'), radio('none')),
		state.use === 'some' ? [list('category'), list('product')] : null,
		page.status ? h('div', {class: 'form-text'}, t('use_live')) : null
	].flat().filter(Boolean));

	for (;;) {
		draw();

		if (!await dialog(t('use'), body, [{label: t('cancel')}, {label: t('use_save'), value: true, main: true}])) {
			return false;
		}

		try {
			const result = await post(E.url.use, {template_id: state.template_id, name: state.name, store_id: state.store_id, use: state.use, category: state.category.join(), product: state.product.join()});

			if (result.used) {
				const moved = result.used.store_id !== E.used.store_id;

				E.used = result.used;
				document.title = 'F-Commerce | ' + E.used.name;

				// Another store has other products, languages and colours
				if (moved && await settle()) {
					location.reload();

					return false;
				}

				toast('success', result.success);
				top();
				right();

				return E.used.use !== 'none';
			}

			state.error = Object.values(result.error || {})[0] || t('error');
		} catch (error) {
			state.error = t('error');
		}
	}
}

// The tabs of a block, to open, sort and add
const hasParts = (block) => !!def(block.type) && !!def(block.type).child && block.type !== 'columns';

function partList(block) {
	const part = def(block.type).child;
	const swap = (from, to) => change(() => block.blocks.splice(to, 0, block.blocks.splice(from, 1)[0]));

	return h('div', {class: 'pb-field', data: {path: 'parts'}}, block.blocks.length ? h('ul', {class: 'pb-chosen'}, block.blocks.map((item, i) => h('li', {}, h('button', {type: 'button', class: 'pb-open', on: {click: () => select(item.id, true)}}, summary(item) || name(item) + ' ' + (i + 1)),
		button('arrow-up', t('move_up'), () => swap(i, i - 1), {disabled: !i}),
		button('arrow-down', t('move_down'), () => swap(i, i + 1), {disabled: i === block.blocks.length - 1})
	))) : null, h('button', {type: 'button', class: 'btn btn-light btn-sm w-100', on: {click: () => insert(create(part), block.id, block.blocks.length)}}, icon('plus'), t('add') + ': ' + (def(part) ? def(part).name : '')));
}

function switcher(label, value, set, path) {
	return h('label', {class: 'pb-switch form-switch', data: path ? {path: path} : {}}, label, h('input', {type: 'checkbox', class: 'form-check-input', role: 'switch', checked: value, on: {change: (event) => set(event.target.checked)}}));
}

function showSettings(body, block) {
	const setList = (key, value, on, all) => change(() => {
		const list = new Set(block.set[key] || []);

		if (on) {
			list.add(value);
		} else {
			list.delete(value);
		}

		if (list.size && !(all && list.size === 0)) {
			block.set[key] = Array.from(list);
		} else {
			delete block.set[key];
		}
	});

	const check = (label, checked, set, path) => h('label', {class: 'pb-check', data: {path: path}}, h('input', {type: 'checkbox', class: 'form-check-input', checked: checked, on: {change: (event) => set(event.target.checked)}}), label);

	// Everybody has to be able to buy
	const stays = needed(block);
	const free = !stays || (block.set.hide || block.set.languages);

	if (stays) {
		body.append(h('div', {class: 'pb-hint'}, t('keep_seen', name(stays))));
	}

	if (free) {
		body.append(h('div', {class: 'pb-field', role: 'group', 'aria-label': t('hide_on')}, h('div', {class: 'pb-label'}, t('hide_on')), ['phone', 'tablet', 'desktop'].map((code) => check(t(code), (block.set.hide || []).includes(code), (on) => setList('hide', code, on), 'hide-' + code))));
	}

	if (free && E.languages.length > 1) {
		body.append(h('div', {class: 'pb-field', role: 'group', 'aria-label': t('only_languages')}, h('div', {class: 'pb-label'}, t('only_languages')), E.languages.map((language) => check(language.name, (block.set.languages || []).includes(language.code), (on) => setList('languages', language.code, on), 'language-' + language.code)), block.set.languages ? null : h('div', {class: 'form-text'}, t('all_languages'))));
	}

	const text = (key, label, help) => h('div', {class: 'pb-field', data: {path: 'set-' + key}}, h('label', {for: 'pb-set-' + key}, label), h('input', {type: 'text', id: 'pb-set-' + key, class: 'form-control', value: block.set[key] || '', maxlength: 100, spellcheck: 'false', on: {input: (event) => change(() => {
		if (event.target.value.trim()) {
			block.set[key] = event.target.value;
		} else {
			delete block.set[key];
		}
	}, {key: 'set-' + key + block.id, quiet: true}), change: sync}}), help ? h('div', {class: 'form-text'}, help) : null);

	body.append(text('anchor', t('anchor'), t('anchor_help')), text('class', t('class')));
}

async function contentToText() {
	const found = find(selected);

	try {
		const result = await get(E.url.content);
		const block = create('text');

		block.props.text = isObject(result.text) ? result.text : {};
		block.props.width = 'full';

		change(() => {
			found.list.splice(found.index, 1, block);
			selected = block.id;
		});

		if (result.less) {
			toast('warning', t('content_less'));
		}
	} catch (error) {
		toast('danger', t('error'));
	}
}

function applies(field, props) {
	return !field.if || Object.entries(field.if).every(([key, values]) => values.includes(props[key]));
}

let ids = 0;

function fields(body, list, props, path, filter, block) {
	Object.entries(list).forEach(([key, field]) => {
		if ((!filter || filter(field)) && applies(field, props)) {
			body.append(control(key, field, props, path + key, block));
		}
	});
}

function control(key, field, props, path, block) {
	const id = 'pb-f' + (++ids);
	const stepKey = path + block.id + lang;
	const set = (value, options) => change(() => { props[key] = value; }, options);

	const wrap = (label, node, extra) => h('div', {class: 'pb-field', data: {path: path}}, label, node, extra, field.help ? h('div', {class: 'form-text'}, field.help) : null);

	// The name of the product, its price and the like, in a text that many products have
	const withPlaces = (label, insertText) => (E.places || []).length && !readonly ? h('div', {class: 'pb-labels'}, label, h('select', {class: 'pb-places', title: t('insert_help'), 'aria-label': t('insert_help'), on: {change: (event) => {
		const code = event.target.value;

		event.target.value = '';
		insertText('{' + code + '}');
	}}}, h('option', {value: ''}, t('insert')), E.places.map((place) => h('option', {value: place.code}, place.name)))) : label;
	const label = (output) => h('label', {for: id}, field.label, field.translate && E.languages.length > 1 ? h('span', {class: 'pb-lang'}, languageName(lang)) : null, output || null);
	const title = () => h('div', {class: 'pb-label', id: id}, field.label);

	if (field.translate) {
		const value = isObject(props[key]) ? props[key][lang] || props[key]['*'] || '' : '';
		const other = value ? '' : pick(props[key], lang);
		const note = other ? h('div', {class: 'form-text'}, t('fallback', languageName(Object.keys(props[key]).find((code) => props[key][code] === other) || DEFAULT))) : null;

		const write = (text) => change(() => setText(props, key, text), {key: stepKey, quiet: true}) && typed();

		if (field.type === 'rich') {
			const box = rich(id, field, value, plain(other), write);
			const node = wrap(withPlaces(h('div', {class: 'pb-label', id: id}, field.label, E.languages.length > 1 ? h('span', {class: 'pb-lang'}, languageName(lang)) : null), box.pbInsert), box, note);

			node.pbSet = (text) => { box.pbEdit.innerHTML = tidy(text, field.inline); };

			return node;
		}

		const input = h(field.type === 'text' ? 'textarea' : 'input', {id: id, class: 'form-control', type: field.type === 'text' ? null : 'text', rows: field.type === 'text' ? field.rows || 3 : null, maxlength: field.type === 'text' ? 5000 : 1000, placeholder: other.slice(0, 200), value: value, on: {input: () => write(input.value)}});
		const node = wrap(withPlaces(label(), (text) => {
			input.setRangeText(text, input.selectionStart, input.selectionEnd, 'end');
			input.focus();
			write(input.value);
		}), input, note);

		node.pbSet = (text) => { input.value = text; };

		return node;
	}

	switch (field.type) {
		case 'toggle':
			return switcher(field.label, !!props[key], set, path);

		case 'number': {
			const unit = field.unit || '';
			const output = h('output', {}, props[key] + unit);

			return wrap(label(output), h('input', {type: 'range', id: id, class: 'form-range', min: field.min, max: field.max, step: field.step || 1, value: props[key], on: {input: (event) => { output.textContent = event.target.value + unit; change(() => { props[key] = Number(event.target.value); }, {key: stepKey, quiet: true}); sync(); }}}));
		}

		case 'select':
			return select_(id, key, field, props, path, wrap, label, title, block);

		case 'color':
			return wrap(title(), color(id, props[key], (value, options) => set(value, options), stepKey));

		case 'image':
			return wrap(title(), picture(props[key], (value) => set(value)));

		case 'focus':
			return props[field.of] ? wrap(title(), focusPoint(props[field.of], props[key], (value) => set(value))) : h('span', {hidden: true});

		case 'icon':
			return wrap(title(), icons(props[key], (value) => set(value)));

		case 'link':
			return wrap(h('label', {for: id}, field.label), link(id, props[key], (value, options) => change(() => { props[key] = value; }, options), stepKey));

		case 'ids':
			return wrap(h('label', {for: id}, field.label), chosen(id, field, props[key], (value) => set(value)));

		case 'module':
			return wrap(label(), h('select', {id: id, class: 'form-select', on: {change: (event) => set(event.target.value)}}, h('option', {value: ''}, t('module_none')), E.modules.map((module) => h('option', {value: module.code, selected: module.code === props[key]}, module.name)), props[key] && !E.modules.some((module) => module.code === props[key]) ? h('option', {value: props[key], selected: true}, props[key]) : null));

		case 'items':
			return wrap(title(), items(key, field, props, path, block));

		case 'order':
			return wrap(title(), sortable(id, field, props[key], (value) => set(value)));
	}

	return h('span', {hidden: true});
}

function typed() {
	sync();

	return true;
}

// Parts of a block in the order they are shown in, then those that are left out
function sortable(id, field, value, set) {
	const label = (code) => (field.options.find((option) => option[0] === code) || [code, code])[1];
	const swap = (from, to) => { const list = value.slice(); list.splice(to, 0, list.splice(from, 1)[0]); set(list); };
	const check = (code, on) => h('label', {class: 'pb-check'}, h('input', {type: 'checkbox', class: 'form-check-input', checked: on, disabled: on && (field.always || []).includes(code), on: {change: () => set(on ? value.filter((other) => other !== code) : value.concat(code))}}), label(code));

	return h('ul', {class: 'pb-chosen pb-order', 'aria-labelledby': id},
		value.map((code, i) => h('li', {}, check(code, true),
			button('arrow-up', t('move_up') + ': ' + label(code), () => swap(i, i - 1), {disabled: !i}),
			button('arrow-down', t('move_down') + ': ' + label(code), () => swap(i, i + 1), {disabled: i === value.length - 1})
		)),
		field.options.filter((option) => !value.includes(option[0])).map((option) => h('li', {class: 'is-off'}, check(option[0], false)))
	);
}

function select_(id, key, field, props, path, wrap, label, title, block) {
	const choose = (value) => change(() => {
		props[key] = value;

		// As many columns as the layout has. What was in the ones that go moves into the last one.
		if (field.show === 'columns' && block.blocks) {
			const total = value.split('-').length;

			while (block.blocks.length < total) {
				block.blocks.push(create('column'));
			}

			while (block.blocks.length > total) {
				const last = block.blocks.pop();

				block.blocks[total - 1].blocks.push(...last.blocks);
			}
		}
	});

	const radios = (className, draw) => {
		const box = h('div', {class: 'pb-choice ' + className, role: 'radiogroup', 'aria-labelledby': id, on: {keydown: (event) => {
			const by = {ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1}[event.key];

			if (by) {
				const values = field.options.map((option) => option[0]);

				event.preventDefault();
				event.stopPropagation();
				choose(values[(values.indexOf(props[key]) + by + values.length) % values.length]);

				const now = byId('pb-right').querySelector('[data-path="' + path + '"] [aria-checked=true]');

				if (now) {
					now.focus();
				}
			}
		}}}, field.options.map((option) => h('button', {type: 'button', role: 'radio', 'aria-checked': String(option[0] === props[key]), 'aria-label': option[1], title: option[1], tabindex: option[0] === props[key] ? 0 : -1, on: {click: () => choose(option[0])}}, draw(option))));

		return wrap(title(), box);
	};

	if (field.show === 'columns') {
		return radios('pb-layouts', (option) => option[0].split('-').map((part) => h('i', {style: 'flex:' + part})));
	}

	if (field.show === 'align') {
		return radios('', (option) => option[0] === 'auto' ? h('span', {}, option[1]) : icon('align-' + option[0]));
	}

	if (field.options.length <= 4 && field.options.reduce((total, option) => total + option[1].length + 3, 0) <= 34) {
		return radios('', (option) => option[1]);
	}

	return wrap(label(), h('select', {id: id, class: 'form-select', on: {change: (event) => choose(event.target.value)}}, field.options.map((option) => h('option', {value: option[0], selected: option[0] === props[key]}, option[1]))));
}

function rich(id, field, value, placeholder, write) {
	const kind = field.inline ? 'inline' : 'rich';
	const edit = h('div', {contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': id, data: {placeholder: placeholder}, on: {
		input: () => { const html = tidy(edit.innerHTML, field.inline); write(plain(html) === '' ? '' : html); },
		paste: (event) => paste(event, document, kind),
		keydown: (event) => {
			if (event.key === 'Enter' && field.inline) {
				event.preventDefault();
				document.execCommand('insertLineBreak');
			}
		}
	}});

	// Only elements of the list in tidy() get here
	edit.innerHTML = tidy(value, field.inline);

	const box = h('div', {class: 'pb-rich' + (field.inline ? ' is-inline' : '')}, h('div', {role: 'toolbar'}, richButtons(() => document, kind, (on, range) => {
		if (!on) {
			edit.focus();

			const selection = getSelection();

			selection.removeAllRanges();
			selection.addRange(range);
		}
	})), edit);

	box.pbEdit = edit;

	// The place of the cursor, for what is chosen from a list next to it
	let last = null;

	['keyup', 'mouseup', 'blur'].forEach((name) => edit.addEventListener(name, () => {
		const selection = getSelection();

		if (selection.rangeCount && edit.contains(selection.anchorNode)) {
			last = selection.getRangeAt(0).cloneRange();
		}
	}));

	box.pbInsert = (text) => {
		const selection = getSelection();
		const range = last && edit.contains(last.startContainer) ? last : document.createRange();

		if (range !== last) {
			range.selectNodeContents(edit);
			range.collapse(false);
		}

		edit.focus();
		selection.removeAllRanges();
		selection.addRange(range);
		document.execCommand('insertText', false, text);
	};

	return box;
}

function color(id, value, set, stepKey) {
	const swatch = (code) => h('button', {type: 'button', class: 'pb-swatch' + (code ? '' : ' is-none'), role: 'radio', style: code ? '--c:var(--shop-' + code + ',var(--' + code + '))' : null, title: t('color_' + (code || 'none')), 'aria-label': t('color_' + (code || 'none')), 'aria-checked': String(value === code), on: {click: () => set(code)}});
	const own = value.startsWith('#');

	return h('div', {class: 'pb-swatches', role: 'radiogroup', 'aria-labelledby': id}, swatch(''), E.colors.map(swatch), h('span', {class: 'pb-swatch is-own', title: t('color_own'), style: own ? '--c:' + value : null, 'aria-checked': String(own)}, h('input', {type: 'color', 'aria-label': t('color_own'), value: own ? (value.length === 4 ? '#' + value[1] + value[1] + value[2] + value[2] + value[3] + value[3] : value) : '#2563eb', on: {input: (event) => { event.target.parentNode.style.setProperty('--c', event.target.value); set(event.target.value, {key: stepKey, quiet: true}); sync(); }, change: right}})));
}

function picture(value, set) {
	const choose = () => {
		const input = byId('pb-file');

		input.value = '';
		$('#modal-image').remove();

		$.get(E.url.files + '&target=' + encodeURIComponent('#pb-file') + '&thumb=' + encodeURIComponent('#pb-file-thumb'), (html) => {
			$('body').append(html);

			// Not everybody may use the file manager
			if (!$('#modal-image').length) {
				toast('danger', t('files_none'));

				return;
			}

			$('#modal-image').one('hidden.bs.modal', () => {
				if (input.value) {
					set(input.value);
				}
			}).modal('show');
		}, 'html');
	};

	return h('div', {class: 'pb-picture'}, h('button', {type: 'button', on: {click: choose}}, value ? h('img', {src: E.url.image + value.split('/').map(encodeURIComponent).join('/'), alt: value}) : h('span', {}, t('choose_image'))), value ? h('div', {class: 'd-flex gap-2'}, h('button', {type: 'button', class: 'btn btn-light btn-sm', on: {click: choose}}, t('choose')), h('button', {type: 'button', class: 'btn btn-light btn-sm', on: {click: () => set('')}}, t('remove'))) : null);
}

function focusPoint(image, value, set) {
	const [x, y] = (value || '50 50').split(' ').map(Number);
	const dot = h('i', {style: 'left:' + x + '%;top:' + y + '%'});
	const at = (event) => {
		const box = area.getBoundingClientRect();
		const side = (value) => Math.max(0, Math.min(100, Math.round(value)));

		return [side((event.clientX - box.left) / box.width * 100), side((event.clientY - box.top) / box.height * 100)];
	};
	const show = ([x, y]) => { dot.style.left = x + '%'; dot.style.top = y + '%'; };

	const area = h('button', {type: 'button', class: 'pb-focus p-0 border-0', style: 'justify-self:start', 'aria-label': t('image') + ': ' + x + '% ' + y + '%', on: {
		pointerdown: (event) => { area.setPointerCapture(event.pointerId); show(at(event)); },
		pointermove: (event) => { if (area.hasPointerCapture(event.pointerId)) { show(at(event)); } },
		pointerup: (event) => set(at(event).join(' ')),
		keydown: (event) => {
			const by = {ArrowLeft: [-5, 0], ArrowRight: [5, 0], ArrowUp: [0, -5], ArrowDown: [0, 5]}[event.key];

			if (by) {
				event.preventDefault();
				event.stopPropagation();
				set(Math.max(0, Math.min(100, x + by[0])) + ' ' + Math.max(0, Math.min(100, y + by[1])));
			}
		}
	}}, h('img', {src: E.url.image + image.split('/').map(encodeURIComponent).join('/'), alt: '', style: 'width:auto;max-width:100%'}), dot);

	return area;
}

function icons(value, set) {
	const one = (code) => h('button', {type: 'button', class: 'pb-icon', title: code || t('icon_none'), 'aria-label': code || t('icon_none'), 'aria-pressed': String(value === code), on: {click: () => set(code)}}, code ? icon(code) : icon('x'));

	return h('details', {}, h('summary', {class: 'btn btn-light btn-sm'}, value ? icon(value) : null, value ? t('choose') : t('icon_none')), h('div', {class: 'pb-icons mt-2'}, one(''), Object.keys(E.icons.shop).map(one)));
}

const names = {};
let waiting = [];

function found(type, id, row) {
	const known = (names[type] = names[type] || {})[id];

	if (known) {
		row(known);

		return;
	}

	waiting.push([type, id, row]);

	if (known === undefined) {
		names[type][id] = null;
		clearTimeout(found.timer);

		found.timer = setTimeout(async () => {
			for (const kind of Object.keys(names)) {
				const missing = Object.keys(names[kind]).filter((id) => names[kind][id] === null);

				// The shop answers for a hundred at a time
				for (let i = 0; i < missing.length; i += 100) {
					const result = await get(E.url.lookup + '&type=' + kind + '&ids=' + missing.slice(i, i + 100).join(',')).catch(() => ({}));

					(result.items || []).forEach((item) => { names[kind][item.id] = item; });
				}

				missing.forEach((id) => { names[kind][id] = names[kind][id] || {id: id, name: '#' + id, more: '', image: ''}; });
			}

			const rows = waiting;

			waiting = [];
			rows.forEach((item) => found(...item));
		}, 30);
	}
}

function searchBox(id, type, chosenOne, more) {
	let timer = 0;
	let at = -1;

	const list = h('ul', {class: 'pb-found', role: 'listbox', id: id + '-list', 'aria-label': t('search'), hidden: true});

	const show = (on) => {
		list.hidden = !on;
		input.setAttribute('aria-expanded', String(on));

		if (!on) {
			input.removeAttribute('aria-activedescendant');
		}
	};

	const look = () => {
		clearTimeout(timer);

		timer = setTimeout(async () => {
			const result = await get(E.url.lookup + '&type=' + type + (more || '') + '&name=' + encodeURIComponent(input.value.trim())).catch(() => ({items: []}));

			at = -1;
			list.replaceChildren(...(result.items || []).map((item, i) => h('li', {role: 'none'}, h('button', {type: 'button', id: id + '-option-' + i, role: 'option', 'aria-selected': 'false', tabindex: -1, on: {mousedown: (event) => event.preventDefault(), click: () => { (names[type] = names[type] || {})[item.id] = item; show(false); chosenOne(item.id); }}}, item.image ? h('img', {src: item.image, alt: ''}) : null, h('span', {}, item.name, item.more ? h('small', {}, item.more) : null)))));

			if (!list.children.length) {
				list.append(h('li', {role: 'option', 'aria-disabled': 'true', 'aria-selected': 'false'}, t('no_results')));
			}

			input.removeAttribute('aria-activedescendant');
			show(document.activeElement === input);
		}, 180);
	};

	const input = h('input', {type: 'text', id: id, class: 'form-control', role: 'combobox', autocomplete: 'off', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': id + '-list', placeholder: t('search'), on: {
		focus: look,
		input: look,
		blur: () => show(false),
		keydown: (event) => {
			const buttons = Array.from(list.querySelectorAll('button'));

			if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && buttons.length) {
				event.preventDefault();
				at = (at + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
				buttons.forEach((item, i) => item.setAttribute('aria-selected', String(i === at)));
				input.setAttribute('aria-activedescendant', buttons[at].id);
				buttons[at].scrollIntoView({block: 'nearest'});
			} else if (event.key === 'Enter' && buttons.length) {
				event.preventDefault();
				buttons[Math.max(0, at)].click();
			} else if (event.key === 'Escape' && !list.hidden) {
				event.stopPropagation();
				show(false);
			}
		}
	}});

	return h('div', {class: 'pb-search'}, input, list);
}

function row(type, id, buttons) {
	const node = h('li', {}, h('span', {}, '…'), buttons);

	found(type, id, (item) => node.replaceChildren(item.image ? h('img', {src: item.image, alt: ''}) : '', h('span', {title: item.more ? item.more + ' > ' + item.name : item.name}, item.name), ...buttons));

	return node;
}

function chosen(id, field, value, set) {
	const at = (from, to) => { const list = value.slice(); list.splice(to, 0, list.splice(from, 1)[0]); set(list); };

	const rows = value.length ? h('ul', {class: 'pb-chosen'}, value.map((item, i) => row(field.of, item, [
		value.length > 1 ? button('arrow-up', t('move_up'), () => at(i, i - 1), {disabled: !i}) : '',
		value.length > 1 ? button('arrow-down', t('move_down'), () => at(i, i + 1), {disabled: i === value.length - 1}) : '',
		button('x', t('remove'), () => set(value.filter((other) => other !== item)))
	]))) : null;

	return h('div', {}, rows, value.length < field.max || field.max === 1 ? searchBox(id, field.of, (item) => set(field.max === 1 ? [item] : (value.includes(item) ? value : value.concat(item)))) : null);
}

function link(id, value, set, stepKey) {
	const kinds = ['', 'product', 'category', 'manufacturer', 'information', 'article', 'url', 'home', 'special', 'brands', 'blog', 'contact', 'account', 'cart'];
	const now = value.kind || value.open || '';
	const box = h('div', {class: 'd-grid gap-2'}, h('select', {id: id, class: 'form-select', on: {change: (event) => {
		const kind = event.target.value;

		// A kind alone is no link yet when it needs to know which one
		set({kind: ['url', 'product', 'category', 'manufacturer', 'information', 'article'].includes(kind) ? '' : kind, open: kind, id: 0, url: '', blank: value.blank});
	}}}, kinds.map((kind) => h('option', {value: kind, selected: kind === now}, t('link_' + (kind || 'none'))))));

	if (now === 'url') {
		box.append(h('input', {type: 'text', class: 'form-control', value: value.url, placeholder: t('link_example'), 'aria-label': t('link_url'), spellcheck: 'false', on: {input: (event) => {
			let url = event.target.value.trim();

			if (/^www\./i.test(url)) {
				url = 'https://' + url;
			}

			change(() => Object.assign(value, {kind: url ? 'url' : '', open: 'url', url: url}), {key: stepKey, quiet: true});
			sync();
		}}}));
	} else if (['product', 'category', 'manufacturer', 'information', 'article'].includes(now)) {
		if (value.id) {
			box.append(h('ul', {class: 'pb-chosen mb-0'}, row(now, value.id, [button('x', t('remove'), () => set({kind: '', open: now, id: 0, url: '', blank: value.blank}))])));
		} else {
			box.append(searchBox(id + 's', now, (item) => set({kind: now, id: item, url: '', blank: value.blank})));
		}
	}

	if (now) {
		box.append(h('label', {class: 'pb-check mb-0'}, h('input', {type: 'checkbox', class: 'form-check-input', checked: !!value.blank, on: {change: (event) => set(Object.assign({}, value, {blank: event.target.checked}))}}), t('link_blank')));
	}

	return box;
}

function items(key, field, props, path, block) {
	const list = props[key];
	const swap = (from, to) => change(() => list.splice(to, 0, list.splice(from, 1)[0]));
	const quiet = (action) => (event) => { event.preventDefault(); event.stopPropagation(); action(); };

	const rows = h('div', {class: 'pb-items'}, list.map((item, i) => {
		const body = h('div', {});
		const label = field.title ? plain(pick(item[field.title], lang)).slice(0, 60) : '';

		fields(body, field.fields, item, path + '.' + i + '.', null, block);

		return h('details', {data: {item: path + i}, open: list.length === 1}, h('summary', {}, h('span', {}, label || t('entry') + ' ' + (i + 1)),
			readonly ? null : [
				button('arrow-up', t('move_up'), quiet(() => swap(i, i - 1)), {disabled: !i}),
				button('arrow-down', t('move_down'), quiet(() => swap(i, i + 1)), {disabled: i === list.length - 1}),
				button('copy', t('duplicate'), quiet(() => change(() => list.splice(i + 1, 0, copy(item)))), {disabled: list.length >= field.max}),
				button('trash-2', t('delete'), quiet(() => change(() => list.splice(i, 1))))
			]), body);
	}));

	return h('div', {}, rows, readonly || list.length >= field.max ? null : h('button', {type: 'button', class: 'btn btn-light btn-sm w-100', on: {click: () => {
		change(() => list.push(defaults(field.fields)));

		const last = byId('pb-right').querySelector('[data-item="' + path + (list.length - 1) + '"]');

		if (last) {
			last.open = true;
			last.scrollIntoView({block: 'nearest'});
		}
	}}}, icon('plus'), t('add')));
}

/* ---------- Small screens ---------- */

function panel(which) {
	document.body.dataset.panel = which && isSmall() ? which : '';
	tabs();
}

function tabs() {
	const open = document.body.dataset.panel;
	const one = (which, iconName, label, tab) => h('button', {type: 'button', 'aria-pressed': String(open === which && (!tab || (tab === 'tree') === (leftTab === 'tree'))), on: {click: () => {
		const same = open === which && (!tab || (tab === 'tree') === (leftTab === 'tree'));

		if (tab && !same) {
			leftTab = tab;
			left();
		}

		panel(same ? null : which);
	}}}, icon(iconName), label);

	byId('pb-tabs').replaceChildren(one('left', 'plus', t('blocks'), 'blocks'), one('left', 'layers', t('layers'), 'tree'), one('right', 'sliders-horizontal', t('settings')));
}

/* ---------- Keyboard ---------- */

function keys(event) {
	const node = event.target;
	const typing = (inline && inline.el.contains(node)) || (node.closest && node.closest('input:not([type=checkbox]):not([type=radio]):not([type=range]),textarea,select,[contenteditable]'));
	const key = event.key.toLowerCase();
	const command = event.ctrlKey || event.metaKey;

	if (document.querySelector('dialog[open]') || document.querySelector('.modal.show')) {
		return;
	}

	if (command && key === 's') {
		event.preventDefault();
		dirty = dirty || saveState === 'error';
		save();
	} else if (event.key === 'Escape') {
		if (inline) {
			stopInline();
			frame.contentWindow.focus();
		} else if (document.body.dataset.panel) {
			panel(null);
		} else if (target) {
			target = null;
			left();
			outline();
		} else if (selected && !typing) {
			const found = find(selected);

			select(found.parent ? found.parent.id : null, true);
		}
	} else if (typing) {
		return;
	} else if (command && key === 'z') {
		event.preventDefault();
		event.shiftKey ? redo() : undo();
	} else if (command && key === 'y') {
		event.preventDefault();
		redo();
	} else if (command && key === 'c' && selected && String(getSelection()) === '' && String(inner().getSelection()) === '') {
		copyBlock();
	} else if (command && key === 'v') {
		pasteBlock();
	} else if (command && key === 'd') {
		event.preventDefault();
		duplicate();
	} else if ((event.key === 'Delete' || event.key === 'Backspace') && selected) {
		event.preventDefault();
		remove();
	} else if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown') && selected) {
		event.preventDefault();
		move(event.key === 'ArrowUp' ? -1 : 1);
	} else if ((event.key === 'ArrowUp' || event.key === 'ArrowDown') && !event.altKey && !command && (node === document.body || node.ownerDocument !== document || (node.closest && node.closest('.pb-tree')))) {
		const all = Array.from(walk(doc.blocks)).map((found) => found.block.id);
		const next = all[Math.max(0, Math.min(all.length - 1, all.indexOf(selected) + (event.key === 'ArrowUp' ? -1 : 1)))];

		if (next) {
			event.preventDefault();
			select(next, true);
			say(name(find(next).block));

			const row = byId('pb-left').querySelector('[data-id="' + next + '"]');

			if (row && node.closest && node.closest('.pb-tree')) {
				row.focus();
			}
		}
	}
}

/* ---------- Start ---------- */

document.addEventListener('keydown', keys);
addEventListener('resize', size);
new ResizeObserver(size).observe(stage);

addEventListener('beforeunload', (event) => {
	if (dirty && !readonly && !out) {
		save();
		event.preventDefault();
	}
});

addEventListener('pagehide', () => {
	if (E.user.modify && !out) {
		navigator.sendBeacon(E.url.unlock, new URLSearchParams({token: token}));
	}
});

document.addEventListener('visibilitychange', () => {
	if (document.hidden && dirty) {
		save();
	}
});

(async function() {
	// What an earlier window could not save, the newest first
	let backup = null;
	let from = '';

	Object.keys(localStorage).filter((key) => key.startsWith(backupStart)).forEach((key) => {
		try {
			const item = JSON.parse(localStorage.getItem(key));

			if (Date.now() - item.date > 30 * 86400000) {
				localStorage.removeItem(key);
			} else if (!backup || item.date > backup.date) {
				backup = item;
				from = key;
			}
		} catch (error) {
			localStorage.removeItem(key);
		}
	});

	refresh();
	size();

	// This window lost its login while it had the page, so it could not give the page back
	if (backup && backup.token && E.user.modify) {
		await post(E.url.unlock, {token: backup.token}).catch(() => {});
	}

	const who = await lock(false);

	if (who) {
		// Somebody else is at work, or the same person in another window
		const text = who === E.user.name ? t('lock_you') : t('lock', who);

		byId('pb-notice').hidden = true;
		readonly = true;
		lost = true;
		refresh();

		if (await dialog(t('page'), [h('p', {}, h('strong', {}, text)), h('p', {class: 'mb-0'}, t('lock_help'))], [{label: t('lock_look')}, {label: t('lock_take'), value: true, main: true}])) {
			await lock(true);
			readonly = false;
			lost = false;
			refresh();
		} else {
			notice(text, [{label: t('reload'), action: () => location.reload()}]);
		}
	}

	if (!readonly) {
		setInterval(() => { if (!readonly && !out) { lock(false); } }, 30000);
	}

	shown = JSON.stringify(doc);
	reload();

	if (page.broken) {
		toast('danger', t('broken'));
	}

	if (!readonly && backup && backup.doc && JSON.stringify(backup.doc) !== JSON.stringify(doc)) {
		if (await dialog(t('unsaved_yes'), h('p', {class: 'mb-0'}, t('unsaved', new Date(backup.date).toLocaleString(document.documentElement.lang || undefined))), [{label: t('unsaved_no'), value: false}, {label: t('unsaved_yes'), value: true, main: true}])) {
			replace(normalize(backup.doc));
		}

		localStorage.removeItem(from);
	} else if (!readonly) {
		// The server got it after all
		if (from) {
			localStorage.removeItem(from);
		}

		if (page.new) {
			start(true);
		}
	}
})();
})();
