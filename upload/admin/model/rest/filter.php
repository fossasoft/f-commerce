<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Filter
 *
 * /v1/filters. A filter that is deleted is taken off its products and categories, the same as in the admin.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Filter extends Named {
	protected const TABLE = 'filter';
	protected const LABEL = 'Filter';
	protected const GROUP = 'filter_group';
}
