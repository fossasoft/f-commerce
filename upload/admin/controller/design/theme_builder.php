<?php
namespace Fcommerce\Admin\Controller\Design;
use Fcommerce\System\Library\ThemeBuilder as Builder;
/**
 * Class ThemeBuilder
 *
 * Design > Theme Builder: colours, corners, font, width, dark mode and custom CSS
 * for each store, with a live preview of the shop.
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class ThemeBuilder extends \Fcommerce\System\Engine\Controller {
	/**
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/theme_builder');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('design/theme_builder', $token)]
		];

		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$data['stores'] = [['store_id' => 0, 'name' => $this->config->get('config_name'), 'url' => HTTP_CATALOG]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name'], 'url' => $store['url']];
		}

		$url = HTTP_CATALOG;

		foreach ($data['stores'] as $store) {
			if ($store['store_id'] == $store_id) {
				$url = $store['url'];
			}
		}

		$data['store_id'] = $store_id;

		$setting = $this->model_setting_setting->getSetting('theme_builder', $store_id);

		$theme = Builder::clean($setting['theme_builder_data'] ?? null);

		$data['theme_json'] = json_encode($theme, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
		$data['presets_json'] = json_encode(Builder::presets(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
		$data['defaults_json'] = json_encode(Builder::defaults(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

		$data['presets'] = array_keys(Builder::presets());
		$data['colors'] = Builder::COLORS;
		$data['fonts'] = array_keys(Builder::FONTS);
		$data['font_stacks'] = Builder::FONTS;
		$data['modes'] = Builder::MODES;

		// Pages to preview: home, a category, a product and the cart
		$pages = [['name' => $this->language->get('text_page_home'), 'url' => $url]];

		$category = $this->db->query("SELECT `c`.`category_id` FROM `" . DB_PREFIX . "category` `c` LEFT JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `c`.`category_id`) WHERE `c`.`status` = '1' AND `c`.`parent_id` = '0' AND `c2s`.`store_id` = '" . (int)$store_id . "' ORDER BY `c`.`sort_order` LIMIT 1")->row;

		if ($category) {
			$pages[] = ['name' => $this->language->get('text_page_category'), 'url' => $url . 'index.php?route=product/category&path=' . $category['category_id']];
		}

		$product = $this->db->query("SELECT `p`.`product_id` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id`) WHERE `p`.`status` = '1' AND `p2s`.`store_id` = '" . (int)$store_id . "' ORDER BY `p`.`product_id` LIMIT 1")->row;

		if ($product) {
			$pages[] = ['name' => $this->language->get('text_page_product'), 'url' => $url . 'index.php?route=product/product&product_id=' . $product['product_id']];
		}

		$pages[] = ['name' => $this->language->get('text_page_cart'), 'url' => $url . 'index.php?route=checkout/cart'];

		$data['pages'] = $pages;

		$data['save'] = $this->url->link('design/theme_builder.save', $token . '&store_id=' . $store_id);
		$data['preview'] = $this->url->link('design/theme_builder.preview', $token);
		$data['action'] = $this->url->link('design/theme_builder', $token);

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme_builder', $data));
	}

	/**
	 * The CSS for the settings sent, for the live preview
	 *
	 * @return void
	 */
	public function preview(): void {
		$json = [];

		if ($this->user->hasPermission('access', 'design/theme_builder')) {
			$theme = json_decode(html_entity_decode((string)($this->request->post['theme'] ?? ''), ENT_QUOTES, 'UTF-8'), true);

			$json['css'] = Builder::css($theme);
			$json['mode'] = Builder::clean($theme)['mode'];
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/theme_builder');

		$json = [];

		if (!$this->user->hasPermission('modify', 'design/theme_builder')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$theme = json_decode(html_entity_decode((string)($this->request->post['theme'] ?? ''), ENT_QUOTES, 'UTF-8'), true);

		if (!$json && !is_array($theme)) {
			$json['error'] = $this->language->get('error_theme');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('theme_builder', ['theme_builder_data' => Builder::clean($theme)], (int)($this->request->get['store_id'] ?? 0));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
