<?php
namespace Fcommerce\Catalog\Controller\Common;

use Fcommerce\System\Library\Storefront;

/**
 * Class Header
 *
 * Can be called from $this->load->controller('common/header');
 *
 * @package Fcommerce\Catalog\Controller\Common
 */
class Header extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		// Analytics
		$data['analytics'] = [];

		// Nothing is counted in a preview of the Page Builder
		$preview = (bool)$this->config->get('builder_preview');

		// A yes to one kind of cookies is enough to be on the page. Each extension waits for its own.
		$consent = !$preview && array_filter(Storefront::COOKIES, fn (string $kind): bool => Storefront::consent($this->config, $this->request, $kind) !== false);

		// What happened on this page, for fc.onTrack() in common.js
		if ($consent && $this->document->getEvents()) {
			$data['analytics'][] = '<script type="application/json" id="fc-events">' . json_encode($this->document->getEvents(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
		}

		if ($consent) {
			// Extension
			$this->load->model('setting/extension');

			$analytics = $this->model_setting_extension->getExtensionsByType('analytics');

			foreach ($analytics as $analytic) {
				$kind = Storefront::kind($this->config, $analytic['code']);
				$answer = Storefront::consent($this->config, $this->request, $kind);

				if ($this->config->get('analytics_' . $analytic['code'] . '_status') && $answer !== false) {
					$output = $this->load->controller('extension/' . $analytic['extension'] . '/analytics/' . $analytic['code'], $this->config->get('analytics_' . $analytic['code'] . '_status'));

					// Waits in the page until the visitor accepts cookies
					$data['analytics'][] = is_string($output) ? Storefront::afterConsent($output, $answer, $kind) : '';
				}
			}
		}

		// Design > Custom Code
		if ($this->config->get('custom_code_status') && !$preview) {
			$code = html_entity_decode((string)$this->config->get('custom_code_head'), ENT_QUOTES, 'UTF-8');

			$data['analytics'][] = Storefront::customCode($code, (int)$this->config->get('custom_code_head_consent'), $this->config, $this->request);
		}

		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');

		$data['seo'] = $this->load->controller('common/seo');

		$data['title'] = $this->document->getTitle() ?: $this->config->get('config_name');

		// Marketing > SEO: the shop's name after the page's title
		if ($this->config->get('seo_title_suffix') && !str_contains($data['title'], (string)$this->config->get('config_name'))) {
			$data['title'] .= ' ' . $this->config->get('seo_title_separator') . ' ' . $this->config->get('config_name');
		}

		$data['base'] = $this->config->get('config_url');
		$data['description'] = $this->document->getDescription();
		$data['keywords'] = $this->document->getKeywords();

		// Hard coding css, so they can be replaced via the event's system.
		$data['bootstrap'] = fc_asset('catalog/view/stylesheet/shadcn.css', DIR_FCOMMERCE);
		$data['icons'] = fc_asset('catalog/view/stylesheet/fonts/fontawesome/css/all.min.css', DIR_FCOMMERCE);
		$data['stylesheet'] = fc_asset('catalog/view/stylesheet/stylesheet.css', DIR_FCOMMERCE);

		// Design > Theme Builder: colours, corners, font and custom CSS for this store
		$theme = $this->config->get('theme_builder_data');
		$theme = \Fcommerce\System\Library\ThemeBuilder::clean($theme);

		$data['theme_css'] = \Fcommerce\System\Library\ThemeBuilder::isDefault($theme) ? '' : \Fcommerce\System\Library\ThemeBuilder::css($theme);
		$data['theme_mode'] = $theme['mode'] == 'dark' ? 'dark' : '';

		// The store theme's own stylesheet and script, loaded after the default ones
		$assets = \Fcommerce\Catalog\Controller\Event\Theme::assets($this->registry);

		$data['theme_stylesheet'] = $assets['stylesheet'];
		$data['theme_script'] = $assets['script'];

		// Hard coding scripts, so they can be replaced via the event's system.
		$data['common'] = fc_asset('catalog/view/javascript/common.js', DIR_FCOMMERCE);
		$data['jquery'] = fc_asset('catalog/view/javascript/jquery/jquery-3.7.1.min.js', DIR_FCOMMERCE);

		$data['links'] = $this->document->getLinks();
		$data['styles'] = array_map(static fn (array $file): array => ['href' => fc_asset($file['href'], DIR_FCOMMERCE)] + $file, $this->document->getStyles());
		$data['scripts'] = array_map(static fn (array $file): array => ['href' => fc_asset($file['href'], DIR_FCOMMERCE)] + $file, $this->document->getScripts('header'));

		$data['name'] = $this->config->get('config_name');

		// Fav icon
		if (is_file(DIR_IMAGE . $this->config->get('config_icon'))) {
			$data['icon'] = $this->config->get('config_url') . 'image/' . $this->config->get('config_icon');
		} else {
			$data['icon'] = '';
		}

		if (is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$data['logo'] = $this->config->get('config_url') . 'image/' . $this->config->get('config_logo');
		} else {
			$data['logo'] = '';
		}

		$this->load->language('common/header');

		// Wishlist
		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');

			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), $this->model_account_wishlist->getTotalWishlist($this->customer->getId()));
		} else {
			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), (isset($this->session->data['wishlist']) ? count($this->session->data['wishlist']) : 0));
		}

		$data['home'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));
		$data['wishlist'] = !$this->feature->on('wishlist', 'header') ? '' : $this->url->link('account/wishlist', 'language=' . $this->config->get('config_language') . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''));
		$data['logged'] = $this->customer->isLogged();

		if (!$this->customer->isLogged()) {
			$data['register'] = $this->url->link('account/register', 'language=' . $this->config->get('config_language'));
			$data['login'] = $this->url->link('account/login', 'language=' . $this->config->get('config_language'));
		} else {
			$data['account'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);
			$data['order'] = $this->url->link('account/order', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);
			$data['transaction'] = $this->url->link('account/transaction', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);
			$data['download'] = $this->url->link('account/download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);
			$data['logout'] = $this->url->link('account/logout', 'language=' . $this->config->get('config_language'));
		}

		$data['shopping_cart'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'));
		$data['checkout'] = $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'));
		$data['contact'] = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
		$data['telephone'] = $this->config->get('config_telephone');

		$data['language'] = $this->load->controller('common/language');
		$data['currency'] = $this->load->controller('common/currency');
		$data['search'] = $this->load->controller('common/search');
		$data['cart'] = $this->load->controller('common/cart');
		$data['menu'] = $this->load->controller('common/menu');

		return $this->load->view('common/header', $data);
	}
}
