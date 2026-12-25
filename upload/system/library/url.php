<?php
/**
 * @package   f-commerce
 *
 * @author    Daniel Kerr
 * @copyright Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license   https://opensource.org/licenses/GPL-3.0
 * @author    Daniel Kerr
 *
 */
namespace Fcommerce\System\Library;
/**
 * Class URL
 */
class Url {
	/**
	 * @var string
	 */
	private string $url;
	/**
	 * @var array<int, object>
	 */
	private array $rewrite = [];
	/**
	 * @var ?Feature
	 */
	private ?Feature $feature = null;

	/**
	 * Constructor
	 *
	 * @param string $url
	 */
	public function __construct(string $url) {
		$this->url = $url;
	}

	/**
	 * Add Rewrite
	 *
	 * Add a rewrite method to the URL system
	 *
	 * @param \Fcommerce\System\Engine\Controller $rewrite
	 *
	 * @return void
	 */
	public function addRewrite(object $rewrite): void {
		if (is_callable([$rewrite, 'rewrite'])) {
			$this->rewrite[] = $rewrite;
		}
	}

	/**
	 * Set Feature
	 *
	 * Pages of features that are switched off get no address
	 *
	 * @param Feature $feature
	 *
	 * @return void
	 */
	public function setFeature(Feature $feature): void {
		$this->feature = $feature;
	}

	/**
	 * Link
	 *
	 * Generates a URL
	 *
	 * @param string                      $route
	 * @param array<string, mixed>|string $args
	 * @param bool                        $js
	 *
	 * @return string empty for a page of a feature that is switched off
	 */
	public function link(string $route, $args = '', bool $js = false): string {
		if ($this->feature && $this->feature->blocks($route)) {
			return '';
		}

		$url = $this->url . 'index.php?route=' . $route;

		if ($args) {
			if (is_array($args)) {
				$url .= '&' . http_build_query($args);
			} else {
				$url .= '&' . trim($args, '&');
			}
		}

		foreach ($this->rewrite as $rewrite) {
			$url = $rewrite->rewrite($url);
		}

		// See https://stackoverflow.com/questions/78729429/403-forbidden-when-url-contains-get-with-encoded-question-mark-unsafeallow3f
		// https://github.com/fcommerce/fcommerce/issues/14202
		$url = str_replace('%3F', '?', $url);

		if (!$js) {
			return str_replace('&', '&amp;', $url);
		} else {
			return $url;
		}
	}
}
