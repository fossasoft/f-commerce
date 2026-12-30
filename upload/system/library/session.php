<?php
/**
 * @package		f-commerce
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 */
namespace Fcommerce\System\Library;
/**
 * Class Session
 */
class Session {
	/**
	 * @var \Fcommerce\System\Engine\Registry
	 */
	private \Fcommerce\System\Engine\Registry $registry;
	/**
	 * @var object
	 */
	protected object $adaptor;
	/**
	 * @var string
	 */
	protected string $session_id;
	/**
	 * @var array<mixed>
	 */
	public array $data = [];
	/**
	 * @var bool deleted, so there is nothing to write unless something new was put in it
	 */
	private bool $destroyed = false;

	/**
	 * @var array<string, mixed> cookie name and options, set by startFromCookie()
	 */
	protected array $cookie = [];

	/**
	 * Constructor
	 *
	 * @param string                           $adaptor
	 * @param \Fcommerce\System\Engine\Registry $registry
	 */
	public function __construct(string $adaptor, \Fcommerce\System\Engine\Registry $registry) {
		$this->registry = $registry;

		$class = 'Fcommerce\System\Library\Session\\' . $adaptor;

		if (class_exists($class)) {
			$this->adaptor = new $class($registry);
			register_shutdown_function([&$this, 'close']);
			register_shutdown_function([&$this, 'gc']);
		} else {
			throw new \Exception('Error: Could not load session adaptor ' . $adaptor . ' session!');
		}
	}

	/**
	 * Get Session ID
	 *
	 * @return string
	 */
	public function getId(): string {
		return $this->session_id;
	}

	/**
	 * Start
	 *
	 * Starts a session.
	 *
	 * @param string $session_id
	 *
	 * @return string returns the current session ID
	 */
	public function start(string $session_id = ''): string {
		// A malformed ID gets a new one instead of an error page
		if (!$session_id || !preg_match('/^[a-zA-Z0-9,\-]{22,52}$/', $session_id)) {
			$session_id = self::newId();
		}

		$this->session_id = $session_id;
		$this->destroyed = false;

		$this->data = $this->adaptor->read($session_id);

		return $session_id;
	}

	/**
	 * Start from the browser's cookie. An ID the server does not know is replaced, so nobody can choose
	 * a session ID for someone else (session fixation).
	 *
	 * @param mixed                $session_id the cookie value
	 * @param string               $name       the cookie name, to send the cookie again after regenerate()
	 * @param array<string, mixed> $option     the cookie options
	 *
	 * @return string
	 */
	public function startFromCookie($session_id, string $name = '', array $option = []): string {
		$this->cookie = $name !== '' ? ['name' => $name, 'option' => $option] : [];

		$this->start(is_string($session_id) ? $session_id : '');

		if (!$this->data) {
			$this->session_id = self::newId();
		}

		return $this->session_id;
	}

	/**
	 * Give the session a new ID and keep its data. Call it when someone logs in or out.
	 *
	 * @return string the new ID
	 */
	public function regenerate(): string {
		$old = $this->session_id;

		$this->adaptor->destroy($old);

		$this->session_id = self::newId();

		// Cart lines belong to the session ID: move them, so a guest keeps the cart when logging in or registering
		if ($old !== '' && defined('DB_PREFIX') && $this->registry->has('db')) {
			try {
				$db = $this->registry->get('db');
				$db->query("UPDATE `" . DB_PREFIX . "cart` SET `session_id` = '" . $db->escape($this->session_id) . "' WHERE `session_id` = '" . $db->escape($old) . "'");
			} catch (\Throwable $e) {
				// A shop without a cart table (the installer) has nothing to move
			}
		}

		if ($this->cookie && !headers_sent()) {
			setcookie($this->cookie['name'], $this->session_id, $this->cookie['option']);
		}

		return $this->session_id;
	}

	/**
	 * A new random session ID (128 bits)
	 *
	 * @return string
	 */
	private static function newId(): string {
		return bin2hex(random_bytes(16));
	}

	/**
	 * Close
	 *
	 * Writes the session data to storage
	 *
	 * @return void
	 */
	public function close(): void {
		if ($this->destroyed && !$this->data) {
			return;
		}

		$this->adaptor->write($this->session_id, $this->data);
	}

	/**
	 * Destroy
	 *
	 * Deletes the current session from storage
	 *
	 * @return void
	 */
	public function destroy(): void {
		$this->data = [];
		$this->destroyed = true;

		$this->adaptor->destroy($this->session_id);
	}

	/**
	 * GC
	 *
	 * Garbage Collection
	 *
	 * @return void
	 */
	public function gc(): void {
		$this->adaptor->gc();
	}
}
