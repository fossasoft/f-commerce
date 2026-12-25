<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Filter Group
 *
 * php fc filter-group list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class FilterGroup extends \Fcommerce\System\Cli\Named {
	protected const MODEL = 'rest/filter_group';
	protected const ROUTE = 'catalog/filter_group';
	protected const ONE = 'group of filters';
	protected const MANY = 'groups of filters';
	protected const FIELDS = ['sort_order'];
}
