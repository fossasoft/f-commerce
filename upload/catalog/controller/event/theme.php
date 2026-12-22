<?php
namespace Fcommerce\Catalog\Controller\Event;
/**
 * Class Theme
 *
 * Picks the template a page is drawn with:
 * 1. a template edited in Design > Theme Editor, for this store;
 * 2. the store theme's own copy, extension/<package>/catalog/view/theme/<theme>/template/<route>.twig;
 * 3. the default template.
 *
 * @package Fcommerce\Catalog\Controller\Event
 */
class Theme extends \Fcommerce\System\Engine\Controller {
	/**
	 * The active theme's template folder, '' for none, null before it is looked up
	 *
	 * @var string|null
	 */
	private static ?string $folder = null;

	/**
	 * Index
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param string            $code
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args, string &$code): void {
		// If there is a theme override, we should get it
		$this->load->model('design/theme');

		$theme_info = $this->model_design_theme->getTheme($route);

		if ($theme_info) {
			$code = html_entity_decode($theme_info['code'], ENT_QUOTES, 'UTF-8');

			return;
		}

		$folder = self::folder($this->registry);

		if ($folder && !$code && is_file($folder . $route . '.twig')) {
			$route = 'fctheme/' . $route;
		}
	}

	/**
	 * The active theme's folder, extension/<package>/catalog/view/theme/<theme>/, or '' for the default look
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 *
	 * @return string the template folder
	 */
	public static function folder(\Fcommerce\System\Engine\Registry $registry): string {
		if (self::$folder !== null) {
			return self::$folder;
		}

		self::$folder = '';

		$theme = (string)$registry->get('config')->get('config_theme');

		if ($theme === '' || $theme === 'basic' || !preg_match('/^[a-z0-9_]+$/', $theme)) {
			return '';
		}

		$registry->get('load')->model('setting/extension');

		$extension_info = $registry->get('model_setting_extension')->getExtensionByCode('theme', $theme);

		if ($extension_info && is_dir(DIR_EXTENSION . $extension_info['extension'] . '/catalog/view/theme/' . $theme . '/template/')) {
			self::$folder = DIR_EXTENSION . $extension_info['extension'] . '/catalog/view/theme/' . $theme . '/template/';

			$registry->get('template')->addPath('fctheme', self::$folder);
		}

		return self::$folder;
	}

	/**
	 * The active theme's stylesheet and script, as web paths
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 *
	 * @return array{stylesheet: string, script: string}
	 */
	public static function assets(\Fcommerce\System\Engine\Registry $registry): array {
		$assets = ['stylesheet' => '', 'script' => ''];

		$theme = (string)$registry->get('config')->get('config_theme');

		if ($theme === '' || $theme === 'basic' || !preg_match('/^[a-z0-9_]+$/', $theme)) {
			return $assets;
		}

		$registry->get('load')->model('setting/extension');

		$extension_info = $registry->get('model_setting_extension')->getExtensionByCode('theme', $theme);

		if (!$extension_info) {
			return $assets;
		}

		$path = 'extension/' . $extension_info['extension'] . '/catalog/view/theme/' . $theme . '/';

		if (is_file(DIR_FCOMMERCE . $path . 'stylesheet/theme.css')) {
			$assets['stylesheet'] = $path . 'stylesheet/theme.css?v=' . filemtime(DIR_FCOMMERCE . $path . 'stylesheet/theme.css');
		}

		if (is_file(DIR_FCOMMERCE . $path . 'javascript/theme.js')) {
			$assets['script'] = $path . 'javascript/theme.js?v=' . filemtime(DIR_FCOMMERCE . $path . 'javascript/theme.js');
		}

		return $assets;
	}
}
