<?php
namespace Fcommerce\System\Library\Builder;
/**
 * Class Preview
 *
 * Who may see a page that is not published: staff who are logged in to the admin with the right to the Page Builder.
 * The address of a preview works only in the browser session it was made in.
 *
 * @package Fcommerce\System\Library\Builder
 */
class Preview {
	/**
	 * Ticket
	 *
	 * @param int    $page_id
	 * @param string $user_token of the admin session
	 *
	 * @return string for the address of the preview
	 */
	public static function ticket(int $page_id, string $user_token): string {
		return $page_id . '-' . hash_hmac('sha256', 'builder.' . $page_id, $user_token);
	}

	/**
	 * Open
	 *
	 * @param \Fcommerce\System\Engine\Registry $registry
	 *
	 * @return int the page this request may preview, or 0
	 */
	public static function open(\Fcommerce\System\Engine\Registry $registry): int {
		$ticket = $registry->get('request')->get['builder'] ?? '';

		if (!is_string($ticket) || $ticket === '' || !$registry->has('session')) {
			return 0;
		}

		$user_token = $registry->get('session')->data['user_token'] ?? '';

		if (!is_string($user_token) || $user_token === '') {
			return 0;
		}

		$page_id = (int)$ticket;

		if ($page_id < 1 || !hash_equals(self::ticket($page_id, $user_token), $ticket)) {
			return 0;
		}

		$user = new \Fcommerce\System\Library\Cart\User($registry);

		return $user->isLogged() && $user->hasPermission('access', 'design/page_builder') ? $page_id : 0;
	}
}
