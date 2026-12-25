<?php
namespace Fcommerce\System\Library\Cart;
/**
 * Class Cart
 *
 * @package Fcommerce\System\Library\Cart
 */
class Cart {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $config;
	/**
	 * @var object
	 */
	private object $customer;
	/**
	 * @var object
	 */
	private object $session;
	/**
	 * @var object
	 */
	private object $tax;
	/**
	 * @var object
	 */
	private object $weight;
	/**
	 * @var array<int, array<string, mixed>>
	 */
	private array $data = [];
	/**
	 * @var array<int, int>
	 */
	private array $stock_checkout = [];
	/**
	 * @var string whose cart was read
	 */
	private string $loaded = '';
	/**
	 * @var ?object
	 */
	private ?object $feature;
	/**
	 * @var array<int, int>|null products of the order that this cart is for, null for a visitor
	 */
	private ?array $order = null;

	/**
	 * Constructor
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(\Fcommerce\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->customer = $registry->get('customer');
		$this->session = $registry->get('session');
		$this->tax = $registry->get('tax');
		$this->weight = $registry->get('weight');
		$this->feature = $registry->get('feature');

		// Remove all the expired carts for visitors who never registered. Now and then is enough.
		if (mt_rand(1, 50) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "cart` WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '0' AND `date_added` < DATE_SUB(NOW(), INTERVAL " . (int)$this->config->get('config_session_expire') . " SECOND)");
		}

		if ($this->customer->isLogged()) {
			// We want to change the session ID on all the old items in the customers cart
			$this->db->query("UPDATE `" . DB_PREFIX . "cart` SET `session_id` = '" . $this->db->escape($this->session->getId()) . "', `date_added` = NOW() WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND (`session_id` != '" . $this->db->escape($this->session->getId()) . "' OR `date_added` < DATE_SUB(NOW(), INTERVAL 5 MINUTE))");

			// Once the customer is logged in we want to update the customers cart
			$this->db->query("UPDATE `" . DB_PREFIX . "cart` SET `customer_id` = '" . (int)$this->customer->getId() . "', `date_added` = NOW() WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '0' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "'");
		}

		// Populate the cart data
		$this->data = $this->getProducts();
	}

	/**
	 * For Order
	 *
	 * This cart is for an order that the admin or a scheduled task makes: subscriptions stay in it also when customers cannot
	 * buy them any more, and so do the products that the order already has when they are called back
	 *
	 * @param array<int, int> $product_ids products of the order
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->cart->forOrder($product_ids);
	 */
	public function forOrder(array $product_ids = []): void {
		$this->order = array_map('intval', $product_ids);
		$this->data = [];
		$this->loaded = '';
	}

	/**
	 * Get Products
	 *
	 * @return array<int, array<string, mixed>> product records
	 *
	 * @example
	 *
	 * $cart = $this->cart->getProducts();
	 */
	public function getProducts(): array {
		// An empty cart is not asked for again, until something is added or the visitor logs in
		$owner = (int)$this->config->get('config_store_id') . '-' . (int)$this->customer->getId() . '-' . $this->session->getId();

		if (!$this->data && $this->loaded !== $owner) {
			$this->loaded = $owner;

			$cart_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "cart` WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "'");

			$lines = $this->lines($cart_query->rows);

			foreach ($cart_query->rows as $cart) {
				$line = $this->line($cart, $lines);

				if ($line) {
					$this->data[$cart['cart_id']] = $line;
				} else {
					$this->remove($cart['cart_id']);
				}
			}
		}

		return $this->data;
	}

	/**
	 * Quote
	 *
	 * What a product would be in the cart, without putting it there: its price with these options and for this many, together with
	 * what is in the cart already
	 *
	 * @param int                  $product_id           primary key of the product record
	 * @param int                  $quantity
	 * @param array<string, mixed> $option
	 * @param int                  $subscription_plan_id primary key of the subscription plan record
	 *
	 * @return array<string, mixed> the cart line, empty when the product is not for sale
	 *
	 * @example
	 *
	 * $line = $this->cart->quote($product_id, $quantity, $option);
	 */
	public function quote(int $product_id, int $quantity = 1, array $option = [], int $subscription_plan_id = 0): array {
		$quantity = min(max(1, $quantity), 1000000);

		$total = $quantity;

		foreach ($this->getProducts() as $product) {
			if ($product['product_id'] == $product_id) {
				$total += $product['quantity'];
			}
		}

		return $this->quotes($product_id, [$total], $quantity, $option, $subscription_plan_id)[0];
	}

	/**
	 * Quotes
	 *
	 * The same product with several totals in the cart, such as each of its quantity discounts
	 *
	 * @param int                  $product_id           primary key of the product record
	 * @param array<int, int>      $totals               how many of it are in the cart
	 * @param int                  $quantity             how many of them are this line
	 * @param array<string, mixed> $option
	 * @param int                  $subscription_plan_id primary key of the subscription plan record
	 *
	 * @return array<int, array<string, mixed>> a cart line for each total, empty when the product is not for sale
	 */
	public function quotes(int $product_id, array $totals, int $quantity = 1, array $option = [], int $subscription_plan_id = 0): array {
		$cart = [
			'cart_id'              => 0,
			'product_id'           => $product_id,
			'quantity'             => $quantity,
			'option'               => json_encode($option),
			'subscription_plan_id' => $subscription_plan_id,
			'override'             => ''
		];

		$lines = $this->lines([$cart]);

		$quotes = [];

		foreach ($totals as $key => $total) {
			$lines['total'][$product_id] = $total;

			$quotes[$key] = $this->line($cart, $lines);
		}

		return $quotes;
	}

	/**
	 * One line of a cart, with the price for its options and its quantity
	 *
	 * @param array<string, mixed>             $cart  the cart record
	 * @param array<string, array<int, mixed>> $lines what lines() found
	 *
	 * @return array<string, mixed> empty when the product is not for sale any more
	 */
	private function line(array $cart, array $lines): array {
		$product_info = $lines['product'][(int)$cart['product_id']] ?? [];

		if (!$product_info || $cart['quantity'] <= 0) {
			return [];
		}

		// A product that is called back is not for sale: Catalog > Recalls. An order that has it keeps it.
		if (!empty($product_info['recall_id']) && !in_array((int)$cart['product_id'], $this->order ?? [], true)) {
			return [];
		}

		// Sold with a subscription plan only, and subscriptions are switched off
		if (isset($lines['closed'][(int)$cart['product_id']])) {
			return [];
		}

		$stock_status = true;

		$stock = $product_info['quantity'];

		$option_price = 0;
		$option_points = 0;
		$option_weight = 0;

		// A size with contents of its own, such as 750 ml, has them instead of the product
		$contents = [];

		$option_data = [];

		$product_id = (int)($product_info['master_id'] ?: $cart['product_id']);

		// A variant that was given contents of its own keeps them, whatever size it is fixed to
		$fixed = !empty(((array)json_decode($product_info['override'] ?: '{}', true))['contents']) ? $this->fixed($product_info) : [];

		foreach ($this->options($cart, $product_info) as $product_option_id => $value) {
			$option_info = $lines['option'][$product_id][(int)$product_option_id] ?? [];

			if ($option_info) {
				if ($option_info['type'] == 'select' || $option_info['type'] == 'radio') {
					$option_value_info = $lines['value'][(int)$product_option_id][(int)$value] ?? [];

					if ($option_value_info) {
						if ($option_value_info['price_prefix'] == '+') {
							$option_price += $option_value_info['price'];
						} elseif ($option_value_info['price_prefix'] == '-') {
							$option_price -= $option_value_info['price'];
						}

						if ($option_value_info['points_prefix'] == '+') {
							$option_points += $option_value_info['points'];
						} elseif ($option_value_info['points_prefix'] == '-') {
							$option_points -= $option_value_info['points'];
						}

						if ($option_value_info['weight_prefix'] == '+') {
							$option_weight += $option_value_info['weight'];
						} elseif ($option_value_info['weight_prefix'] == '-') {
							$option_weight -= $option_value_info['weight'];
						}

						if (!$contents && !isset($fixed[$product_option_id]) && (float)$option_value_info['contents'] > 0) {
							$contents = ['contents' => $option_value_info['contents'], 'contents_unit' => $option_value_info['contents_unit']];
						}

						if ($option_value_info['subtract'] && (!$option_value_info['quantity'] || ($option_value_info['quantity'] < $lines['wanted'][(int)$value]))) {
							$stock_status = false;
						}

						$option_data[] = [
							'product_option_id'       => $product_option_id,
							'product_option_value_id' => $value,
							'value'                   => $option_value_info['name']
						] + $option_info + $option_value_info;
					}
				} elseif ($option_info['type'] == 'checkbox' && is_array($value)) {
					// Each box counts once, however often it was sent
					foreach (array_unique(array_map('intval', array_filter($value, 'is_scalar'))) as $product_option_value_id) {
						$option_value_info = $lines['value'][(int)$product_option_id][$product_option_value_id] ?? [];

						if ($option_value_info) {
							if ($option_value_info['price_prefix'] == '+') {
								$option_price += $option_value_info['price'];
							} elseif ($option_value_info['price_prefix'] == '-') {
								$option_price -= $option_value_info['price'];
							}

							if ($option_value_info['points_prefix'] == '+') {
								$option_points += $option_value_info['points'];
							} elseif ($option_value_info['points_prefix'] == '-') {
								$option_points -= $option_value_info['points'];
							}

							if ($option_value_info['weight_prefix'] == '+') {
								$option_weight += $option_value_info['weight'];
							} elseif ($option_value_info['weight_prefix'] == '-') {
								$option_weight -= $option_value_info['weight'];
							}

							if (!$contents && !isset($fixed[$product_option_id]) && (float)$option_value_info['contents'] > 0) {
								$contents = ['contents' => $option_value_info['contents'], 'contents_unit' => $option_value_info['contents_unit']];
							}

							if ($option_value_info['subtract'] && (!$option_value_info['quantity'] || ($option_value_info['quantity'] < $lines['wanted'][$product_option_value_id]))) {
								$stock_status = false;
							}

							$option_data[] = [
								'product_option_id'       => $product_option_id,
								'product_option_value_id' => $product_option_value_id,
								'value'                   => $option_value_info['name']
							] + $option_info + $option_value_info;
						}
					}
				} elseif ($option_info['type'] == 'text' || $option_info['type'] == 'textarea' || $option_info['type'] == 'file' || $option_info['type'] == 'date' || $option_info['type'] == 'datetime' || $option_info['type'] == 'time') {
					$option_data[] = [
						'product_option_id'       => $product_option_id,
						'product_option_value_id' => 0,
						'option_value_id'         => 0,
						'value'                   => $value,
						'quantity'                => 0,
						'subtract'                => 0,
						'price'                   => 0,
						'price_prefix'            => '',
						'points'                  => 0,
						'points_prefix'           => '',
						'weight'                  => 0,
						'weight_prefix'           => ''
					] + $option_info;
				}
			}
		}

		// All lines of the same product together, whatever their options
		$product_total = $lines['total'][(int)$cart['product_id']];

		$price = $product_info['price'] + $option_price;

		$subscription_data = [];

		$subscription_info = $lines['subscription'][(int)$cart['product_id']][(int)$cart['subscription_plan_id']] ?? [];

		if ($subscription_info) {
			$subscription_data = ['remaining' => $subscription_info['duration']] + $subscription_info;

			// Set the new price if is subscription product
			$price = $subscription_info['price'];

			if ($subscription_info['trial_status']) {
				$price = $subscription_info['trial_price'];
			}
		}

		// Product Discounts
		foreach ($lines['discount'][(int)$cart['product_id']] ?? [] as $discount) {
			if ($discount['quantity'] > $product_total) {
				continue;
			}

			if ($discount['type'] == 'F') {
				// Fixed Price
				$price = $discount['price'] + $option_price;
			} elseif ($discount['type'] == 'P') {
				// Percentage
				$price -= ($price * ($discount['price'] / 100));
			} elseif ($discount['type'] == 'S') {
				// Subtract
				$price -= $discount['price'];
			}

			break;
		}

		// Stock
		if (!$product_info['quantity'] || ($product_info['quantity'] < $product_total)) {
			$stock_status = false;
		}

		// Minimum Quantity
		if ($product_info['minimum'] > $product_total) {
			$minimum = false;
		} else {
			$minimum = true;
		}

		$line = [
			'cart_id'        => $cart['cart_id'],
			'option'         => $option_data,
			'subscription'   => $subscription_data,
			'download'       => $lines['download'][(int)$cart['product_id']] ?? [],
			'quantity'       => $cart['quantity'],
			'minimum_status' => $minimum,
			'stock'          => $stock,
			'stock_status'   => $stock_status,
			'stock_checkout' => $this->isStockCheckout((int)$product_info['stock_status_id']),
			'price'          => $price,
			'total'          => $price * $cart['quantity'],
			'reward'         => ($lines['reward'][(int)$cart['product_id']] ?? 0) * $cart['quantity'],
			'points'         => $product_info['points'] ? ($product_info['points'] + $option_points) * $cart['quantity'] : 0,
			'weight'         => ($product_info['weight'] + $option_weight) * $cart['quantity']
		] + $contents + $product_info;

		// Use with order editor and subscriptions
		if ($cart['override']) {
			$override = json_decode($cart['override']);
		} else {
			$override = [];
		}

		foreach ($override as $key => $value) {
			$line[$key] = $value;
		}

		return $line;
	}

	/**
	 * What a cart line was ordered with: the options the customer chose and the fixed ones of a variant
	 *
	 * @param array<string, mixed> $cart         the cart record
	 * @param array<string, mixed> $product_info the product record
	 *
	 * @return array<int, mixed> value by product option ID
	 */
	private function options(array $cart, array $product_info): array {
		return array_replace((array)json_decode(!empty($cart['option']) ? $cart['option'] : '{}', true), $this->fixed($product_info));
	}

	/**
	 * The options that a variant is fixed to. The customer does not choose them.
	 *
	 * @param array<string, mixed> $product_info the product record
	 *
	 * @return array<int, mixed> value by product option ID
	 */
	private function fixed(array $product_info): array {
		$variant = (array)json_decode(!empty($product_info['variant']) ? $product_info['variant'] : '{}', true);
		$override = (array)json_decode(!empty($product_info['override']) ? $product_info['override'] : '{}', true);

		return array_filter(array_intersect_key($variant, (array)($override['variant'] ?? [])));
	}

	/**
	 * Everything the lines of a cart need, with one query for each kind of record instead of several for each line.
	 * The cart is on every page.
	 *
	 * @param array<int, array<string, mixed>> $carts the cart records
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private function lines(array $carts): array {
		$lines = ['product' => [], 'option' => [], 'value' => [], 'wanted' => [], 'subscription' => [], 'discount' => [], 'reward' => [], 'download' => [], 'total' => []];

		foreach ($carts as $cart) {
			$lines['total'][(int)$cart['product_id']] = ($lines['total'][(int)$cart['product_id']] ?? 0) + $cart['quantity'];
		}

		if (!$lines['total']) {
			return $lines;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$product_ids = implode(',', array_keys($lines['total']));

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_store` `p2s` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`p2s`.`product_id` = `p`.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id`) WHERE `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `p2s`.`product_id` IN (" . $product_ids . ") AND `pd`.`language_id` = '" . $language_id . "' AND `p`.`date_available` <= NOW() AND `p`.`status` = '1'");

		foreach ($query->rows as $row) {
			$lines['product'][(int)$row['product_id']] = $row;
		}

		if ($this->order === null && $this->feature && !$this->feature->on('subscription')) {
			$lines['closed'] = array_column($this->db->query("SELECT DISTINCT `ps`.`product_id` FROM `" . DB_PREFIX . "product_subscription` `ps` INNER JOIN `" . DB_PREFIX . "subscription_plan` `sp` ON (`sp`.`subscription_plan_id` = `ps`.`subscription_plan_id`) WHERE `ps`.`product_id` IN (" . $product_ids . ") AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `sp`.`status` = '1'")->rows, 'product_id', 'product_id');
		}

		// The options of all lines. Whether they belong to the product and to each other is checked by how they are filed.
		$option_ids = [];
		$value_ids = [];

		foreach ($carts as $cart) {
			$product_info = $lines['product'][(int)$cart['product_id']] ?? [];

			if (!$product_info) {
				continue;
			}

			foreach ($this->options($cart, $product_info) as $product_option_id => $value) {
				$option_ids[(int)$product_option_id] = true;

				// A list is from checkboxes. Its (int) is asked for as well: that is how a select reads it.
				foreach (is_array($value) ? array_filter($value, 'is_scalar') : [] as $product_option_value_id) {
					$value_ids[(int)$product_option_value_id] = true;
				}

				$value_ids[(int)$value] = true;
			}
		}

		if ($option_ids) {
			$query = $this->db->query("SELECT `po`.`product_option_id`, `po`.`option_id`, `od`.`name`, `o`.`type`, `po`.`product_id` FROM `" . DB_PREFIX . "product_option` `po` LEFT JOIN `" . DB_PREFIX . "option` `o` ON (`po`.`option_id` = `o`.`option_id`) LEFT JOIN `" . DB_PREFIX . "option_description` `od` ON (`o`.`option_id` = `od`.`option_id`) WHERE `po`.`product_option_id` IN (" . implode(',', array_keys($option_ids)) . ") AND `od`.`language_id` = '" . $language_id . "'");

			foreach ($query->rows as $row) {
				$lines['option'][(int)$row['product_id']][(int)$row['product_option_id']] = array_diff_key($row, ['product_id' => '']);
			}

			$query = $this->db->query("SELECT `pov`.`option_value_id`, `ovd`.`name`, `pov`.`quantity`, `pov`.`subtract`, `pov`.`price`, `pov`.`price_prefix`, `pov`.`points`, `pov`.`points_prefix`, `pov`.`weight`, `pov`.`weight_prefix`, `pov`.`contents`, `pov`.`contents_unit`, `pov`.`product_option_id`, `pov`.`product_option_value_id` FROM `" . DB_PREFIX . "product_option_value` `pov` INNER JOIN `" . DB_PREFIX . "option_value` `ov` ON (`pov`.`option_value_id` = `ov`.`option_value_id`) INNER JOIN `" . DB_PREFIX . "option_value_description` `ovd` ON (`ov`.`option_value_id` = `ovd`.`option_value_id`) WHERE `pov`.`product_option_value_id` IN (" . implode(',', array_keys($value_ids)) . ") AND `ovd`.`language_id` = '" . $language_id . "'");

			foreach ($query->rows as $row) {
				$lines['value'][(int)$row['product_option_id']][(int)$row['product_option_value_id']] = array_diff_key($row, ['product_option_id' => '', 'product_option_value_id' => '']);
			}

			// Lines that differ in another option take from the same stock of a size
			foreach ($carts as $cart) {
				$product_info = $lines['product'][(int)$cart['product_id']] ?? [];

				if (!$product_info) {
					continue;
				}

				$product_id = (int)($product_info['master_id'] ?: $cart['product_id']);

				foreach ($this->options($cart, $product_info) as $product_option_id => $value) {
					$type = $lines['option'][$product_id][(int)$product_option_id]['type'] ?? '';

					if ($type == 'select' || $type == 'radio') {
						$chosen = [(int)$value];
					} elseif ($type == 'checkbox' && is_array($value)) {
						$chosen = array_unique(array_map('intval', array_filter($value, 'is_scalar')));
					} else {
						continue;
					}

					foreach ($chosen as $product_option_value_id) {
						if (isset($lines['value'][(int)$product_option_id][$product_option_value_id])) {
							$lines['wanted'][$product_option_value_id] = ($lines['wanted'][$product_option_value_id] ?? 0) + max(0, (int)$cart['quantity']);
						}
					}
				}
			}
		}

		$plan_ids = array_filter(array_unique(array_map('intval', array_column($carts, 'subscription_plan_id'))));

		if ($plan_ids) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_subscription` `ps` LEFT JOIN `" . DB_PREFIX . "subscription_plan` `sp` ON (`ps`.`subscription_plan_id` = `sp`.`subscription_plan_id`) LEFT JOIN `" . DB_PREFIX . "subscription_plan_description` `spd` ON (`sp`.`subscription_plan_id` = `spd`.`subscription_plan_id`) WHERE `ps`.`product_id` IN (" . $product_ids . ") AND `ps`.`subscription_plan_id` IN (" . implode(',', $plan_ids) . ") AND `ps`.`customer_group_id` = '" . $customer_group_id . "' AND `spd`.`language_id` = '" . $language_id . "' AND `sp`.`status` = '1'");

			foreach ($query->rows as $row) {
				$lines['subscription'][(int)$row['product_id']][(int)$row['subscription_plan_id']] = $row;
			}
		}

		// The best discount comes first: the largest quantity that is reached, then the sale price before the price of the customer
		// group, as the product page shows it, then priority and price
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_discount` WHERE `product_id` IN (" . $product_ids . ") AND `customer_group_id` = '" . $customer_group_id . "' AND ((`date_start` = '0000-00-00' OR `date_start` < NOW()) AND (`date_end` = '0000-00-00' OR `date_end` > NOW())) ORDER BY `quantity` DESC, `special` DESC, `priority` ASC, `price` ASC");

		foreach ($query->rows as $row) {
			$lines['discount'][(int)$row['product_id']][] = $row;
		}

		$query = $this->db->query("SELECT `product_id`, `points` FROM `" . DB_PREFIX . "product_reward` WHERE `product_id` IN (" . $product_ids . ") AND `customer_group_id` = '" . $customer_group_id . "'");

		foreach ($query->rows as $row) {
			$lines['reward'][(int)$row['product_id']] ??= $row['points'];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_to_download` `p2d` LEFT JOIN `" . DB_PREFIX . "download` `d` ON (`p2d`.`download_id` = `d`.`download_id`) LEFT JOIN `" . DB_PREFIX . "download_description` `dd` ON (`d`.`download_id` = `dd`.`download_id`) WHERE `p2d`.`product_id` IN (" . $product_ids . ") AND `dd`.`language_id` = '" . $language_id . "'");

		foreach ($query->rows as $row) {
			$lines['download'][(int)$row['product_id']][] = $row;
		}

		return $lines;
	}

	/**
	 * Add
	 *
	 * @param int                  $product_id           primary key of the product record
	 * @param int                  $quantity
	 * @param array<string, mixed> $option
	 * @param int                  $subscription_plan_id primary key of the subscription plan record
	 * @param array<string, mixed> $override
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->cart->add($product_id, $quantity, $option, $subscription_plan_id, $override);
	 */
	public function add(int $product_id, int $quantity = 1, array $option = [], int $subscription_plan_id = 0, array $override = []): void {
		$quantity = min(max(1, $quantity), 1000000);

		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "cart` WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "' AND `product_id` = '" . (int)$product_id . "' AND `subscription_plan_id` = '" . (int)$subscription_plan_id . "' AND `option` = '" . $this->db->escape(json_encode($option)) . "'");

		if (!$query->row['total']) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "cart` SET `store_id` = '" . (int)$this->config->get('config_store_id') . "', `customer_id` = '" . (int)$this->customer->getId() . "', `session_id` = '" . $this->db->escape($this->session->getId()) . "', `product_id` = '" . (int)$product_id . "', `subscription_plan_id` = '" . (int)$subscription_plan_id . "', `option` = '" . $this->db->escape(json_encode($option)) . "', `quantity` = '" . (int)$quantity . "', `override` = '" . $this->db->escape(json_encode($override)) . "', `date_added` = NOW()");
		} else {
			$this->db->query("UPDATE `" . DB_PREFIX . "cart` SET `quantity` = (`quantity` + " . (int)$quantity . ") WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "' AND `product_id` = '" . (int)$product_id . "' AND `subscription_plan_id` = '" . (int)$subscription_plan_id . "' AND `option` = '" . $this->db->escape(json_encode($option)) . "'");
		}

		$this->data = [];
		$this->loaded = '';
	}

	/**
	 * Update
	 *
	 * @param int $cart_id  primary key of the cart record
	 * @param int $quantity
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->cart->update($cart_id, $quantity);
	 */
	public function update(int $cart_id, int $quantity): void {
		// A cart line is never zero or negative: that would lower the order total
		$quantity = min(max(1, $quantity), 1000000);

		$this->db->query("UPDATE `" . DB_PREFIX . "cart` SET `quantity` = '" . (int)$quantity . "' WHERE `cart_id` = '" . (int)$cart_id . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "'");

		$this->data = [];
		$this->loaded = '';
	}

	/**
	 * Has
	 *
	 * @param int $cart_id primary key of the cart record
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->has($cart_id);
	 */
	public function has(int $cart_id): bool {
		return isset($this->data[$cart_id]);
	}

	/**
	 * Remove
	 *
	 * @param int $cart_id primary key of the cart record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $cart = $this->cart->remove($cart_id);
	 */
	public function remove(int $cart_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cart` WHERE `cart_id` = '" . (int)$cart_id . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "'");

		unset($this->data[$cart_id]);
	}

	/**
	 * Clear
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->cart->clear();
	 */
	public function clear(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cart` WHERE `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `customer_id` = '" . (int)$this->customer->getId() . "' AND `session_id` = '" . $this->db->escape($this->session->getId()) . "'");

		$this->data = [];
	}

	/**
	 * Get Subscriptions
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @example
	 *
	 * $subscriptions = $this->cart->getSubscriptions();
	 */
	public function getSubscriptions(): array {
		$product_data = [];

		foreach ($this->getProducts() as $value) {
			if ($value['subscription']) {
				$product_data[] = $value;
			}
		}

		return $product_data;
	}

	/**
	 * Get Weight
	 *
	 * @return float
	 *
	 * @example
	 *
	 * $weight = $this->cart->getWeight();
	 */
	public function getWeight(): float {
		$weight = 0;

		foreach ($this->getProducts() as $product) {
			if ($product['shipping']) {
				$weight += $this->weight->convert($product['weight'], $product['weight_class_id'], $this->config->get('config_weight_class_id'));
			}
		}

		return $weight;
	}

	/**
	 * Get Sub Total
	 *
	 * @return float
	 *
	 * @example
	 *
	 * $sub_total = $this->cart->getSubTotal();
	 */
	public function getSubTotal(): float {
		$total = 0;

		foreach ($this->getProducts() as $product) {
			$total += $product['total'];
		}

		return $total;
	}

	/**
	 * Get Taxes
	 *
	 * @return array<int, float>
	 *
	 * @example
	 *
	 * $taxes = $this->cart->getTaxes();
	 */
	public function getTaxes(): array {
		$tax_data = [];

		foreach ($this->getProducts() as $product) {
			if ($product['tax_class_id']) {
				$tax_rates = $this->tax->getRates($product['price'], $product['tax_class_id']);

				foreach ($tax_rates as $tax_rate) {
					if ($tax_rate['type'] == 'P') {
						$quantity = $product['quantity'];
					} else {
						$quantity = 1;
					}
					if (!isset($tax_data[$tax_rate['tax_rate_id']])) {
						$tax_data[$tax_rate['tax_rate_id']] = ($tax_rate['amount'] * $quantity);
					} else {
						$tax_data[$tax_rate['tax_rate_id']] += ($tax_rate['amount'] * $quantity);
					}
				}
			}
		}

		return $tax_data;
	}

	/**
	 * Get Total
	 *
	 * @return float
	 *
	 * @example
	 *
	 * $total = $this->cart->getTotal();
	 */
	public function getTotal(): float {
		$total = 0;

		foreach ($this->getProducts() as $product) {
			$total += $this->tax->calculate($product['price'], $product['tax_class_id'], $this->config->get('config_tax')) * $product['quantity'];
		}

		return $total;
	}

	/**
	 * Count Products
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $count_products = $this->cart->countProducts();
	 */
	public function countProducts(): int {
		$product_total = 0;

		$products = $this->getProducts();

		foreach ($products as $product) {
			$product_total += $product['quantity'];
		}

		return $product_total;
	}

	/**
	 * Has Products
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasProducts();
	 */
	public function hasProducts(): bool {
		return (bool)count($this->getProducts());
	}

	/**
	 * Has Subscription
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasSubscription();
	 */
	public function hasSubscription(): bool {
		return (bool)count($this->getSubscriptions());
	}

	/**
	 * Has Stock
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasStock();
	 */
	public function hasStock(): bool {
		foreach ($this->getProducts() as $product) {
			if (!$product['stock_status']) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Has Order Stock
	 *
	 * Can the cart be ordered as far as stock goes? True when everything is in stock, or when what is missing
	 * has a stock status that takes orders.
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasOrderStock();
	 */
	public function hasOrderStock(): bool {
		foreach ($this->getProducts() as $product) {
			if (!$product['stock_status'] && !$product['stock_checkout']) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Is Stock Checkout
	 *
	 * Do products with this stock status take orders when there is not enough stock? The status decides,
	 * or the store's Stock Checkout setting when the status has no choice of its own.
	 *
	 * @param int $stock_status_id
	 *
	 * @return bool
	 */
	public function isStockCheckout(int $stock_status_id): bool {
		if (!isset($this->stock_checkout[$stock_status_id])) {
			$query = $this->db->query("SELECT `checkout` FROM `" . DB_PREFIX . "stock_status` WHERE `stock_status_id` = '" . (int)$stock_status_id . "' LIMIT 1");

			$this->stock_checkout[$stock_status_id] = (int)($query->row['checkout'] ?? 0);
		}

		return match ($this->stock_checkout[$stock_status_id]) {
			1       => true,
			2       => false,
			default => (bool)$this->config->get('config_stock_checkout')
		};
	}

	/**
	 * Has Minimum
	 *
	 * Check if any products have a minimum order quantity amount and do not meet the requirement
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasMinimum();
	 */
	public function hasMinimum(): bool {
		foreach ($this->getProducts() as $product) {
			if (!$product['minimum_status']) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Has Shipping
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasShipping();
	 */
	public function hasShipping(): bool {
		foreach ($this->getProducts() as $product) {
			if ($product['shipping']) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Has Download
	 *
	 * @return bool
	 *
	 * @example
	 *
	 * $cart = $this->cart->hasDownload();
	 */
	public function hasDownload(): bool {
		foreach ($this->getProducts() as $product) {
			if ($product['download']) {
				return true;
			}
		}

		return false;
	}
}
