<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Attribute Group
 *
 * php fc attribute-group list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class AttributeGroup extends \Fcommerce\System\Cli\Named {
	protected const MODEL = 'rest/attribute_group';
	protected const ROUTE = 'catalog/attribute_group';
	protected const ONE = 'group of attributes';
	protected const MANY = 'groups of attributes';
	protected const FIELDS = ['sort_order'];
}
