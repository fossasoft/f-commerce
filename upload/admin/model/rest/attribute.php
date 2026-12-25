<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Attribute
 *
 * /v1/attributes
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Attribute extends Named {
	protected const TABLE = 'attribute';
	protected const LABEL = 'Attribute';
	protected const GROUP = 'attribute_group';
	protected const USED = ['product_attribute' => 'products'];
}
