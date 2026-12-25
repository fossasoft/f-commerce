<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Attribute
 *
 * php fc attribute list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class Attribute extends \Fcommerce\System\Cli\Named {
	protected const MODEL = 'rest/attribute';
	protected const ROUTE = 'catalog/attribute';
	protected const ONE = 'attribute';
	protected const MANY = 'attributes of products, such as Material';
	protected const FIELDS = ['group_id', 'sort_order'];
}
