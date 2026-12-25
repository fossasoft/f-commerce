<?php
namespace Fcommerce\Catalog\Controller\Information;
/**
 * Class Recall
 *
 * Products that are called back, and safety warnings: a page for all, and one for each with the form that EU law gives
 *
 * @package Fcommerce\Catalog\Controller\Information
 */
class Recall extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('information/recall');

		$this->document->setTitle($this->language->get('heading_title'));

		$library = new \Fcommerce\System\Library\Recall($this->registry);

		$data['breadcrumbs'] = $this->breadcrumbs();
		$data['notices'] = [];

		foreach (array_keys($library->open()) as $recall_id) {
			$recall = $library->get($recall_id, (int)$this->config->get('config_language_id'));

			if ($recall) {
				$data['notices'][] = ['href' => $this->link($recall_id)] + $this->notice($library, $recall);
			}
		}

		$this->page('information/recall_list', $data);
	}

	/**
	 * Info
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function info(): ?\Fcommerce\System\Engine\Action {
		$this->load->language('information/recall');

		$library = new \Fcommerce\System\Library\Recall($this->registry);

		$recall_id = (int)($this->request->get['recall_id'] ?? 0);

		$recall = $library->get($recall_id, (int)$this->config->get('config_language_id'));

		// An email links here for years: a recall that is over is not found
		if (!$recall || !$recall['status']) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		$data['notice'] = $this->notice($library, $recall);

		$this->document->setTitle($data['notice']['label'] . ': ' . $recall['name']);

		$data['breadcrumbs'] = $this->breadcrumbs();
		$data['breadcrumbs'][] = ['text' => $recall['name'], 'href' => $this->link($recall_id)];

		$data['logo'] = $this->config->get('config_logo') && is_file(DIR_IMAGE . html_entity_decode($this->config->get('config_logo'), ENT_QUOTES, 'UTF-8')) ? $this->config->get('config_url') . 'image/' . $this->config->get('config_logo') : '';
		$data['store'] = $this->config->get('config_name');
		$data['all'] = $this->url->link('information/recall', 'language=' . $this->config->get('config_language'));

		$this->load->model('catalog/product');

		$data['products'] = [];

		$product_ids = $library->open()[$recall_id] ?? [];
		$products = $this->model_catalog_product->getProductsByIds($product_ids);

		foreach (array_intersect($product_ids, array_keys($products)) as $product_id) {
			$data['products'][] = ['name' => $products[$product_id]['name'], 'model' => $products[$product_id]['model'], 'href' => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id)];
		}

		$this->page('information/recall_info', $data);

		return null;
	}

	/**
	 * Product
	 *
	 * What a product page says while the product is called back
	 *
	 * Can be loaded using $this->load->controller('information/recall.product', $product_id);
	 *
	 * @param int $product_id
	 *
	 * @return string
	 */
	public function product(int $product_id): string {
		if (!$this->feature->on('recall', 'product')) {
			return '';
		}

		$library = new \Fcommerce\System\Library\Recall($this->registry);

		$data = $this->load->texts('information/recall');
		$data['notices'] = [];

		foreach ($library->open() as $recall_id => $product_ids) {
			$recall = in_array($product_id, $product_ids, true) ? $library->get($recall_id, (int)$this->config->get('config_language_id')) : [];

			if ($recall) {
				$data['notices'][] = [
					'label' => $data['text_label_' . $recall['type']],
					'text'  => $data['text_page_' . $recall['type']],
					'href'  => $this->link($recall_id)
				];
			}
		}

		return $data['notices'] ? $this->load->view('information/recall_product', $data) : '';
	}

	/**
	 * @param \Fcommerce\System\Library\Recall $library
	 * @param array<string, mixed>             $recall
	 *
	 * @return array<string, mixed>
	 */
	private function notice(\Fcommerce\System\Library\Recall $library, array $recall): array {
		$notice = $library::notice($recall, $this->load->texts('information/recall'), $library->company((int)$this->config->get('config_store_id')), $this->language->get('date_format_short'));

		$notice['image'] = '';

		if ($recall['image'] && is_file(DIR_IMAGE . html_entity_decode($recall['image'], ENT_QUOTES, 'UTF-8'))) {
			$this->load->model('tool/image');

			$notice['image'] = $this->model_tool_image->resize($recall['image'], 600, 600);
		}

		return $notice;
	}

	/**
	 * @param int $recall_id
	 *
	 * @return string
	 */
	private function link(int $recall_id): string {
		return $this->url->link('information/recall.info', 'language=' . $this->config->get('config_language') . '&recall_id=' . $recall_id);
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function breadcrumbs(): array {
		return [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('information/recall', 'language=' . $this->config->get('config_language'))]
		];
	}

	/**
	 * @param string               $view
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $view, array $data): void {
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view($view, $data));
	}
}
