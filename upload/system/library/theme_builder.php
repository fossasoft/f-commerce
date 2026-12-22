<?php
namespace Fcommerce\System\Library;
/**
 * Class ThemeBuilder
 *
 * Turns the settings of Design > Theme Builder into CSS variables for the shop.
 * The admin preview and the shop both use css(), so what you see is what you get.
 *
 * @package Fcommerce\System\Library
 */
class ThemeBuilder {
	/**
	 * Colours that can be set, per palette
	 */
	public const COLORS = ['primary', 'primary-foreground', 'background', 'foreground', 'card', 'muted', 'muted-foreground', 'accent', 'border', 'destructive', 'success'];

	/**
	 * Fonts that need no download: the shop never loads fonts from other sites
	 */
	public const FONTS = [
		'inter'   => 'Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
		'system'  => 'ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
		'humanist'=> '"Seravek","Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",source-sans-pro,sans-serif',
		'serif'   => '"Iowan Old Style","Palatino Linotype","URW Palladio L",P052,Georgia,serif',
		'rounded' => 'ui-rounded,"Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT",Calibri,sans-serif',
		'mono'    => 'ui-monospace,"Cascadia Code","Source Code Pro",Menlo,Consolas,"DejaVu Sans Mono",monospace'
	];

	public const MODES = ['light', 'dark', 'auto'];

	/**
	 * Ready made looks. Each has a light and a dark palette.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function presets(): array {
		$neutral = [
			'light' => ['primary' => '#171717', 'primary-foreground' => '#fafafa', 'background' => '#ffffff', 'foreground' => '#0a0a0a', 'card' => '#ffffff', 'muted' => '#f5f5f5', 'muted-foreground' => '#6b6b6b', 'accent' => '#f5f5f5', 'border' => '#e5e5e5', 'destructive' => '#dc2626', 'success' => '#15803d'],
			'dark'  => ['primary' => '#e5e5e5', 'primary-foreground' => '#171717', 'background' => '#0a0a0a', 'foreground' => '#fafafa', 'card' => '#171717', 'muted' => '#262626', 'muted-foreground' => '#a3a3a3', 'accent' => '#262626', 'border' => '#2b2b2b', 'destructive' => '#f87171', 'success' => '#4ade80']
		];

		$tint = function (string $primary, string $light_tint, string $dark_primary, string $dark_tint, string $dark_background) use ($neutral): array {
			return [
				'light' => ['primary' => $primary, 'primary-foreground' => '#ffffff', 'accent' => $light_tint] + $neutral['light'],
				'dark'  => ['primary' => $dark_primary, 'primary-foreground' => '#0a0a0a', 'accent' => $dark_tint, 'background' => $dark_background, 'card' => $dark_tint] + $neutral['dark']
			];
		};

		return [
			'neutral' => ['radius' => .625, 'font' => 'inter'] + $neutral,
			'ocean'   => ['radius' => .75, 'font' => 'inter'] + $tint('#1d4ed8', '#eff6ff', '#60a5fa', '#172036', '#0b1120'),
			'forest'  => ['radius' => .5, 'font' => 'humanist'] + $tint('#15803d', '#f0fdf4', '#4ade80', '#14231a', '#0a120d'),
			'sunset'  => ['radius' => 1, 'font' => 'rounded'] + $tint('#c2410c', '#fff7ed', '#fb923c', '#2a1a10', '#140c07'),
			'rose'    => ['radius' => 1.25, 'font' => 'inter'] + $tint('#be123c', '#fff1f2', '#fb7185', '#2a1219', '#13080b'),
			'violet'  => ['radius' => .75, 'font' => 'system'] + $tint('#6d28d9', '#f5f3ff', '#a78bfa', '#1e1633', '#0d0a17'),
			'classic' => ['radius' => .125, 'font' => 'serif'] + $tint('#7c2d12', '#faf5ef', '#e0a96d', '#24190f', '#120d08'),
			'mono'    => ['radius' => 0, 'font' => 'mono'] + $neutral
		];
	}

	/**
	 * The settings a new shop starts with: the look shadcn.css already has
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$neutral = self::presets()['neutral'];

		return [
			'preset'    => 'neutral',
			'light'     => $neutral['light'],
			'dark'      => $neutral['dark'],
			'mode'      => 'light',
			'radius'    => .625,
			'font'      => 'inter',
			'text_size' => 14,
			'container' => 1280,
			'css'       => ''
		];
	}

	/**
	 * Keep only known keys and safe values
	 *
	 * @return array<string, mixed>
	 */
	public static function clean(mixed $data): array {
		$clean = self::defaults();

		if (!is_array($data)) {
			return $clean;
		}

		if (isset($data['preset']) && (isset(self::presets()[$data['preset']]) || $data['preset'] === 'custom')) {
			$clean['preset'] = $data['preset'];
		}

		foreach (['light', 'dark'] as $palette) {
			foreach (self::COLORS as $color) {
				$value = strtolower(trim((string)($data[$palette][$color] ?? '')));

				if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value)) {
					$clean[$palette][$color] = $value;
				}
			}
		}

		if (in_array($data['mode'] ?? '', self::MODES, true)) {
			$clean['mode'] = $data['mode'];
		}

		if (isset(self::FONTS[$data['font'] ?? ''])) {
			$clean['font'] = $data['font'];
		}

		if (isset($data['radius']) && is_numeric($data['radius'])) {
			$clean['radius'] = max(0, min(2, round((float)$data['radius'], 3)));
		}

		if (isset($data['text_size']) && is_numeric($data['text_size'])) {
			$clean['text_size'] = max(12, min(20, (int)$data['text_size']));
		}

		if (isset($data['container']) && is_numeric($data['container'])) {
			$clean['container'] = max(960, min(1920, (int)$data['container']));
		}

		// Custom CSS. css() escapes "</" when it prints it, so it cannot close its style element.
		$clean['css'] = mb_substr((string)($data['css'] ?? ''), 0, 20000);

		return $clean;
	}

	/**
	 * The CSS for the shop
	 */
	public static function css(mixed $data): string {
		$data = self::clean($data);

		$radius = $data['radius'];

		$root = '--radius:' . $radius . 'rem;--radius-md:' . max(0, $radius - .125) . 'rem;--radius-sm:' . max(0, $radius - .25) . 'rem;--font-sans:' . self::FONTS[$data['font']] . ';';

		$css = ':root{' . $root . '}' . "\n";

		$light = self::palette($data['light']);
		$dark = 'color-scheme:dark;' . self::palette($data['dark']);

		if ($data['mode'] == 'dark') {
			$css .= ':root,[data-bs-theme]{color-scheme:dark;' . self::palette($data['dark']) . '}' . "\n";
		} else {
			$css .= ':root{' . $light . '}' . "\n";
			$css .= '[data-bs-theme=dark]{' . $dark . '}' . "\n";

			if ($data['mode'] == 'auto') {
				$css .= '@media(prefers-color-scheme:dark){:root{' . $dark . '}}' . "\n";
			}
		}

		if ($data['text_size'] != 14) {
			$css .= 'body{font-size:' . ($data['text_size'] / 16) . 'rem}' . "\n";
		}

		if ($data['container'] != 1280) {
			$css .= '@media(min-width:1400px){.container{max-width:' . $data['container'] . 'px}}' . "\n";
		}

		if (trim($data['css']) !== '') {
			$css .= "/* Custom CSS */\n" . trim($data['css']) . "\n";
		}

		// "<\/" means the same in CSS but cannot end the style element. "<!--" cannot start an HTML comment trick either.
		return str_replace(['</', '<!--'], ['<\\/', '<\\!--'], $css);
	}

	/**
	 * Is this the look shadcn.css has anyway? Then nothing needs printing.
	 */
	public static function isDefault(mixed $data): bool {
		return self::clean($data) == self::defaults();
	}

	/**
	 * CSS variables for one palette. Colours that cannot be set follow from the ones that can.
	 */
	private static function palette(array $c): string {
		$vars = [
			'background'           => $c['background'],
			'foreground'           => $c['foreground'],
			'card'                 => $c['card'],
			'card-foreground'      => $c['foreground'],
			'popover'              => $c['card'],
			'popover-foreground'   => $c['foreground'],
			'primary'              => $c['primary'],
			'primary-foreground'   => $c['primary-foreground'],
			'secondary'            => $c['muted'],
			'secondary-foreground' => $c['foreground'],
			'muted'                => $c['muted'],
			'muted-foreground'     => $c['muted-foreground'],
			'accent'               => $c['accent'],
			'accent-foreground'    => $c['foreground'],
			'destructive'          => $c['destructive'],
			'success'              => $c['success'],
			'border'               => $c['border'],
			'input'                => 'color-mix(in srgb,' . $c['border'] . ' 85%,' . $c['foreground'] . ')',
			'ring'                 => 'color-mix(in srgb,' . $c['primary'] . ' 55%,transparent)'
		];

		$css = '';

		foreach ($vars as $name => $value) {
			$css .= '--' . $name . ':' . $value . ';';
		}

		return $css;
	}
}
