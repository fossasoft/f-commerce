<?php
// Heading
$_['heading_title']                = 'Emails';

// Text
$_['text_intro']                   = 'The subject and the text of every email that the shop sends. What you do not change stays as it is.';
$_['text_success']                 = 'Success: Your email is saved!';
$_['text_unchanged']               = 'Nothing was changed, so the standard email stays.';
$_['text_reset_success']           = 'Success: The shop uses the standard text again!';
$_['text_reset_confirm']           = 'Do you want the standard text back? Your own text is deleted.';
$_['text_off']                     = 'Email is off, so the shop sends nothing. Choose a mail server first.';
$_['text_own']                     = 'Your text';
$_['text_standard']                = 'Standard text';
$_['text_general']                 = 'As for all statuses';
$_['text_all']                     = 'All statuses';
$_['text_status']                  = 'Text of its own for one status:';
$_['text_values']                  = 'What you can put in';
$_['text_values_help']             = 'Click one to put it where the cursor is. When the email is sent, the shop fills in the real value.';
$_['text_tables']                  = 'Ready parts';
$_['text_conditions']              = 'Only sometimes';
$_['text_conditions_help']         = '<code>{if comment}</code> … <code>{/if}</code> shows what is in between only when there is a comment. <code>{else}</code> is for when there is none, and <code>{if not comment}</code> turns it around.';
$_['text_required']                = 'This email needs:';
$_['text_legal']                   = 'The details of your company and the terms of the order come after your text by themselves, when they are on in System > Features. The law asks for them.';
$_['text_shop_language']           = 'You get this email in the language of the admin, when you have a text for it. Otherwise it is in the language of the customer.';
$_['text_preview']                 = 'Preview';
$_['text_preview_help']            = 'With example values.';
$_['text_test_confirm']            = 'Send this email with example values to %s?';
$_['text_test_success']            = 'Success: The test email is on its way to %s!';
$_['text_leave']                   = 'Your changes are not saved.';
$_['text_frame_edit']              = 'Change the frame';
$_['text_to_customer']             = 'Customer';
$_['text_to_shop']                 = 'Shop';
$_['text_to_user']                 = 'Admin user';
$_['text_import_done']             = 'Finished';
$_['text_import_problem']          = 'Needs you';

// Groups
$_['text_group_order']             = 'Orders, returns and withdrawals';
$_['text_group_customer']          = 'Customer accounts';
$_['text_group_affiliate']         = 'Affiliates';
$_['text_group_privacy']           = 'Personal data';
$_['text_group_shop']              = 'To the shop';
$_['text_group_user']              = 'Admin users';
$_['text_group_frame']             = 'Look';

// Emails
$_['mail_catalog_order_add']       = 'New order';
$_['help_catalog_order_add']       = 'The confirmation, right after the order.';
$_['mail_catalog_order_history']   = 'Order update';
$_['help_catalog_order_history']   = 'When you change the status of an order and tell the customer: shipped, completed, cancelled and all others.';
$_['mail_admin_returns']           = 'Return update';
$_['help_admin_returns']           = 'When you change the status of a return and tell the customer.';
$_['mail_catalog_withdrawal']      = 'Withdrawal received';
$_['help_catalog_withdrawal']      = 'The confirmation that EU law asks for, right after a customer withdraws from an order.';
$_['mail_admin_withdrawal']        = 'Withdrawal answer';
$_['help_admin_withdrawal']        = 'When you answer a withdrawal.';
$_['mail_catalog_register']        = 'Welcome';
$_['help_catalog_register']        = 'After a customer opens an account.';
$_['mail_admin_customer_approve']  = 'Account approved';
$_['help_admin_customer_approve']  = 'When you approve a customer who had to wait.';
$_['mail_admin_customer_deny']     = 'Account denied';
$_['help_admin_customer_deny']     = 'When you deny a customer who had to wait.';
$_['mail_catalog_forgotten']       = 'New password';
$_['help_catalog_forgotten']       = 'The link for a customer who forgot the password.';
$_['mail_catalog_authorize']       = 'Security code';
$_['help_catalog_authorize']       = 'The code for a customer who logs in from a new device.';
$_['mail_catalog_authorize_reset'] = 'Security code locked';
$_['help_catalog_authorize_reset'] = 'After too many wrong security codes.';
$_['mail_admin_transaction']       = 'Store credit';
$_['help_admin_transaction']       = 'When you give a customer credit.';
$_['mail_admin_reward']            = 'Reward points';
$_['help_admin_reward']            = 'When you give a customer reward points.';
$_['mail_catalog_affiliate']       = 'Affiliate welcome';
$_['help_catalog_affiliate']       = 'After somebody joins the affiliate program.';
$_['mail_admin_affiliate_approve'] = 'Affiliate approved';
$_['help_admin_affiliate_approve'] = 'When you approve an affiliate who had to wait.';
$_['mail_admin_affiliate_deny']    = 'Affiliate denied';
$_['help_admin_affiliate_deny']    = 'When you deny an affiliate who had to wait.';
$_['mail_catalog_transaction']     = 'Affiliate commission';
$_['help_catalog_transaction']     = 'When an affiliate earns a commission.';
$_['mail_catalog_gdpr']            = 'Confirm a request';
$_['help_catalog_gdpr']            = 'The link that confirms a request for a copy or for deletion.';
$_['mail_admin_gdpr_export']       = 'Copy of the data';
$_['help_admin_gdpr_export']       = 'With the file that has everything about the customer.';
$_['mail_admin_gdpr_approve']      = 'Deletion approved';
$_['help_admin_gdpr_approve']      = 'When you approve a request for deletion.';
$_['mail_admin_gdpr_deny']         = 'Request denied';
$_['help_admin_gdpr_deny']         = 'When you deny a request about personal data.';
$_['mail_catalog_gdpr_delete']     = 'Account deleted';
$_['help_catalog_gdpr_delete']     = 'After the account and its data are gone.';
$_['mail_catalog_order_alert']     = 'New order';
$_['help_catalog_order_alert']     = 'Tells you about an order.';
$_['mail_catalog_withdrawal_alert'] = 'New withdrawal';
$_['help_catalog_withdrawal_alert'] = 'Tells you that a customer withdraws from an order.';
$_['mail_catalog_register_alert']  = 'New customer';
$_['help_catalog_register_alert']  = 'Tells you about a new account.';
$_['mail_catalog_affiliate_alert'] = 'New affiliate';
$_['help_catalog_affiliate_alert'] = 'Tells you about a new affiliate.';
$_['mail_catalog_review']          = 'New review';
$_['help_catalog_review']          = 'Tells you about a review that waits for you.';
$_['mail_catalog_contact']         = 'Contact form';
$_['help_catalog_contact']         = 'What a visitor writes on the contact page.';
$_['mail_admin_import']            = 'Automatic import';
$_['help_admin_import']            = 'After an import that runs by itself.';
$_['mail_admin_forgotten']         = 'New password';
$_['help_admin_forgotten']         = 'The link for a user of the admin who forgot the password.';
$_['mail_admin_authorize']         = 'Security code';
$_['help_admin_authorize']         = 'The code for a user who logs in to the admin from a new device.';
$_['mail_admin_authorize_reset']   = 'Security code locked';
$_['help_admin_authorize_reset']   = 'After too many wrong security codes in the admin.';
$_['mail_catalog_frame']           = 'Frame';
$_['help_catalog_frame']           = 'Your logo, colours and details around the emails that you changed.';

// Values
$_['value_shop_logo']              = 'Your logo with a link to the shop. Empty inside the frame, because the frame has it.';
$_['value_content']                = 'The text of the email.';
$_['value_order_table']            = 'Order number, date, payment, delivery and contact details.';
$_['value_products_table']         = 'The products with prices and totals.';
$_['value_addresses_table']        = 'The payment and delivery address.';
$_['value_business_table']         = 'The invoice details of a company.';
$_['value_instruction_table']      = 'The instructions of the payment method, such as your bank account.';
$_['value_comment_table']          = 'What the customer wrote with the order.';
$_['value_products_list']          = 'The products as plain lines.';
$_['value_totals_list']            = 'The totals as plain lines.';
$_['value_business_list']          = 'The invoice details of a company.';
$_['value_withdrawal_table']       = 'What the customer sent, with its date and time.';
$_['value_withdrawal_list']        = 'What the customer sent.';
$_['value_shop_details']           = 'The name, address and contact details of the shop.';
$_['value_personal_data']          = 'The account, addresses and logins of the customer.';
$_['value_reasons_list']           = 'What was found.';
$_['value_comment']                = 'What you wrote with the update, such as the tracking number.';
$_['value_instruction']            = 'The instructions of the payment method.';
$_['value_link']                   = 'The page of the order. Empty for guests.';
$_['value_withdrawal']             = 'The page to withdraw from the order.';
$_['value_download']               = 'The page with the downloads. Empty without them.';
$_['value_approval']               = 'Yes when the account waits for you. Use it with {if approval}.';

// Column
$_['column_mail']                  = 'Email';
$_['column_to']                    = 'To';
$_['column_text']                  = 'Text';
$_['column_action']                = 'Action';

// Entry
$_['entry_subject']                = 'Subject';
$_['entry_message']                = 'Text';
$_['entry_frame']                  = 'Frame';

// Help
$_['help_frame']                   = 'Your logo above and your details below.';

// Button
$_['button_preview']               = 'Preview';
$_['button_test']                  = 'Send me a test';
$_['button_reset']                 = 'Standard text';

// Error
$_['error_permission']             = 'Warning: You do not have permission to change the emails!';
$_['error_warning']                = 'Warning: Please check the form carefully for errors!';
$_['error_mail']                   = 'Warning: This email was not found!';
$_['error_subject']                = 'The subject must be between 1 and 255 characters!';
$_['error_message']                = 'The email needs a text!';
$_['error_unknown']                = 'This email does not know %s.';
$_['error_missing']                = 'Without %s this email does not work. Put it back in.';
$_['error_condition']              = 'An {if ...} has no {/if}, or the other way around.';
$_['error_preview']                = 'Warning: The preview could not be made. The error log has the reason.';
$_['error_engine']                 = 'Warning: Email is off. Choose a mail server in System > Settings > Mail first!';
$_['error_test']                   = 'Warning: The test email was not sent. The error log has the reason.';

$_['mail_admin_shipment'] = 'Shipment update';
$_['help_admin_shipment'] = 'When you tell a customer about a shipment.';

$_['mail_catalog_back_stock'] = 'Back in stock';
$_['help_catalog_back_stock'] = 'When the product a visitor asked about is available again.';

$_['mail_catalog_low_stock'] = 'Low stock';
$_['help_catalog_low_stock'] = 'A digest when products or options run low.';
