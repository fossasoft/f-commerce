<?php
namespace Fcommerce\System\Cli;
/**
 * Class Error
 *
 * A command failed for a reason the person can fix. The message is shown as "Error: ..." and the command exits with 1.
 *
 * @package Fcommerce\System\Cli
 */
class Error extends \RuntimeException {
}
