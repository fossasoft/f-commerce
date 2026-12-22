// Builds the shared stylesheet. Run: node design/build.mjs
// No packages needed. Output goes to admin, catalog and install.
import {readFileSync as read, writeFileSync as write, mkdirSync, copyFileSync, existsSync, readdirSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '../upload');
const breaks = [['', 0], ['sm', 576], ['md', 768], ['lg', 992], ['xl', 1200], ['xxl', 1400]];
const widths = {sm: 540, md: 720, lg: 960, xl: 1200, xxl: 1280};
const spaces = [0, .25, .5, 1, 1.5, 3];
const pct = n => +(n / 12 * 100).toFixed(6) + '%';
const media = (min, css) => min ? `@media(min-width:${min}px){${css}}\n` : css + '\n';

let grid = '.container,.container-fluid{width:100%;margin-inline:auto;padding-inline:1rem}\n.row{--bs-gutter-x:1.5rem;display:flex;flex-wrap:wrap;margin-inline:calc(var(--bs-gutter-x)*-.5)}\n.row>*{flex-shrink:0;width:100%;max-width:100%;padding-inline:calc(var(--bs-gutter-x)*.5)}\n.g-0{--bs-gutter-x:0}.g-2{--bs-gutter-x:.5rem;row-gap:.5rem}.g-3{--bs-gutter-x:1rem;row-gap:1rem}\n';
let util = '';

for (const [name, min] of breaks) {
	const i = name ? '-' + name : '';
	let g = '';
	if (widths[name]) g += `.container{max-width:${widths[name]}px}`;
	g += `.col${i}{flex:1 0 0%;min-width:0}.col${i}-auto{flex:0 0 auto;width:auto}.row-cols${i}-auto>*{flex:0 0 auto;width:auto}`;
	for (let n = 1; n <= 6; n++) g += `.row-cols${i}-${n}>*{flex:0 0 auto;width:${+(100 / n).toFixed(6)}%}`;
	for (let n = 1; n <= 12; n++) g += `.col${i}-${n}{flex:0 0 auto;width:${pct(n)}}`;
	for (let n = name ? 0 : 1; n <= 11; n++) g += `.offset${i}-${n}{margin-inline-start:${n ? pct(n) : 0}}`;
	grid += media(min, g);

	let u = '';
	for (const d of ['none', 'inline', 'inline-block', 'block', 'grid', 'flex', 'inline-flex', 'table', 'table-row', 'table-cell']) u += `.d${i}-${d}{display:${d}!important}`;
	for (const [k, v] of [['start', 'flex-start'], ['center', 'center'], ['end', 'flex-end'], ['between', 'space-between'], ['around', 'space-around']]) u += `.justify-content${i}-${k}{justify-content:${v}!important}`;
	for (const [k, v] of [['start', 'flex-start'], ['center', 'center'], ['end', 'flex-end'], ['stretch', 'stretch']]) u += `.align-items${i}-${k}{align-items:${v}!important}`;
	for (const v of ['row', 'column', 'wrap', 'nowrap']) u += `.flex${i}-${v}{flex-${v === 'row' || v === 'column' ? 'direction' : 'wrap'}:${v}!important}`;
	for (const k of ['start', 'center', 'end']) u += `.text${i}-${k}{text-align:${k}!important}`;
	u += `.float${i}-start{float:inline-start!important}.float${i}-end{float:inline-end!important}.float${i}-none{float:none!important}`;
	u += `.order${i}-first{order:-1!important}.order${i}-last{order:6!important}`;
	for (let n = 0; n <= 5; n++) u += `.order${i}-${n}{order:${n}!important}`;
	for (const [p, prop] of [['m', 'margin'], ['p', 'padding']]) {
		const sides = {'': [prop], t: [prop + '-block-start'], b: [prop + '-block-end'], s: [prop + '-inline-start'], e: [prop + '-inline-end'], x: [prop + '-inline'], y: [prop + '-block']};
		for (const s in sides) {
			spaces.forEach((v, n) => u += `.${p}${s}${i}-${n}{${sides[s]}:${v ? v + 'rem' : 0}!important}`);
			if (p === 'm') u += `.m${s}${i}-auto{${sides[s]}:auto!important}`;
		}
	}
	spaces.forEach((v, n) => u += `.gap${i}-${n}{gap:${v ? v + 'rem' : 0}!important}`);
	util += media(min, u);
}

const tones = {primary: 'primary', secondary: 'secondary', success: 'success', danger: 'destructive', warning: 'warning', info: 'info', light: 'muted', dark: 'primary', body: 'background', white: 'background'};
for (const t in tones) {
	util += `.bg-${t}{background-color:var(--${tones[t]})!important}`;
	if (['success', 'danger', 'warning', 'info'].includes(t)) util += `.badge.bg-${t}{background-color:color-mix(in srgb,var(--${tones[t]}) 14%,transparent)!important;color:var(--${tones[t]})!important}.text-bg-${t}{background-color:var(--${tones[t]})!important;color:var(--${tones[t]}-foreground)!important}`;
	if (['primary', 'dark', 'secondary'].includes(t)) util += `.badge.bg-${t},.text-bg-${t}{background-color:var(--${tones[t]})!important;color:var(--${tones[t]}-foreground)!important}`;
}
util += `
.text-primary,.text-dark,.text-body{color:var(--foreground)!important}.text-secondary,.text-muted{color:var(--muted-foreground)!important}.text-success{color:var(--success)!important}.text-danger{color:var(--destructive)!important}.text-warning{color:var(--warning)!important}.text-info{color:var(--info)!important}.text-white,.text-light{color:#fff!important}
.text-nowrap{white-space:nowrap!important}.text-break{overflow-wrap:break-word!important}.text-truncate{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.text-uppercase{text-transform:uppercase!important}.text-decoration-none{text-decoration:none!important}
.fw-bold,.fw-semibold{font-weight:600!important}.fw-normal{font-weight:400!important}.fs-5{font-size:1.125rem!important}.fs-4{font-size:1.25rem!important}
.border{border:1px solid var(--border)!important}.border-0{border:0!important}.border-top{border-top:1px solid var(--border)!important}.border-bottom{border-bottom:1px solid var(--border)!important}
.rounded{border-radius:var(--radius-md)!important}.rounded-0{border-radius:0!important}.rounded-circle{border-radius:50%!important}.rounded-start{border-start-end-radius:0!important;border-end-end-radius:0!important}.rounded-end{border-start-start-radius:0!important;border-end-start-radius:0!important}
.w-25{width:25%!important}.w-50{width:50%!important}.w-75{width:75%!important}.w-100{width:100%!important}.w-auto{width:auto!important}.h-100{height:100%!important}
.opacity-50{opacity:.5!important}.opacity-75{opacity:.75!important}.overflow-auto{overflow:auto!important}.overflow-scroll{overflow:auto!important}.overflow-hidden{overflow:hidden!important}
.position-relative{position:relative!important}.position-absolute{position:absolute!important}.flex-grow-1{flex-grow:1!important}.flex-shrink-0{flex-shrink:0!important}.flex-fill{flex:1 1 auto!important}
.align-top{vertical-align:top!important}.align-middle{vertical-align:middle!important}.align-text-top{vertical-align:text-top!important}.shadow{box-shadow:var(--shadow-md)!important}.shadow-sm{box-shadow:var(--shadow-sm)!important}.clearfix::after{content:"";display:block;clear:both}
@media(min-width:992px){.navbar-expand-lg{flex-wrap:nowrap}.navbar-expand-lg .navbar-nav{flex-direction:row}.navbar-expand-lg .navbar-collapse{display:flex!important;flex-basis:auto}}
.navbar-collapse{flex-basis:100%;flex-grow:1}
`;

const icons = existsSync(join(here, 'icons.css')) ? read(join(here, 'icons.css'), 'utf8') : '';
const head = '/* f-commerce design system. Generated by design/build.mjs, do not edit here. */\n';
const css = head + read(join(here, 'tokens.css'), 'utf8') + read(join(here, 'components.css'), 'utf8').replace('/* Button */', () => grid + '\n/* Button */') + icons + util;
const admin = ['admin.css', 'admin-extensions.css']
	.map(file => join(here, file))
	.filter(file => existsSync(file))
	.map(file => read(file, 'utf8'))
	.join('\n');

for (const area of ['admin', 'catalog', 'install']) {
	const out = join(root, area, 'view/stylesheet');
	mkdirSync(join(out, 'fonts'), {recursive: true});
	write(join(out, 'shadcn.css'), area === 'admin' ? css + '\n' + admin : css);
	for (const f of readdirSync(join(here, 'fonts'))) copyFileSync(join(here, 'fonts', f), join(out, 'fonts', f));
}
console.log(`shadcn.css ${(css.length / 1024).toFixed(0)} KB`);
