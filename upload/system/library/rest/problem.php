<?php
namespace Fcommerce\System\Library\Rest;
/**
 * Class Problem
 *
 * Thrown by REST resources. The API answers with the status and a JSON error:
 * {"error": {"code": "not_found", "message": "...", "fields": {...}}}
 *
 * @package Fcommerce\System\Library\Rest
 */
class Problem extends \Exception {
	/**
	 * @param int                   $status HTTP status
	 * @param string                $error  short machine name, such as not_found
	 * @param string                $message
	 * @param array<string, string> $fields field => what is wrong with it
	 */
	public function __construct(public int $status, public string $error, string $message, public array $fields = []) {
		parent::__construct($message, $status);
	}
}
