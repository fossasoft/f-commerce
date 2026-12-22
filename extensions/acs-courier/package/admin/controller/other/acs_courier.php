<?php
namespace Fcommerce\Admin\Controller\Extension\AcsCourier\Other;
use Fcommerce\System\Library\Extension\AcsCourier\AcsClient;
use Fcommerce\System\Library\Extension\AcsCourier\AcsException;
/**
 * Class Acs Courier
 *
 * Settings, vouchers and pickup lists of ACS Courier.
 *
 * Requests come in HTML-escaped (see Request::clean) and orders are stored that way. This class works with plain text:
 * it decodes what it reads, the templates escape what they show, and the scripts insert answers as text.
 *
 * @package Fcommerce\Admin\Controller\Extension\AcsCourier\Other
 */
class AcsCourier extends \Fcommerce\System\Engine\Controller {
	private const ROUTE = 'extension/acs_courier/other/acs_courier';

	private const CREDENTIALS = ['company_id', 'company_password', 'user_id', 'user_password', 'api_key', 'billing_code'];
	// Never sent back to the browser
	private const SECRETS = ['company_password', 'user_password', 'api_key'];

	private const TRACKING = 'https://www.acscourier.net/el/track-and-trace?p_p_id=ACSCustomersAreaTrackTrace_WAR_ACSCustomersAreaportlet&action=getTracking&cid=1234&generalCode=';

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('plugin/extension', $token . '&type=other')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $token)]
		];

		$data['save'] = $this->url->link(self::ROUTE . '.save', $token);
		$data['back'] = $this->url->link('plugin/extension', $token . '&type=other');

		// Credentials: secrets only say whether they are saved
		$data['environments'] = [];

		foreach (['test', 'live'] as $environment) {
			$fields = [];

			foreach (self::CREDENTIALS as $key) {
				$name = 'other_acs_courier_' . $environment . '_' . $key;
				$secret = in_array($key, self::SECRETS);

				$fields[] = [
					'key'    => $key,
					'name'   => $name,
					'id'     => $environment . '-' . str_replace('_', '-', $key),
					'label'  => $this->language->get('entry_' . $key),
					'secret' => $secret,
					'saved'  => (string)$this->config->get($name) !== '',
					'value'  => $secret ? '' : (string)$this->config->get($name)
				];
			}

			$data['environments'][] = ['code' => $environment, 'text' => $this->language->get('text_' . $environment), 'fields' => $fields];
		}

		$data['environment'] = $this->environment();
		$data['sender'] = (string)$this->config->get('other_acs_courier_sender') ?: $this->plain((string)$this->config->get('config_name'));
		$data['weight'] = $this->defaultWeight();
		$data['print_type'] = $this->printType();
		$data['order_status_id'] = (int)$this->config->get('other_acs_courier_order_status_id');
		$data['notify'] = (bool)$this->config->get('other_acs_courier_notify');
		$data['status'] = (bool)$this->config->get('other_acs_courier_status');

		// Order Status
		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		// Payment methods that are paid at the door
		$this->load->model('setting/extension');

		$data['payments'] = [];

		foreach ($this->model_setting_extension->getExtensionsByType('payment') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/payment/' . $extension['code'], 'payment');

			$data['payments'][] = [
				'code'    => $extension['code'],
				'name'    => strip_tags($this->language->get('payment_heading_title')),
				'checked' => in_array($extension['code'], $this->codPayments())
			];
		}

		// Vouchers
		$data['voucher_form'] = $this->form([
			'order_id' => 0,
			'country'  => 'GR',
			'quantity' => 1,
			'weight'   => $data['weight']
		]);
		$data['voucher_list'] = $this->vouchers(0);

		// Pickup lists
		$data['pickup_date'] = $this->pickupDate();
		$data['pickup_lists'] = $this->url->link(self::ROUTE . '.pickupLists', $token, true);
		$data['pickup_issue'] = $this->url->link(self::ROUTE . '.pickupIssue', $token, true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = $this->guard();

		if (!$json) {
			$environment = $this->input('other_acs_courier_environment') == 'live' ? 'live' : 'test';
			$status = (bool)$this->input('other_acs_courier_status');
			$weight = $this->decimal($this->input('other_acs_courier_weight'));
			$settings = [];

			foreach (['test', 'live'] as $code) {
				foreach (self::CREDENTIALS as $key) {
					$name = 'other_acs_courier_' . $code . '_' . $key;
					$value = $this->input($name);

					// An empty secret means: keep the saved one
					if ($value === '' && in_array($key, self::SECRETS)) {
						$value = (string)$this->config->get($name);
					}

					$settings[$name] = $value;

					if ($status && $code == $environment && $value === '') {
						$json['error'][$code . '-' . str_replace('_', '-', $key)] = $this->language->get('error_required');
					}
				}
			}

			if ($weight === null || $weight < 0.5) {
				$json['error']['weight'] = $this->language->get('error_weight');
			}

			if ($json) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$cod = (array)($this->request->post['other_acs_courier_cod'] ?? []);

			$settings += [
				'other_acs_courier_environment'     => $environment,
				'other_acs_courier_sender'          => $this->input('other_acs_courier_sender'),
				'other_acs_courier_weight'          => (string)$weight,
				'other_acs_courier_print_type'      => $this->input('other_acs_courier_print_type') == '2' ? '2' : '1',
				'other_acs_courier_cod'             => array_values(array_filter($cod, fn ($code): bool => is_string($code) && preg_match('/^[a-z0-9_]+$/i', $code))),
				'other_acs_courier_order_status_id' => (string)(int)$this->input('other_acs_courier_order_status_id'),
				'other_acs_courier_notify'          => $this->input('other_acs_courier_notify') ? '1' : '0',
				'other_acs_courier_status'          => $status ? '1' : '0'
			];

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('other_acs_courier', $settings);

			$json['success'] = $this->language->get('text_success');
		}

		$this->json($json);
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/other')) {
			return;
		}

		$this->load->model(self::ROUTE);

		$this->model_extension_acs_courier_other_acs_courier->install();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('acs_courier');

		$this->model_setting_event->addEvent([
			'code'        => 'acs_courier',
			'description' => 'Adds the ACS Courier tab to the order page',
			'trigger'     => 'admin/view/sale/order_info/before',
			'action'      => 'extension/acs_courier/event/acs_courier.order',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	/**
	 * Uninstall
	 *
	 * The voucher table stays: its numbers belong to parcels on the road.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/other')) {
			return;
		}

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('acs_courier');
	}

	/**
	 * The tab on the order page, called by the event
	 *
	 * @param int $order_id
	 *
	 * @return string
	 */
	public function order(int $order_id = 0): string {
		$this->load->model('sale/order');

		$order_info = $this->model_sale_order->getOrder($order_id);

		if (!$order_info) {
			return '';
		}

		$this->load->language(self::ROUTE, 'acs');
		$this->load->model(self::ROUTE);

		// An order without a delivery address has only the payment one
		$type = (string)$order_info['shipping_address_1'] !== '' ? 'shipping' : 'payment';

		// Cash on delivery, in euro
		$payment = explode('.', (string)($order_info['payment_method']['code'] ?? ''))[0];
		$total = (float)$order_info['total'];

		if ($order_info['currency_code'] == 'EUR') {
			$total *= (float)$order_info['currency_value'];
		} elseif ($this->config->get('config_currency') != 'EUR') {
			$total = $this->currency->has('EUR') ? $this->currency->convert($total, $this->config->get('config_currency'), 'EUR') : 0;
		}

		$weight = $this->model_extension_acs_courier_other_acs_courier->getOrderWeight($order_id);

		$values = [
			'order_id'   => $order_id,
			'name'       => $order_info[$type . '_firstname'] . ' ' . $order_info[$type . '_lastname'],
			'company'    => $order_info[$type . '_company'],
			'address'    => $order_info[$type . '_address_1'] . ' ' . $order_info[$type . '_address_2'],
			'zipcode'    => $order_info[$type . '_postcode'],
			'region'     => $order_info[$type . '_city'],
			'country'    => $order_info[$type . '_iso_code_2'],
			'phone'      => $order_info['telephone'],
			'email'      => $order_info['email'],
			'cod'        => in_array($payment, $this->codPayments()),
			'cod_amount' => $total > 0 ? number_format($total, 2, '.', '') : '',
			'quantity'   => 1,
			'weight'     => $weight > 0 ? max(0.5, $weight) : $this->defaultWeight(),
			'status_id'  => (int)$order_info['order_status_id']
		];

		return $this->form(array_map(fn ($value) => is_string($value) ? $this->plain($value) : $value, $values)) . $this->vouchers($order_id);
	}

	/**
	 * The list of vouchers, for a refresh
	 *
	 * @return void
	 */
	public function list(): void {
		$this->response->setOutput($this->vouchers((int)($this->request->get['order_id'] ?? 0)));
	}

	/**
	 * Create a voucher at ACS
	 *
	 * @return void
	 */
	public function create(): void {
		$this->load->language(self::ROUTE);

		$json = $this->guard();

		if (!$json) {
			$shipment = $this->shipment($json);
		}

		$order_id = (int)$this->input('order_id');
		$order_info = [];

		if (!$json && $order_id) {
			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if (!$order_info) {
				$json['error']['warning'] = $this->language->get('error_order');
			}
		}

		$request_key = $this->input('request_key');

		if (!$json && !preg_match('/^[0-9a-f]{32}$/', $request_key)) {
			$json['error']['warning'] = $this->language->get('error_reload');
		}

		$environment = $this->environment();
		$client = $json ? null : $this->client($environment);

		if (!$json && !$client) {
			$json['error']['warning'] = $this->language->get('error_credentials');
		}

		if ($json) {
			$this->json($json);

			return;
		}

		$this->load->model(self::ROUTE);

		$model = $this->model_extension_acs_courier_other_acs_courier;

		$row = [
			'order_id'    => $order_id,
			'request_key' => $request_key,
			'environment' => $environment
		] + $shipment;

		// A real voucher costs money, so a double click or a second user must not make another one unasked
		if (!$model->lock()) {
			$this->json(['error' => ['warning' => $this->language->get('error_busy')]]);

			return;
		}

		try {
			if ($model->getTotalVouchersByRequestKey($request_key)) {
				$json['error']['warning'] = $this->language->get('error_repeat');
			} elseif ($order_id && !$this->input('again')) {
				$existing = array_filter($model->getVouchersByOrderId($order_id), fn (array $voucher): bool => $voucher['environment'] == $environment);

				if ($existing) {
					$json['confirm'] = $this->language->get('text_again');
				}
			}

			if (!$json) {
				$acs_voucher_id = $model->addVoucher($row);
			}
		} finally {
			$model->unlock();
		}

		if ($json) {
			$this->json($json);

			return;
		}

		// Finish and save the number even when the browser goes away
		ignore_user_abort(true);
		set_time_limit(180);

		try {
			$numbers = $client->createVoucher($shipment);

			$model->editVoucherNo($acs_voucher_id, $numbers[0]);

			foreach (array_slice($numbers, 1) as $number) {
				$model->addVoucher(['voucher_no' => $number] + $row);
			}

			$json['success'] = sprintf($this->language->get('text_created'), implode(', ', $numbers));
			$json['print'] = $this->url->link(self::ROUTE . '.print', 'user_token=' . $this->session->data['user_token'] . '&acs_voucher_id=' . $acs_voucher_id, true);

			// What the customer reads, in the language of the order
			if ($order_info && $environment == 'live') {
				$this->load->language(self::ROUTE, 'customer', $order_info['language_code']);

				$json['comment'] = sprintf($this->language->get('customer_text_comment'), implode(', ', $numbers), self::TRACKING . rawurlencode($numbers[0]));
			}
		} catch (AcsException $e) {
			$this->log->write('ACS Courier: voucher for order ' . $order_id . ': ' . $e->getMessage());

			if ($e->uncertain) {
				$json['error']['warning'] = sprintf($this->language->get('error_uncertain'), $e->getMessage());
			} else {
				$model->deleteVoucher($acs_voucher_id);

				$json['error']['warning'] = sprintf($this->language->get('error_acs'), $e->getMessage());
			}
		}

		// The next voucher from the same form is a new request
		$json['request_key'] = bin2hex(random_bytes(16));

		$this->json($json);
	}

	/**
	 * Get the label of a voucher from ACS
	 *
	 * @return void
	 */
	public function print(): void {
		$this->load->language(self::ROUTE);
		$this->load->model(self::ROUTE);

		$voucher_info = $this->model_extension_acs_courier_other_acs_courier->getVoucher((int)($this->request->get['acs_voucher_id'] ?? 0));

		if (!$voucher_info || !$voucher_info['status']) {
			$this->message($this->language->get('error_voucher'), 404);

			return;
		}

		// With the credentials the voucher was made with, whatever is selected now
		$client = $this->client($voucher_info['environment']);

		if (!$client) {
			$this->message($this->language->get('error_credentials'));

			return;
		}

		$print_type = (int)($this->request->get['print_type'] ?? $this->printType());

		try {
			$this->pdf($client->printVoucher($voucher_info['voucher_no'], $print_type), 'acs-' . $voucher_info['voucher_no']);
		} catch (AcsException $e) {
			$this->message(sprintf($this->language->get('error_acs'), $e->getMessage()));
		}
	}

	/**
	 * Take a voucher off the shop's list. ACS keeps it.
	 *
	 * @return void
	 */
	public function remove(): void {
		$this->load->language(self::ROUTE);

		$json = $this->guard();

		if (!$json) {
			$this->load->model(self::ROUTE);

			$this->model_extension_acs_courier_other_acs_courier->deleteVoucher((int)$this->input('acs_voucher_id'));

			$json['success'] = $this->language->get('text_removed');
		}

		$this->json($json);
	}

	/**
	 * The pickup lists of a day
	 *
	 * @return void
	 */
	public function pickupLists(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		$date = (string)($this->request->get['date'] ?? '');
		$client = $this->client($this->environment());

		if (!$this->validDate($date)) {
			$json['error']['warning'] = $this->language->get('error_date');
		} elseif (!$client) {
			$json['error']['warning'] = $this->language->get('error_credentials');
		} else {
			try {
				$json['lists'] = [];

				foreach ($client->getPickupLists($date) as $list) {
					$json['lists'][] = $list + ['print' => $this->pickupLink($list['number'], $date)];
				}
			} catch (AcsException $e) {
				$json = ['error' => ['warning' => sprintf($this->language->get('error_acs'), $e->getMessage())]];
			}
		}

		$this->json($json);
	}

	/**
	 * Issue the pickup list of a day
	 *
	 * @return void
	 */
	public function pickupIssue(): void {
		$this->load->language(self::ROUTE);

		$json = $this->guard();

		$date = $this->input('date');
		$client = $this->client($this->environment());

		if (!$json && !$this->validDate($date)) {
			$json['error']['warning'] = $this->language->get('error_date');
		}

		if (!$json && !$client) {
			$json['error']['warning'] = $this->language->get('error_credentials');
		}

		if (!$json) {
			ignore_user_abort(true);
			set_time_limit(180);

			try {
				$result = $client->issuePickupList($date);

				$json['success'] = sprintf($this->language->get('text_issued'), $result['number'], $result['unprinted']);
				$json['print'] = $this->pickupLink($result['number'], $date);
			} catch (AcsException $e) {
				$this->log->write('ACS Courier: pickup list ' . $date . ': ' . $e->getMessage());

				$json['error']['warning'] = sprintf($this->language->get($e->uncertain ? 'error_uncertain_pickup' : 'error_acs'), $e->getMessage());
			}
		}

		$this->json($json);
	}

	/**
	 * Get a pickup list from ACS to print
	 *
	 * @return void
	 */
	public function pickupPrint(): void {
		$this->load->language(self::ROUTE);

		$number = (string)($this->request->get['number'] ?? '');
		$date = (string)($this->request->get['date'] ?? '');
		$client = $this->client($this->environment());

		if (!preg_match('/^[0-9A-Za-z-]{1,32}$/D', $number) || !$this->validDate($date)) {
			$this->message($this->language->get('error_date'), 400);
		} elseif (!$client) {
			$this->message($this->language->get('error_credentials'));
		} else {
			try {
				$this->pdf($client->printPickupList($number, $date), 'acs-pickup-list-' . $number);
			} catch (AcsException $e) {
				$this->message(sprintf($this->language->get('error_acs'), $e->getMessage()));
			}
		}
	}

	/**
	 * Read and check the voucher form
	 *
	 * @param array<string, mixed> $json gets the errors
	 *
	 * @return array<string, mixed>
	 */
	private function shipment(array &$json): array {
		$shipment = [];

		foreach (['name', 'company', 'address', 'address_number', 'floor', 'zipcode', 'region', 'country', 'phone', 'email', 'notes', 'reference', 'pickup_date'] as $key) {
			$shipment[$key] = $this->input($key);
		}

		$shipment['zipcode'] = str_replace(' ', '', $shipment['zipcode']);
		$shipment['phone'] = (string)preg_replace('/[^0-9+]/', '', $shipment['phone']);
		$shipment['country'] = strtoupper($shipment['country']);
		$shipment['sender'] = (string)$this->config->get('other_acs_courier_sender') ?: $this->plain((string)$this->config->get('config_name'));
		$shipment['quantity'] = (int)$this->input('quantity');

		if ($shipment['reference'] === '') {
			$shipment['reference'] = (int)$this->input('order_id') ? (string)(int)$this->input('order_id') : 'CUSTOM-' . date('YmdHis');
		}

		foreach (['name', 'address', 'zipcode', 'region', 'phone'] as $key) {
			if ($shipment[$key] === '') {
				$json['error'][$key] = $this->language->get('error_required');
			}
		}

		if (!preg_match('/^[A-Z]{2}$/D', $shipment['country'])) {
			$json['error']['country'] = $this->language->get('error_country');
		}

		if ($shipment['email'] !== '' && !filter_var($shipment['email'], FILTER_VALIDATE_EMAIL)) {
			$json['error']['email'] = $this->language->get('error_email');
		}

		if (!$this->validDate($shipment['pickup_date']) || $shipment['pickup_date'] < $this->today()->format('Y-m-d')) {
			$json['error']['pickup_date'] = $this->language->get('error_pickup_date');
		}

		if ($shipment['quantity'] < 1 || $shipment['quantity'] > 99) {
			$json['error']['quantity'] = $this->language->get('error_quantity');
		}

		$shipment['weight'] = $this->decimal($this->input('weight'));

		if ($shipment['weight'] === null || $shipment['weight'] < 0.5) {
			$json['error']['weight'] = $this->language->get('error_weight');
		}

		foreach (['length', 'width', 'height', 'insurance', 'cod_amount'] as $key) {
			$value = $this->input($key);

			$shipment[$key] = $value === '' ? 0.0 : $this->decimal($value);

			if ($shipment[$key] === null) {
				$json['error'][$key] = $this->language->get('error_number');
			}
		}

		if (!$this->input('cod')) {
			unset($json['error']['cod_amount']);

			$shipment['cod_amount'] = 0.0;
		} elseif (!$shipment['cod_amount']) {
			$json['error']['cod_amount'] = $this->language->get('error_cod');
		}

		if (empty($json['error'])) {
			$json = [];
		} else {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		return $shipment;
	}

	/**
	 * The voucher form
	 *
	 * @param array<string, mixed> $values
	 *
	 * @return string
	 */
	private function form(array $values): string {
		$token = 'user_token=' . $this->session->data['user_token'];

		// The order page has its own texts under the same names, so these come with a prefix and go to the view as t
		$this->load->language(self::ROUTE, 'acs');

		$this->load->model('localisation/order_status');

		return $this->load->view('extension/acs_courier/other/acs_voucher_form', [
			't'               => $this->language->all('acs'),
			'v'               => $values,
			'environment'     => $this->environment(),
			'ready'           => $this->client($this->environment()) !== null,
			'request_key'     => bin2hex(random_bytes(16)),
			'pickup_date'     => $this->pickupDate(),
			'today'           => $this->today()->format('Y-m-d'),
			'order_statuses'  => $this->model_localisation_order_status->getOrderStatuses(),
			'order_status_id' => (int)$this->config->get('other_acs_courier_order_status_id') ?: ($values['status_id'] ?? 0),
			'notify'          => (bool)$this->config->get('other_acs_courier_notify'),
			'create'          => $this->url->link(self::ROUTE . '.create', $token, true),
			'list'            => $this->url->link(self::ROUTE . '.list', $token . '&order_id=' . (int)$values['order_id'], true),
			'remove'          => $this->url->link(self::ROUTE . '.remove', $token, true),
			'settings'        => $this->url->link(self::ROUTE, $token),
			'user_token'      => $this->session->data['user_token']
		]);
	}

	/**
	 * The vouchers of an order, or the newest of all
	 *
	 * @param int $order_id
	 *
	 * @return string
	 */
	private function vouchers(int $order_id): string {
		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->language(self::ROUTE, 'acs');
		$this->load->model(self::ROUTE);

		$results = $order_id ? $this->model_extension_acs_courier_other_acs_courier->getVouchersByOrderId($order_id) : $this->model_extension_acs_courier_other_acs_courier->getVouchers();

		$vouchers = [];

		foreach ($results as $result) {
			$print = $this->url->link(self::ROUTE . '.print', $token . '&acs_voucher_id=' . $result['acs_voucher_id']);

			$vouchers[] = [
				'track'   => self::TRACKING . rawurlencode($result['voucher_no']),
				'thermal' => $print . '&print_type=' . AcsClient::PRINT_THERMAL,
				'a4'      => $print . '&print_type=' . AcsClient::PRINT_A4,
				'order'   => $result['order_id'] ? $this->url->link('sale/order.info', $token . '&order_id=' . $result['order_id']) : '',
				'date'    => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'cod'     => (float)$result['cod_amount'] > 0 ? number_format((float)$result['cod_amount'], 2, '.', '') . ' €' : ''
			] + $result;
		}

		return $this->load->view('extension/acs_courier/other/acs_voucher_list', [
			't'        => $this->language->all('acs'),
			'order_id' => $order_id,
			'vouchers' => $vouchers
		]);
	}

	/**
	 * Client for an environment, or null when its credentials are not complete
	 *
	 * @param string $environment
	 *
	 * @return AcsClient|null
	 */
	private function client(string $environment): ?AcsClient {
		$credentials = [];

		foreach (self::CREDENTIALS as $key) {
			$credentials[$key] = (string)$this->config->get('other_acs_courier_' . $environment . '_' . $key);

			if ($credentials[$key] === '') {
				return null;
			}
		}

		// define('ACS_COURIER_URL', ...) in admin/config.php points a development shop to a stub
		$url = defined('ACS_COURIER_URL') ? (string)constant('ACS_COURIER_URL') : AcsClient::URL;

		// ACS limits how fast a live account may ask
		return new AcsClient($credentials, $url, $environment == 'live' ? DIR_CACHE . 'acs_courier.lock' : '');
	}

	/**
	 * Errors that stop every change: no permission, or not a POST
	 *
	 * @return array<string, mixed>
	 */
	private function guard(): array {
		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			return ['error' => ['warning' => $this->language->get('error_permission')]];
		}

		if (($this->request->server['REQUEST_METHOD'] ?? '') != 'POST') {
			return ['error' => ['warning' => $this->language->get('error_reload')]];
		}

		return [];
	}

	private function environment(): string {
		return $this->config->get('other_acs_courier_environment') == 'live' ? 'live' : 'test';
	}

	private function printType(): int {
		return (int)$this->config->get('other_acs_courier_print_type') == AcsClient::PRINT_A4 ? AcsClient::PRINT_A4 : AcsClient::PRINT_THERMAL;
	}

	private function defaultWeight(): float {
		return max(0.5, (float)$this->config->get('other_acs_courier_weight'));
	}

	/**
	 * Codes of the payment extensions that are paid at the door
	 *
	 * @return array<int, string>
	 */
	private function codPayments(): array {
		$codes = $this->config->has('other_acs_courier_cod') ? (array)$this->config->get('other_acs_courier_cod') : ['cod'];

		return $codes ?: ['cod'];
	}

	private function today(): \DateTimeImmutable {
		return new \DateTimeImmutable('now', new \DateTimeZone('Europe/Athens'));
	}

	/**
	 * Today, or Monday on a Sunday: ACS does not pick up on Sundays
	 *
	 * @return string
	 */
	private function pickupDate(): string {
		$today = $this->today();

		return ($today->format('w') == '0' ? $today->modify('+1 day') : $today)->format('Y-m-d');
	}

	private function validDate(string $date): bool {
		return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $match) && checkdate((int)$match[2], (int)$match[3], (int)$match[1]);
	}

	/**
	 * A number with a point or a comma, or null
	 *
	 * @param string $value
	 *
	 * @return float|null
	 */
	private function decimal(string $value): ?float {
		return preg_match('/^\d{1,7}([.,]\d{1,4})?$/D', $value) ? (float)str_replace(',', '.', $value) : null;
	}

	private function plain(string $value): string {
		return trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
	}

	private function input(string $key): string {
		$value = $this->request->post[$key] ?? '';

		return is_string($value) ? $this->plain($value) : '';
	}

	private function pickupLink(string $number, string $date): string {
		return $this->url->link(self::ROUTE . '.pickupPrint', 'user_token=' . $this->session->data['user_token'] . '&number=' . rawurlencode($number) . '&date=' . $date, true);
	}

	/**
	 * Json
	 *
	 * @param array<string, mixed> $json
	 *
	 * @return void
	 */
	private function json(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function pdf(string $pdf, string $name): void {
		$this->response->addHeader('Content-Type: application/pdf');
		$this->response->addHeader('Content-Disposition: inline; filename="' . preg_replace('/[^0-9A-Za-z-]/', '', $name) . '.pdf"');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->setOutput($pdf);
	}

	/**
	 * A plain page for links that open in their own tab
	 *
	 * @param string $message
	 * @param int    $status
	 *
	 * @return void
	 */
	private function message(string $message, int $status = 502): void {
		http_response_code($status);

		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->setOutput($message);
	}
}
