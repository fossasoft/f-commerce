<?php
namespace Fcommerce\Admin\Controller\Extension;
/**
 * Class Payment Rule
 *
 * Payment rules, shown under the payment methods in Extensions > Manage extensions.
 *
 * @package Fcommerce\Admin\Controller\Extension
 */
class PaymentRule extends ShippingRule {
	protected const TYPE = 'payment';
	protected const ROUTE = 'extension/payment_rule';
}
