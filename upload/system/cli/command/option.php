<?php
namespace Fcommerce\System\Cli\Command;
/**
 * Class Option
 *
 * php fc option list | get | create | update | delete
 *
 * @package Fcommerce\System\Cli\Command
 */
class Option extends \Fcommerce\System\Cli\Named {
	protected const MODEL = 'rest/option';
	protected const ROUTE = 'catalog/option';
	protected const ONE = 'option';
	protected const MANY = 'options of products, such as Size';
	protected const FIELDS = ['type', 'validation', 'sort_order'];
}
