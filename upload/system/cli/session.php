<?php
namespace Fcommerce\System\Cli;
/**
 * Class Session
 *
 * The session of a command: kept in memory only, gone when the command ends.
 *
 * @package Fcommerce\System\Cli
 */
class Session {
	/**
	 * @var array<string, mixed>
	 */
	public array $data = [];

	/**
	 * @var string
	 */
	private string $session_id;

	public function __construct() {
		$this->session_id = bin2hex(random_bytes(16));
	}

	public function getId(): string {
		return $this->session_id;
	}

	public function start(string $session_id = ''): string {
		return $this->session_id;
	}

	public function regenerate(): string {
		$this->session_id = bin2hex(random_bytes(16));

		return $this->session_id;
	}

	public function close(): void {}

	public function destroy(): void {
		$this->data = [];
	}

	public function gc(): void {}
}
