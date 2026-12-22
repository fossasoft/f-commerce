<?php
namespace Fcommerce\Admin\Controller\Extension\Fcommerce\Captcha;
/**
 * Class Turnstile
 *
 * Settings for Cloudflare Turnstile
 *
 * @package Fcommerce\Admin\Controller\Extension\Fcommerce\Captcha
 */
class Turnstile extends Google {
	protected const PROVIDER = 'turnstile';
}
