# Emails

**Design > Emails** has every email that the shop sends: orders and each of their statuses, returns, withdrawals, accounts, passwords, credit, affiliates, personal data, and the messages to you and to the users of the admin. Change the subject and the text of the ones you want. The others stay as they are.

## Change an email

1. Open **Design > Emails** and click the email.
2. Choose a language. Each language has its own text.
3. Write the subject and the text. It starts with the standard text.
4. Click a value on the right, such as `{firstname}`, to put it where the cursor is.
5. **Preview** shows the email with example values. **Send me a test** sends it to the email address of your admin user.
6. Save.

**Standard text** deletes your text and brings back the one of f-commerce.

## One status, one text

The emails about orders, returns and withdrawals can have a text for each status. Open **Order update** and choose **Shipped** at the top: what you write there goes out only with that status. A status without a text of its own uses the one under **All statuses**, and without that one the standard email.

The customer gets an update when you tick **Notify Customer** in the order, or when an extension such as a courier does it. What you write in the comment, for example the tracking number, is `{comment}`.

## Values

| | |
|---|---|
| `{firstname}`, `{order_id}`, `{order_total}` … | What each email knows is next to its text, with an example |
| `{products_table}`, `{addresses_table}`, `{order_table}` … | Ready parts: a whole table at once |
| `{store}`, `{store_url}`, `{store_email}`, `{store_telephone}`, `{store_address}`, `{shop_logo}`, `{date}`, `{year}` | In every email |

To show something only sometimes:

```
{if comment}Your tracking number: {comment}{else}We send you the tracking number soon.{/if}
```

`{if not comment}` is the other way round.

## The frame

Your logo above the text, and your name, address and email below it. **Frame**, at the end of the list, changes it for all your emails at once. A switch under each text leaves it out. The standard emails do not have it.

## What the shop looks after

- Some emails need something: the link in **New password**, the code in **Security code**, the details in **Withdrawal received**. The page does not save a text without it.
- After the text of a **New order** come the details of your company and the terms of the order, when they are on in [System > EU law](legal.md).
- If a text cannot be used, the standard email goes out and the reason is in the error log. No email is lost.
- Emails to you are in the language of the admin when you have a text for it, and otherwise in the language of the customer.

Not on the page: newsletters, which you write in **Marketing > Mail**, and the notice of a [recall](legal.md#recalls), whose form is fixed by law. The shop does not send emails about subscriptions.

To open the page a user group needs `design/mail` in **System > Users > User Groups**. Groups that could change the settings or the translations got it with the update.

## For developers

`system/config/mail.php` lists the emails. The side and the template make the key, such as `catalog/mail/order_history`. An email that goes through `MailTemplate` uses the text of the shop, and the template of the theme when there is none:

```php
(new \Fcommerce\System\Library\MailTemplate($this->registry))->write($mail, 'mail/order_history', $data, $subject, [
	'language_id' => $language_id, 'store_id' => $store_id, 'variant' => $order_status_id
]);
```

An extension puts its emails on the page with `extension/<code>/system/config/mail.php`:

```php
return ['catalog/extension/gift_wrap/mail/wrapped' => [
	'group'   => 'order',
	'to'      => 'customer',
	'subject' => ['text_subject', ['store', 'order_id']],
	'values'  => ['firstname', 'lastname']
]];
```

Their names are `mail_wrapped` and `help_wrapped` in `extension/<code>/admin/language/en-gb/mail.php`. The keys are explained at the top of `system/config/mail.php`.

In a template, `{# edit #}` … `{# /edit #}` is the part that the merchant starts from, and `{# block: products_table #}` … `{# /block #}` is a ready part. The text of a merchant never runs as Twig.

A theme can have its own copy of an email of the shop, as of any other [template](themes.md#templates). Keep the comments in it: the ready parts then come from the copy, and those it does not have from the standard template.
