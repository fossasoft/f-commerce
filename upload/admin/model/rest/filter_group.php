<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Filter Group
 *
 * /v1/filter-groups
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class FilterGroup extends Named {
	protected const TABLE = 'filter_group';
	protected const LABEL = 'Filter group';
	protected const USED = ['filter' => 'filters'];
}
