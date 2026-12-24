// Draws Font Awesome class names with Lucide icons. Run: node design/icons.mjs <path to lucide-static>
import {readFileSync, writeFileSync, existsSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const src = process.argv[2];
const map = {
	'pencil pen edit pen-to-square': 'pencil', 'circle-exclamation exclamation-circle': 'circle-alert', 'reply arrow-left': 'arrow-left', 'trash-can trash': 'trash-2',
	'filter': 'list-filter', 'filter-circle-xmark': 'filter-x', 'minus-circle circle-minus': 'circle-minus', 'check-circle circle-check check-circle-circle': 'circle-check',
	'list': 'list', 'save floppy-disk': 'save', 'plus-circle circle-plus': 'circle-plus', 'plus': 'plus', 'minus': 'minus', 'check': 'check', 'info-circle circle-info': 'info',
	'upload': 'upload', 'download cloud-arrow-down': 'download', 'cog gear cogs gears': 'settings', 'star': 'star', 'circle-xmark times-circle': 'circle-x', 'xmark times': 'x',
	'rotate sync refresh redo rotate-right': 'refresh-cw', 'chart-bar': 'chart-column', 'caret-down angle-down chevron-down': 'chevron-down', 'caret-up angle-up chevron-up': 'chevron-up',
	'chevron-right angle-right': 'chevron-right', 'chevron-left angle-left': 'chevron-left', 'triangle-exclamation': 'triangle-alert', 'eraser': 'eraser', 'unlock': 'lock-open', 'lock': 'lock',
	'eye': 'eye', 'envelope': 'mail', 'mail-bulk': 'mails', 'truck': 'truck', 'credit-card': 'credit-card', 'bell': 'bell', 'arrow-right-arrow-left exchange-alt': 'arrow-left-right',
	'user': 'user', 'user-circle circle-user': 'circle-user', 'users': 'users', 'user-plus': 'user-plus', 'thumbs-up': 'thumbs-up', 'thumbs-down': 'thumbs-down',
	'shopping-cart cart-shopping': 'shopping-cart', 'puzzle-piece': 'puzzle', 'table-list': 'rows-3', 'table-cells': 'grid-2x2', 'folder': 'folder', 'folder-open': 'folder-open',
	'circle-notch spinner': 'loader-circle', 'key': 'key-round', 'heart': 'heart', 'copy': 'copy', 'bars': 'menu', 'share-alt share': 'share-2', 'print': 'printer', 'location-dot': 'map-pin',
	'level-up-alt': 'corner-left-up', 'expire': 'timer-off', 'comments': 'messages-square', 'comment': 'message-square', 'circle-right': 'circle-arrow-right', 'calendar': 'calendar', 'ban': 'ban',
	'tag': 'tag', 'tags': 'tags', 'sign-out right-from-bracket': 'log-out', 'search magnifying-glass': 'search', 'receipt': 'receipt', 'question-circle circle-question': 'circle-question-mark',
	'play': 'play', 'phone': 'phone', 'newspaper': 'newspaper', 'home house': 'house', 'gauge': 'layout-dashboard', 'globe': 'globe', 'file-csv file-excel': 'file-spreadsheet', 'flag': 'flag', 'list-check': 'list-checks', 'file': 'file', 'desktop': 'palette',
	'paper-plane': 'send', 'terminal': 'terminal', 'arrows-rotate': 'refresh-cw', 'shield-halved': 'shield-check', 'box-archive': 'archive', 'clock-rotate-left': 'history',
	'circle': 'circle', 'circle-arrow-up': 'circle-arrow-up', 'file-export': 'file-output', 'file-import': 'file-input', 'rotate-left': 'rotate-ccw', 'tablet-screen-button': 'tablet',
	'mobile-screen-button': 'smartphone', 'arrow-up-right-from-square': 'external-link', 'display': 'monitor', 'database': 'database',
	'clock': 'clock', 'arrow-down-short-wide': 'arrow-down-wide-narrow', 'sun': 'sun', 'moon': 'moon', 'store': 'store', 'link': 'link', 'image': 'image',
	'grip-vertical': 'grip-vertical', 'weight-hanging': 'weight', 'box-open': 'package-open', 'box': 'package', 'ticket': 'ticket', 'gift': 'gift', 'wallet': 'wallet', 'money-bill': 'banknote', 'coins': 'coins', 'percent': 'percent'
};
const names = [];
let css = '';
for (const [fa, lucide] of Object.entries(map)) {
	const file = join(src, 'icons', lucide + '.svg');
	if (!existsSync(file)) { console.error('missing', lucide); continue; }
	const body = readFileSync(file, 'utf8').replace(/<!--[\s\S]*?-->/g, '').replace(/^[\s\S]*?<svg[^>]*>/, '').replace('</svg>', '').replace(/\s*\n\s*/g, '').replace(/"/g, "'").replace(/ \/>/g, '/>').replace(/</g, '%3C').replace(/>/g, '%3E').replace(/#/g, '%23');
	const list = fa.split(' ');
	names.push(...list);
	css += `${list.map(n => '.fa-' + n).join()}{--icon:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E${body}%3C/svg%3E")}\n`;
}
const sel = `:is(.fa-solid,.fa-regular,.fas,.far,.fa):is(${names.map(n => '.fa-' + n).join()})`;
css = `\n/* Icons: Lucide, ISC licence, https://lucide.dev */\n${css}${sel}::before{content:"";display:inline-block;width:1.125em;height:1.125em;vertical-align:-.2em;background:currentColor;mask:var(--icon) center/contain no-repeat;-webkit-mask:var(--icon) center/contain no-repeat}\n.fa-solid.fa-star.fa-star::before{background:currentColor;mask-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z'/%3E%3C/svg%3E")}\n.fa-solid,.fa-regular,.fas,.far,.fa{display:inline-block;width:var(--fa-width,1.25em);font-style:normal;line-height:1;text-align:center}\n.fa-stack{position:relative;display:inline-block;width:2.5em;height:2em;line-height:2em;vertical-align:middle}.fa-stack-1x{--fa-width:100%;position:absolute;inset:0;line-height:inherit;text-align:center}\n.btn>i:only-child{margin:0 -.25rem}\n`;
writeFileSync(join(here, 'icons.css'), css);
console.log(names.length, 'names,', (css.length / 1024).toFixed(0), 'KB');
