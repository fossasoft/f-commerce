<?php
namespace Fcommerce\Catalog\Controller\Product;

use Fcommerce\System\Library\StockAlert;

/** One-time availability requests, including guest visitors. */
class Stock extends \Fcommerce\System\Engine\Controller {
	public function index(int $product_id = 0): string {
		if (!$this->feature->on('back_stock') || !(new StockAlert($this->registry))->soldOut($product_id)) {
			return '';
		}

		$this->load->language('product/stock');

		return $this->load->view('product/stock', ['action' => $this->url->link('product/stock.save', 'language=' . $this->config->get('config_language')), 'product_id' => $product_id]);
	}

	public function save(): void {
		$this->load->language('product/stock');
		$post = $this->request->post;
		$email = is_string($post['email'] ?? null) ? strtolower(trim($post['email'])) : '';
		$id = (int)($post['product_id'] ?? 0);
		$this->load->model('catalog/product');
		$json = ['error' => $this->language->get('error_stock_wait')];

		if ($this->feature->on('back_stock') && empty($post['website']) && strlen($email) <= 128 && filter_var($email, FILTER_VALIDATE_EMAIL) && fc_rate_limit($this->cache, 'stock.' . fc_get_ip(), 10, 3600) && fc_rate_limit($this->cache, 'stock.mail.' . hash('sha256', $email), 10, 3600) && $this->model_catalog_product->getProduct($id) && (new StockAlert($this->registry))->soldOut($id)) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "stock_wait` SET product_id = $id, store_id = " . (int)$this->config->get('config_store_id') . ", language_id = " . (int)$this->config->get('config_language_id') . ", email = '" . $this->db->escape($email) . "', token = '" . bin2hex(random_bytes(32)) . "', date_added = NOW()");
			$json = ['success' => $this->language->get('text_stock_saved')];
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function stop(): void {
		$token = $this->request->get['token'] ?? '';
		$signature = $this->request->get['signature'] ?? '';

		if (is_string($token) && is_string($signature) && preg_match('/^[a-f0-9]{64}$/D', $token) && hash_equals((new StockAlert($this->registry))->signature($token), $signature)) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "stock_wait` WHERE token = '$token'");
		}

		$this->response->redirect($this->url->link('common/home'));
	}
}
