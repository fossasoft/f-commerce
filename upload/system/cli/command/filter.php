<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Filter
 *
 * php fc filter list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class Filter extends \Fcommerce\System\Cli\Named {
	protected const MODEL = 'rest/filter';
	protected const ROUTE = 'catalog/filter';
	protected const ONE = 'filter';
	protected const MANY = 'filters of the category pages';
	protected const FIELDS = ['group_id', 'sort_order'];
}
