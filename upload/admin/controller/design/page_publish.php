<?php
namespace Fcommerce\Admin\Controller\Design;
/**
 * Class Page Publish
 *
 * Puts pages of the Page Builder in the shop, now or at a date, and takes them back. This is a file of its own so that
 * it is a right of its own: somebody can prepare pages without being able to publish them.
 *
 * @package Fcommerce\Admin\Controller\Design
 */
class PagePublish extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Fcommerce\System\Engine\Action
	 */
	public function index(): \Fcommerce\System\Engine\Action {
		return new \Fcommerce\System\Engine\Action('design/page_builder');
	}

	/**
	 * Publish
	 *
	 * @return void
	 */
	public function publish(): void {
		$json = [];

		$page_info = $this->find($json);

		if ($page_info) {
			$date = trim((string)($this->request->post['date'] ?? ''));

			if ($date !== '') {
				$time = \DateTime::createFromFormat('Y-m-d\TH:i', $date);

				if (!$time || $time->format('Y-m-d\TH:i') !== $date) {
					$json['error'] = $this->language->get('error_date');
				} elseif ($time->getTimestamp() <= time()) {
					$json['error'] = $this->language->get('error_date_past');
				} else {
					$date = $time->format('Y-m-d H:i:s');
				}
			}

			// What is published is what the editor shows: not the changes of somebody else in the meantime
			if (!$json && !$this->model_design_page_builder->publish((int)$page_info['page_id'], (int)($this->request->post['version'] ?? 0), $this->user->getUserName(), $date)) {
				$json['error'] = $this->language->get('error_changed');
			}

			if (!$json) {
				$json['success'] = $date ? sprintf($this->language->get('text_scheduled'), date($this->language->get('datetime_format'), (int)strtotime($date))) : $this->language->get('text_published');
				$json['scheduled'] = $date;
			}
		}

		$this->answer($json);
	}

	/**
	 * Unpublish
	 *
	 * @return void
	 */
	public function unpublish(): void {
		$json = [];

		$page_info = $this->find($json);

		if ($page_info) {
			$this->model_design_page_builder->unpublish((int)$page_info['page_id']);

			$json['success'] = $this->language->get($page_info['landing'] ? 'text_unpublished_landing' : 'text_unpublished');
		}

		$this->answer($json);
	}

	/**
	 * Cancel
	 *
	 * @return void
	 */
	public function cancel(): void {
		$json = [];

		$page_info = $this->find($json);

		if ($page_info) {
			$this->model_design_page_builder->cancelSchedule((int)$page_info['page_id']);

			$json['success'] = $this->language->get('text_canceled');
		}

		$this->answer($json);
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return array<string, mixed>
	 */
	private function find(array &$json): array {
		$this->load->language('design/page_builder');
		$this->load->model('design/page_builder');

		if (!$this->user->hasPermission('modify', 'design/page_publish')) {
			$json['error'] = $this->language->get('error_publish');

			return [];
		}

		$page_info = $this->model_design_page_builder->getPage((int)($this->request->get['page_id'] ?? 0));

		if (!$page_info) {
			$json['error'] = $this->language->get('error_page');
		}

		return $page_info;
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function answer(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
