<?php
// Heading
$_['heading_title']          = 'ACS Courier';

// Text
$_['text_extension']         = 'Extensions';
$_['text_success']           = 'Success: You have modified the ACS Courier settings!';
$_['text_settings']          = 'Settings';
$_['text_vouchers']          = 'Vouchers';
$_['text_pickup']            = 'Pickup lists';
$_['text_credentials']       = 'Credentials';
$_['text_defaults']          = 'Defaults';
$_['text_test']              = 'Test';
$_['text_live']              = 'Live';
$_['text_saved']             = 'Saved. Leave empty to keep it.';
$_['text_thermal']           = 'Thermal label';
$_['text_a4']                = 'A4';
$_['text_no_change']         = '-- Keep the current status --';
$_['text_new_voucher']       = 'New voucher';
$_['text_new_custom']        = 'New voucher without an order';
$_['text_list']              = 'Vouchers';
$_['text_none']              = 'No vouchers yet.';
$_['text_test_mode']         = 'Test environment: vouchers are not real and the customer is not told.';
$_['text_not_ready']         = 'The ACS credentials are not complete.';
$_['text_open_settings']     = 'Open the settings';
$_['text_unconfirmed']       = 'Not confirmed: look for it at ACS';
$_['text_created']           = 'Voucher %s was created.';
$_['text_removed']           = 'The voucher was taken off the list.';
$_['text_again']             = 'This order already has a voucher, or one that was not confirmed. Create another one?';
$_['text_remove_confirm']    = 'Take this voucher off the list? This does not cancel it at ACS.';
$_['text_issue_confirm']     = 'Issue the pickup list for this day? Its vouchers can no longer be changed at ACS.';
$_['text_issued']            = 'Pickup list %s was issued. Vouchers that were not printed: %s.';
$_['text_no_lists']          = 'There are no pickup lists for this day.';
$_['text_pickup_help']       = 'When the parcels of the day are ready, issue the pickup list, print it and give it to the ACS driver.';
$_['text_after']             = 'After the voucher is created';
$_['text_customer']          = 'Email the customer the tracking number';
$_['text_failed']            = 'The shop did not answer. Reload the page and check the list of vouchers before you try again.';
$_['text_comment']           = "Your parcel is on its way with ACS Courier.\nVoucher: %s\nTrack it: %s";

// Column
$_['column_voucher']         = 'Voucher';
$_['column_order']           = 'Order';
$_['column_recipient']       = 'Recipient';
$_['column_cod']             = 'Cash on delivery';
$_['column_pickup_date']     = 'Pickup date';
$_['column_date']            = 'Created';
$_['column_number']          = 'Number';
$_['column_user']            = 'User';
$_['column_count']           = 'Vouchers';
$_['column_action']          = 'Action';

// Entry
$_['entry_environment']      = 'Environment';
$_['entry_company_id']       = 'Company ID';
$_['entry_company_password'] = 'Company password';
$_['entry_user_id']          = 'User ID';
$_['entry_user_password']    = 'User password';
$_['entry_api_key']          = 'API key';
$_['entry_billing_code']     = 'Billing code';
$_['entry_sender']           = 'Sender';
$_['entry_default_weight']   = 'Weight (kg)';
$_['entry_print_type']       = 'Label';
$_['entry_cod_payments']     = 'Paid on delivery';
$_['entry_order_status']     = 'Order status';
$_['entry_notify']           = 'Email the customer';
$_['entry_status']           = 'Status';
$_['entry_name']             = 'Name';
$_['entry_company']          = 'Company';
$_['entry_address']          = 'Address';
$_['entry_address_number']   = 'Number';
$_['entry_floor']            = 'Floor';
$_['entry_zipcode']          = 'Postcode';
$_['entry_region']           = 'City or area';
$_['entry_country']          = 'Country code';
$_['entry_phone']            = 'Phone';
$_['entry_email']            = 'Email';
$_['entry_pickup_date']      = 'Pickup date';
$_['entry_quantity']         = 'Parcels';
$_['entry_weight']           = 'Weight (kg)';
$_['entry_length']           = 'Length (cm)';
$_['entry_width']            = 'Width (cm)';
$_['entry_height']           = 'Height (cm)';
$_['entry_insurance']        = 'Insurance (€)';
$_['entry_cod']              = 'Cash on delivery';
$_['entry_cod_amount']       = 'Amount (€)';
$_['entry_notes']            = 'Delivery notes';
$_['entry_reference']        = 'Reference';

// Help
$_['help_environment']       = 'Start with Test. Live vouchers are real and ACS charges for them.';
$_['help_sender']            = 'The sender name printed on the voucher.';
$_['help_default_weight']    = 'Used when the products of an order have no weight. At least 0.5.';
$_['help_cod_payments']      = 'Orders paid with these methods get cash on delivery filled in. Cash On Delivery is selected by default, so ACS vouchers follow that payment method.';
$_['help_order_status']      = 'Filled in on the order page for after a voucher is created.';
$_['help_address']           = 'The street, with its number when you leave Number empty.';
$_['help_reference']         = 'Empty: the order number.';

// Button
$_['button_create']          = 'Create voucher';
$_['button_print_label']     = 'Print the label';
$_['button_remove']          = 'Take off the list';
$_['button_show_lists']      = 'Show the lists';
$_['button_issue']           = 'Issue the pickup list';
$_['button_print_list']      = 'Print';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify ACS Courier!';
$_['error_warning']          = 'Warning: Please check the form carefully for errors!';
$_['error_required']         = 'This field is required!';
$_['error_weight']           = 'Enter a weight of at least 0.5 kg!';
$_['error_country']          = 'Enter the two letters of the country, such as GR or CY!';
$_['error_email']            = 'The email address does not appear to be valid!';
$_['error_pickup_date']      = 'Choose today or a later day!';
$_['error_quantity']         = 'Enter a number from 1 to 99!';
$_['error_number']           = 'Enter a number!';
$_['error_cod']              = 'Enter the amount to collect!';
$_['error_order']            = 'Warning: The order was not found!';
$_['error_reload']           = 'Warning: Reload the page and try again!';
$_['error_busy']             = 'Warning: Another voucher is being created. Try again in a moment.';
$_['error_repeat']           = 'Warning: This voucher was already requested. Check the list below.';
$_['error_credentials']      = 'Warning: The ACS credentials are not complete. Fill them in at Extensions > Manage extensions > Other > ACS Courier.';
$_['error_voucher']          = 'The voucher was not found.';
$_['error_date']             = 'Warning: Choose a date!';
$_['error_acs']              = 'ACS: %s';
$_['error_uncertain']        = 'ACS gave no clear answer (%s). The voucher may exist: check at ACS before you create another one.';
$_['error_uncertain_pickup'] = 'ACS gave no clear answer (%s). Press "Show the lists" to see whether the list was issued.';
