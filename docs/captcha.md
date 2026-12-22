# Captcha: Google reCAPTCHA and Cloudflare Turnstile

f-commerce comes with two captcha extensions, ready to use. Both protect shop forms and the admin login. Pick one.

| | Google reCAPTCHA | Cloudflare Turnstile |
|---|---|---|
| Get keys at | [google.com/recaptcha/admin](https://www.google.com/recaptcha/admin) | Cloudflare dashboard > Turnstile |
| Types | v2 checkbox, v2 invisible, v3 score | Managed widget (most visitors never click) |
| Options | theme, lowest v3 score | theme, size, appearance |

## Turn it on

1. Get a site key and a secret key for your shop's domain. For reCAPTCHA, choose the same type you will pick in f-commerce: v2 keys do not work with v3.
2. In the admin, open **Extensions > Extensions**, choose the **Captcha** type, and install **Google reCAPTCHA** or **Cloudflare Turnstile**.
3. Edit it: turn **Status** on, paste both keys, choose the options and **Save**. The secret key is never shown again. Leave the field empty later to keep it.
4. Press **Test**: solve the widget and press **Check**. f-commerce sends the answer to Google or Cloudflare with your secret key, exactly like a real form. Fix the keys if it fails.
5. Open **System > Settings > Option > Captcha**, choose the extension and tick the pages to protect.

## Pages it can protect

- Shop: register, guest checkout, product reviews, blog comments, returns, contact, customer login, customer forgotten password.
- Admin: login and forgotten password.

The extension page has a **Where it is used** card that lists the pages ticked right now.

## What is checked

The answer from the visitor's browser is sent to the provider over HTTPS from your server. f-commerce refuses the form when:

- the answer is missing, wrong, expired or already used;
- it was made on another domain;
- it was made for another form (v3 and Turnstile tell which action the token is for);
- the v3 score is below your lowest score (0.5 is a good start).

If the provider cannot be reached, the form is refused and the reason is written to the error log.

## Locked out of the admin

A wrong key on the admin login can lock everyone out. Add this line to `admin/config.php`:

```php
define('FC_ADMIN_CAPTCHA', false);
```

Log in, fix the keys, and remove the line again. It turns the captcha off on the admin pages only.

With SSH access, `php fc captcha disable --admin-only` does the same without editing files. See [command line](cli.md#captcha-google-recaptcha-and-cloudflare-turnstile).

## Testing on your own computer

Both providers publish test keys that always pass:

- reCAPTCHA v2: site key `6LeIxAcTAAAAAJcZVRqyHMUAKThbAgXvNa-ua4o`, secret key `6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe`.
- Turnstile: site key `1x00000000000000000000AA`, secret key `1x0000000000000000000000000000000AA`.

Never use test keys on a live shop: they let every robot through.
