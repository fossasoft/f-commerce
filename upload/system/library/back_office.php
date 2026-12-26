<?php
namespace Fcommerce\System\Library;

use Fcommerce\System\Engine\Registry;

/**
 * Class BackOffice
 *
 * The admin application for a scheduled task. These run in the shop, and what they need may be in the admin: its models, texts and events.
 *
 * $admin = \Fcommerce\System\Library\BackOffice::open($this->registry);
 * $admin->get('load')->model('catalog/product');
 *
 * It has no pages and nobody is logged in: say in whose name something is done with BackOffice::user().
 *
 * @package Fcommerce\System\Library
 */
class BackOffice {
	/**
	 * What both use
	 */
	private const SHARED = ['autoloader', 'db', 'log', 'cache', 'request'];

	/**
	 * @param Registry $shop of the application that runs now
	 *
	 * @return Registry of the admin, or the same one when that is what runs
	 */
	public static function open(Registry $shop): Registry {
		if ($shop->get('config')->get('application') == 'Admin') {
			return $shop;
		}

		// Somebody may have given the folder another name
		$folder = \Fcommerce\System\Cli\Kernel::findAdmin(dirname(DIR_SYSTEM) . '/');

		// The admin's names for the address and the folder of the shop
		if (!defined('HTTP_CATALOG')) {
			define('HTTP_CATALOG', HTTP_SERVER);
		}

		if (!defined('DIR_CATALOG')) {
			define('DIR_CATALOG', DIR_APPLICATION);
		}

		$registry = new Registry();

		foreach (self::SHARED as $name) {
			$registry->set($name, $shop->get($name));
		}

		$registry->get('autoloader')->register('Fcommerce\Admin', $folder);

		$config = new \Fcommerce\System\Engine\Config();
		$config->addPath(DIR_CONFIG);

		// The same start as on the command line
		foreach (['default', 'admin', 'cli'] as $name) {
			$config->load($name);
		}

		$config->set('application', 'Admin');
		$config->set('directory_language', $folder . 'language/');

		$event = new \Fcommerce\System\Engine\Event($registry);

		foreach ((array)$config->get('action_event') as $trigger => $actions) {
			foreach ($actions as $priority => $action) {
				$event->register($trigger, new \Fcommerce\System\Engine\Action($action), $priority);
			}
		}

		$template = new Template($config->get('template_engine'));
		$template->addPath($folder . 'view/template/');

		$language = new Language($config->get('language_code'));
		$language->addPath($folder . 'language/');
		$language->load('default');

		foreach ([
			'config'   => $config,
			'event'    => $event,
			'factory'  => new \Fcommerce\System\Engine\Factory($registry),
			'load'     => new \Fcommerce\System\Engine\Loader($registry),
			'response' => new Response(),
			'template' => $template,
			'language' => $language,
			'url'      => new Url($config->get('site_url')),
			'document' => new Document(),
			'session'  => new \Fcommerce\System\Cli\Session()
		] as $name => $object) {
			$registry->set($name, $object);
		}

		foreach ($config->get('action_pre_action') as $action) {
			$args = [];
			$result = (new \Fcommerce\System\Engine\Action($action))->execute($registry, $args);

			if ($result instanceof \Exception) {
				throw $result;
			}
		}

		self::user($registry, 0);

		return $registry;
	}

	/**
	 * In whose name something is done
	 *
	 * @param Registry $registry of the admin
	 * @param int      $user_id  0 for nobody: without any rights
	 *
	 * @return Cart\User
	 */
	public static function user(Registry $registry, int $user_id): Cart\User {
		$session = new \Fcommerce\System\Cli\Session();

		// Not a visit: the address where this user was last stays
		$session->data = ['task' => true] + ($user_id ? ['user_id' => $user_id] : []);

		$now = $registry->get('session');

		$registry->set('session', $session);

		$user = new Cart\User($registry);

		$registry->set('session', $now ?? $session);
		$registry->set('user', $user);

		return $user;
	}
}
