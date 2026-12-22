<?php
namespace Fcommerce\Admin\Controller\Marketing;

use Fcommerce\System\Library\SettingForm;

/**
 * Class Campaign
 *
 * Marketing > Campaigns: a discount for categories, brands or products between two dates
 *
 * @package Fcommerce\Admin\Controller\Marketing
 */
class Campaign extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('marketing/campaign');

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['add'] = $this->url->link('marketing/campaign.form', $token);
		$data['delete'] = $this->url->link('marketing/campaign.delete', $token);
		$data['list'] = $this->getList();

		$this->page('marketing/campaign', $data);
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('marketing/campaign');

		$this->response->setOutput($this->getList());
	}

	/**
	 * @return string
	 */
	private function getList(): string {
		$this->load->model('marketing/campaign');

		$token = 'user_token=' . $this->session->data['user_token'];
		$totals = (new \Fcommerce\System\Library\Campaign($this->registry))->totals();
		$today = date('Y-m-d');

		$data['campaigns'] = [];

		foreach ($this->model_marketing_campaign->getCampaigns() as $result) {
			if (!$result['status']) {
				$state = 'off';
			} elseif ($result['date_end'] && $result['date_end'] < $today) {
				$state = 'ended';
			} elseif ($result['date_start'] && $result['date_start'] > $today) {
				$state = 'planned';
			} else {
				$state = 'on';
			}

			$data['campaigns'][] = [
				'campaign_id' => $result['campaign_id'],
				'name'        => $result['name'],
				'discount'    => $result['type'] == 'P' ? '-' . (float)$result['value'] . '%' : '-' . $this->currency->format((float)$result['value'], $this->config->get('config_currency')),
				'date_start'  => $result['date_start'] ? date($this->language->get('date_format_short'), strtotime($result['date_start'])) : '',
				'date_end'    => $result['date_end'] ? date($this->language->get('date_format_short'), strtotime($result['date_end'])) : '',
				'products'    => $totals[$result['campaign_id']] ?? 0,
				'state'       => $state,
				'state_text'  => $this->language->get('text_state_' . $state),
				'edit'        => $this->url->link('marketing/campaign.form', $token . '&campaign_id=' . $result['campaign_id'])
			];
		}

		$data['action'] = $this->url->link('marketing/campaign.list', $token);

		return $this->load->view('marketing/campaign_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('marketing/campaign');
		$this->load->model('marketing/campaign');

		$token = 'user_token=' . $this->session->data['user_token'];
		$campaign_id = (int)($this->request->get['campaign_id'] ?? 0);

		$values = $this->model_marketing_campaign->getCampaign($campaign_id);

		if (isset($values['value'])) {
			$values['value'] = (float)$values['value'];
		}

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs($values), $values, '');
		$data['campaign_id'] = $values ? $campaign_id : 0;
		$data['text_form'] = $this->language->get($values ? 'text_edit' : 'text_add');

		$data['save'] = $this->url->link('marketing/campaign.save', $token);
		$data['back'] = $this->url->link('marketing/campaign', $token);

		$this->page('marketing/campaign_form', $data);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('marketing/campaign');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/campaign')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs([]), $this->request->post);

		if (!fc_validate_length($values['name'], 1, 128)) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		if ((float)$values['value'] <= 0 || ($values['type'] == 'P' && (float)$values['value'] >= 100)) {
			$json['error']['value'] = $this->language->get('error_value');
		}

		if ($values['date_start'] && $values['date_end'] && $values['date_end'] < $values['date_start']) {
			$json['error']['date_end'] = $this->language->get('error_date');
		}

		if (!$values['everything'] && !$values['category'] && !$values['manufacturer'] && !$values['product']) {
			$json['error']['everything'] = $this->language->get('error_scope');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('marketing/campaign');

			$json['campaign_id'] = $this->model_marketing_campaign->setCampaign((int)($this->request->post['campaign_id'] ?? 0), $values);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('marketing/campaign');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketing/campaign')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('marketing/campaign');

			$this->model_marketing_campaign->deleteCampaigns(array_map('intval', (array)($this->request->post['selected'] ?? [])));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * @param array<string, mixed> $values the campaign, for the names of its products
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(array $values): array {
		$this->load->model('catalog/category');
		$this->load->model('catalog/manufacturer');
		$this->load->model('catalog/product');
		$this->load->model('customer/customer_group');

		$products = function (array $product_ids): array {
			$names = [];

			foreach ($product_ids as $product_id) {
				$product_info = $this->model_catalog_product->getProduct((int)$product_id);

				if ($product_info) {
					$names[$product_id] = $product_info['name'];
				}
			}

			return $names;
		};

		return [
			'general' => [
				'name'       => ['type' => 'text', 'required' => true],
				'type'       => ['type' => 'select', 'options' => ['P' => $this->language->get('text_percent'), 'S' => $this->language->get('text_amount')]],
				'value'      => ['type' => 'number', 'required' => true],
				'date_start' => ['type' => 'date'],
				'date_end'   => ['type' => 'date'],
				'status'     => ['type' => 'switch', 'default' => 1]
			],
			'product' => [
				'everything'   => ['type' => 'switch'],
				'category'     => ['type' => 'checkboxes', 'options' => array_column($this->model_catalog_category->getCategories(['sort' => 'name']), 'name', 'category_id')],
				'manufacturer' => ['type' => 'checkboxes', 'options' => array_column($this->model_catalog_manufacturer->getManufacturers(), 'name', 'manufacturer_id')],
				'product'      => ['type' => 'products', 'options' => $products($values['product'] ?? [])],
				'exclude'      => ['type' => 'products', 'options' => $products($values['exclude'] ?? [])]
			],
			'more' => [
				'own_sale'       => ['type' => 'switch', 'default' => 1],
				'customer_group' => ['type' => 'checkboxes', 'options' => array_column($this->model_customer_customer_group->getCustomerGroups(), 'name', 'customer_group_id')],
				'sort_order'     => ['type' => 'number', 'default' => 0]
			]
		];
	}

	/**
	 * @param string               $view
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(string $view, array $data): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('marketing/campaign', $token)]
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($view, $data));
	}
}
