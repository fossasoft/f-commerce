<?php
namespace Fcommerce\Catalog\Controller\Product;
/**
 * Class Safety
 *
 * Can be loaded using $this->load->controller('product/safety', $product_info);
 *
 * @package Fcommerce\Catalog\Controller\Product
 */
class Safety extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * Who makes a product, its warnings and its documents, for the product page
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string empty when nothing is known
	 */
	public function index(array $product_info): string {
		$this->load->model('catalog/safety');

		$safety = $this->model_catalog_safety->getSafety($product_info);

		$data = $this->load->texts('product/safety');

		$data['contacts'] = [];

		foreach (['maker', 'responsible'] as $type) {
			if ($safety[$type]) {
				$data['contacts'][] = [
					'title'   => $data['text_' . $type],
					'name'    => $safety[$type]['name'],
					'address' => nl2br(trim($safety[$type]['address']), false),
					'country' => (string)$safety[$type]['country'],
					'email'   => $safety[$type]['email'],
					'url'     => preg_match('~^https?://~i', $safety[$type]['url']) ? $safety[$type]['url'] : ''
				];
			}
		}

		$data['warnings'] = [];

		foreach ($safety['warnings'] as $code) {
			$data['warnings'][] = $data['text_warning_' . $code] ?? '';
		}

		if ($safety['warning'] !== '') {
			$data['warnings'][] = nl2br($safety['warning'], false);
		}

		$data['batch'] = $safety['batch'];
		$data['repair'] = nl2br($safety['repair'], false);
		$data['updates'] = nl2br($safety['updates'], false);

		$data['documents'] = [];

		foreach ($safety['documents'] as $document) {
			$file = \Fcommerce\System\Library\ProductSafety::file($document['filename']);

			if ($file) {
				$data['documents'][] = [
					'name' => $document['name'],
					'size' => $this->size((int)filesize($file)),
					'href' => $this->url->link('product/safety.document', 'language=' . $this->config->get('config_language') . '&product_document_id=' . $document['product_document_id'])
				];
			}
		}

		if (!$data['contacts'] && !$data['warnings'] && !$data['documents'] && $data['batch'] === '' && $data['repair'] === '' && $data['updates'] === '') {
			return '';
		}

		return $this->load->view('product/safety', $data);
	}

	/**
	 * Document
	 *
	 * A manual or certificate as PDF
	 *
	 * @return ?\Fcommerce\System\Engine\Action
	 */
	public function document(): ?\Fcommerce\System\Engine\Action {
		$this->load->model('catalog/safety');

		$document_info = $this->model_catalog_safety->getDocument((int)($this->request->get['product_document_id'] ?? 0));

		$file = $document_info ? \Fcommerce\System\Library\ProductSafety::file($document_info['filename']) : '';

		if (!$file) {
			return new \Fcommerce\System\Engine\Action('error/not_found');
		}

		if (headers_sent()) {
			exit('Error: Headers already sent out!');
		}

		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="' . \Fcommerce\System\Library\ProductSafety::name($document_info['filename']) . '"');
		header('Content-Length: ' . filesize($file));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, max-age=3600');
		header_remove('Expires');
		header_remove('Pragma');

		if (ob_get_level()) {
			ob_end_clean();
		}

		readfile($file);

		exit();
	}

	/**
	 * @param int $bytes
	 *
	 * @return string
	 */
	private function size(int $bytes): string {
		return $bytes < 1048576 ? max(1, (int)round($bytes / 1024)) . ' KB' : number_format($bytes / 1048576, 1, $this->language->get('decimal_point'), $this->language->get('thousand_point')) . ' MB';
	}
}
