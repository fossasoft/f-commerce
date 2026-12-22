<?php
namespace Fcommerce\Catalog\Controller\Extension\Fcommerce\Captcha;
/**
 * Class Turnstile
 *
 * Cloudflare Turnstile for the shop's forms. The work is done by \Fcommerce\System\Library\Captcha.
 *
 * @package Fcommerce\Catalog\Controller\Extension\Fcommerce\Captcha
 */
class Turnstile extends Google {
	protected const PROVIDER = 'turnstile';
}
