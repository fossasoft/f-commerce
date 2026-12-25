// The icons of the Page Builder, from Lucide. Run: node design/builder-icons.mjs <path to lucide-static>
// The first list is what a shop can choose from, the second is for the builder's own buttons.
import {readFileSync, writeFileSync, existsSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const src = process.argv[2];

const shop = `truck package package-check gift undo-2 repeat shield-check lock badge-check award credit-card banknote wallet percent tag tags
star heart smile thumbs-up sparkles zap flame gem crown leaf sprout recycle sun moon snowflake droplets cloud clock timer calendar map-pin store house building-2
phone smartphone mail message-circle headphones circle-question-mark info search eye camera image music book-open graduation-cap pencil scissors ruler shirt watch glasses footprints
baby dog cat paw-print bike car plane ship globe users user handshake hand-heart wrench hammer settings paintbrush palette coffee utensils wine cake apple pizza stethoscope pill dumbbell
gamepad-2 laptop monitor plug battery-charging wifi lightbulb rocket target trending-up chart-column check circle-check arrow-right shopping-cart shopping-bag`.split(/\s+/);

const own = `panel-top columns-2 rectangle-vertical square move-vertical minus heading text list quote mouse-pointer-click layout-grid messages-square folder-tree badge puzzle file-text layers layout-template
redo-2 tablet eye-off history trash-2 copy clipboard-paste clipboard-copy arrow-up arrow-down arrow-left grip-vertical plus x chevron-down chevron-right chevron-up link bold italic list-ordered languages calendar-clock
external-link ellipsis triangle-alert panel-left sliders-horizontal align-left align-center align-right circle-minus circle-plus unlink remove-formatting images app-window list-collapse clipboard-list braces`.split(/\s+/);

const php = (names) => names.map((name) => {
	const file = join(src, 'icons', name + '.svg');

	if (!existsSync(file)) {
		throw new Error('No icon ' + name);
	}

	const body = readFileSync(file, 'utf8').replace(/<!--[\s\S]*?-->/g, '').replace(/^[\s\S]*?<svg[^>]*>/, '').replace('</svg>', '').replace(/\s*\n\s*/g, '').replace(/ \/>/g, '/>');

	return `\t\t'${name}' => '${body}'`;
}).join(",\n");

writeFileSync(join(here, '../upload/system/library/builder/icons.php'), `<?php
namespace Fcommerce\\System\\Library\\Builder;
/**
 * Class Icons
 *
 * The icons of the Page Builder. Made by design/builder-icons.mjs, do not edit here.
 * Lucide, ISC licence, https://lucide.dev
 *
 * @package Fcommerce\\System\\Library\\Builder
 */
class Icons {
	/**
	 * What a shop can choose from
	 */
	public const SHOP = [
${php(shop)}
	];

	/**
	 * The builder's own buttons
	 */
	public const OWN = [
${php(own)}
	];

	/**
	 * Svg
	 *
	 * @param string $name
	 *
	 * @return string the drawing, or nothing when there is no such icon
	 */
	public static function svg(string $name): string {
		$body = self::SHOP[$name] ?? self::OWN[$name] ?? '';

		return $body === '' ? '' : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
	}
}
`);
console.log(shop.length + own.length, 'icons');
