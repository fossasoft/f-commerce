<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Attribute Group
 *
 * /v1/attribute-groups
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class AttributeGroup extends Named {
	protected const TABLE = 'attribute_group';
	protected const LABEL = 'Attribute group';
	protected const USED = ['attribute' => 'attributes'];
}
