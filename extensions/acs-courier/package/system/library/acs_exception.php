<?php
namespace Fcommerce\System\Library\Extension\AcsCourier;
/**
 * Class AcsException
 *
 * $uncertain is true when no clear answer came back from ACS: the request may still have been carried out there.
 *
 * @package Fcommerce\System\Library\Extension\AcsCourier
 */
class AcsException extends \RuntimeException {
	/**
	 * Constructor
	 *
	 * @param string $message
	 * @param bool   $uncertain
	 */
	public function __construct(string $message, public readonly bool $uncertain = false) {
		parent::__construct($message);
	}
}
