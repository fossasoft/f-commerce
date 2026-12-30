<?php
/**
 * The emails of the shop that Design > Emails can change. The key is the side that sends it, "catalog" or "admin", and its template.
 *
 *   group     where it is on the page: order, customer, affiliate, privacy, shop, user or frame
 *   to        who gets it: customer, shop or user (somebody who works in the admin)
 *   variant   it can have its own text for each order_status, return_status, withdrawal_status or import result
 *   language  the language file with its texts, when it is not the one with the name of the template
 *   subject   key of the subject, the values that go in it, and optionally what comes around it
 *   subjects  the same for each variant that has a subject of its own
 *   texts     texts with a value in them: key, and the names of the values
 *   alias     a better name for a value that is a text by itself
 *   values    what can be used too, besides what is in the standard text
 *   blocks    tables from the template of another email that can be used too: name, and the email they come from
 *   required  what may not be missing, such as the link to a new password
 *   escape    values that are plain text and not HTML
 *   same      this one is the same as another one
 *
 * An extension adds its own with the same kind of file, extension/<code>/system/config/mail.php. See docs/emails.md.
 */
$order = ['firstname', 'lastname', 'email', 'telephone', 'ip', 'order_id', 'date_added', 'order_status', 'order_total', 'payment_method', 'shipping_method', 'payment_address', 'shipping_address', 'comment'];

return [
	'catalog/mail/low_stock' => [
		'group' => 'shop',
		'to' => 'shop',
		'subject' => ['text_subject', ['store']]
	],
	'catalog/mail/back_stock' => [
		'group' => 'shop',
		'to' => 'customer',
		'subject' => ['text_subject', ['store']],
		'required' => ['unsubscribe', 'link']
	],
	'admin/mail/shipment' => [
		'group' => 'order',
		'to' => 'customer',
		'subject' => ['text_subject', ['store']]
	],
	// Orders
	'catalog/mail/order_add' => [
		'group'   => 'order',
		'to'      => 'customer',
		'variant' => 'order_status',
		'subject' => ['text_subject', ['store', 'order_id']],
		'texts'   => ['text_greeting' => ['store'], 'text_withdrawal_help' => ['withdrawal_days']],
		'values'  => [...$order, 'instruction']
	],
	'catalog/mail/order_history' => [
		'group'    => 'order',
		'to'       => 'customer',
		'variant'  => 'order_status',
		'language' => 'mail/order_edit',
		'subject'  => ['text_subject', ['store', 'order_id']],
		'values'   => $order,
		'blocks'   => ['order_table' => 'catalog/mail/order_add', 'addresses_table' => 'catalog/mail/order_add', 'business_table' => 'catalog/mail/order_add', 'products_table' => 'catalog/mail/order_add']
	],
	'admin/mail/returns' => [
		'group'   => 'order',
		'to'      => 'customer',
		'variant' => 'return_status',
		'subject' => ['text_subject', ['store', 'return_id']],
		'values'  => ['firstname', 'lastname', 'email', 'telephone', 'order_id', 'product', 'model', 'quantity', 'return_action']
	],
	'catalog/mail/withdrawal' => [
		'group'    => 'order',
		'to'       => 'customer',
		'subject'  => ['text_subject', ['store', 'order_number']],
		'values'   => ['withdrawal_id', 'date_added', 'email', 'order_number'],
		// EU law: the confirmation says what was withdrawn and when it was received
		'required' => ['withdrawal_table']
	],
	'admin/mail/withdrawal' => [
		'group'   => 'order',
		'to'      => 'customer',
		'variant' => 'withdrawal_status',
		'subject' => ['text_subject', ['store', 'order_number']],
		'texts'   => ['text_received' => ['order_number', 'date_added']],
		'alias'   => ['withdrawal_status' => 'text_status'],
		'values'  => ['withdrawal_id', 'email']
	],

	// Customers
	'catalog/mail/register' => [
		'group'   => 'customer',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'admin/mail/customer_approve' => [
		'group'   => 'customer',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'admin/mail/customer_deny' => [
		'group'   => 'customer',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'catalog/mail/forgotten' => [
		'group'    => 'customer',
		'to'       => 'customer',
		'subject'  => ['text_subject', ['store']],
		'texts'    => ['text_greeting' => ['store']],
		'values'   => ['firstname', 'lastname', 'email'],
		'required' => ['reset']
	],
	'catalog/mail/authorize' => [
		'group'    => 'customer',
		'to'       => 'customer',
		'subject'  => ['text_subject', []],
		'values'   => ['firstname', 'lastname', 'email'],
		'required' => ['code']
	],
	'catalog/mail/authorize_reset' => [
		'group'    => 'customer',
		'to'       => 'customer',
		'subject'  => ['text_subject', []],
		'values'   => ['firstname', 'lastname', 'email'],
		'required' => ['reset']
	],
	'admin/mail/transaction' => [
		'group'   => 'customer',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_received' => ['amount'], 'text_total' => ['total']],
		'values'  => ['firstname', 'lastname', 'email', 'description']
	],
	'admin/mail/reward' => [
		'group'   => 'customer',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_received' => ['points'], 'text_total' => ['total']],
		'values'  => ['firstname', 'lastname', 'email', 'description']
	],

	// Affiliates
	'catalog/mail/affiliate' => [
		'group'   => 'affiliate',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'admin/mail/affiliate_approve' => [
		'group'   => 'affiliate',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'admin/mail/affiliate_deny' => [
		'group'   => 'affiliate',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_welcome' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],
	'catalog/mail/transaction' => [
		'group'   => 'affiliate',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_received' => ['store']],
		'values'  => ['firstname', 'lastname', 'email']
	],

	// Personal data
	'catalog/mail/gdpr' => [
		'group'    => 'privacy',
		'to'       => 'customer',
		'subject'  => ['text_subject', ['store']],
		'alias'    => ['request' => 'text_request', 'button' => 'button_confirm'],
		'values'   => ['email', 'ip'],
		'required' => ['confirm']
	],
	'admin/mail/gdpr_export' => [
		'group'   => 'privacy',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_hello' => ['customer']],
		'values'  => ['email']
	],
	'admin/mail/gdpr_approve' => [
		'group'   => 'privacy',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_hello' => ['customer'], 'text_gdpr' => ['days'], 'text_a' => ['days']],
		'values'  => ['email']
	],
	'admin/mail/gdpr_deny' => [
		'group'   => 'privacy',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_hello' => ['customer']],
		'alias'   => ['request' => 'text_request'],
		'values'  => ['email']
	],
	'catalog/mail/gdpr_delete' => [
		'group'   => 'privacy',
		'to'      => 'customer',
		'subject' => ['text_subject', ['store']],
		'texts'   => ['text_hello' => ['customer']],
		'values'  => ['email']
	],
	'admin/mail/gdpr_delete' => [
		'same' => 'catalog/mail/gdpr_delete'
	],

	// To the shop
	'catalog/mail/order_alert' => [
		'group'   => 'shop',
		'to'      => 'shop',
		'subject' => ['text_subject', ['store', 'order_id']],
		'values'  => $order,
		'blocks'  => ['order_table' => 'catalog/mail/order_add', 'addresses_table' => 'catalog/mail/order_add']
	],
	'catalog/mail/withdrawal_alert' => [
		'group'   => 'shop',
		'to'      => 'shop',
		'language' => 'mail/withdrawal',
		'subject' => ['text_alert', ['order_number'], '{store}: %s'],
		'values'  => ['withdrawal_id', 'date_added', 'name', 'email', 'order_number']
	],
	'catalog/mail/register_alert' => [
		'group'    => 'shop',
		'to'       => 'shop',
		'language' => 'mail/register',
		'subject'  => ['text_new_customer', []]
	],
	'catalog/mail/affiliate_alert' => [
		'group'    => 'shop',
		'to'       => 'shop',
		'language' => 'mail/affiliate',
		'subject'  => ['text_new_affiliate', []]
	],
	'catalog/mail/review' => [
		'group'   => 'shop',
		'to'      => 'shop',
		'subject' => ['text_subject', ['store']]
	],
	'catalog/mail/contact' => [
		'group'    => 'shop',
		'to'       => 'shop',
		'language' => 'information/contact',
		'subject'  => ['email_subject', ['name']]
	],
	'admin/mail/import' => [
		'group'    => 'shop',
		'to'       => 'shop',
		'variant'  => 'import',
		'subject'  => ['text_title', ['name'], '{store}: %s'],
		'subjects' => ['problem' => ['text_subject_problem', ['store', 'name']], 'done' => ['text_subject_done', ['store', 'name']]],
		'escape'   => ['name', 'said']
	],

	// Who works in the admin
	'admin/mail/forgotten' => [
		'group'    => 'user',
		'to'       => 'user',
		'subject'  => ['text_subject', ['store']],
		'texts'    => ['text_greeting' => ['store']],
		'values'   => ['username', 'firstname', 'lastname', 'email'],
		'required' => ['reset']
	],
	'admin/mail/authorize' => [
		'group'    => 'user',
		'to'       => 'user',
		'subject'  => ['text_subject', []],
		'required' => ['code']
	],
	'admin/mail/authorize_reset' => [
		'group'    => 'user',
		'to'       => 'user',
		'subject'  => ['text_subject', []],
		'required' => ['reset']
	],

	// What is around the emails that were changed
	'catalog/mail/frame' => [
		'group'    => 'frame',
		'to'       => '',
		'required' => ['content']
	]
];
