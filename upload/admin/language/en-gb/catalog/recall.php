<?php
// Heading
$_['heading_title'] = 'Recalls';

// Text
$_['text_success']        = 'Saved.';
$_['text_list']           = 'Recalls and safety warnings';
$_['text_add']            = 'New recall';
$_['text_edit']           = 'Recall';
$_['text_empty']          = 'No recalls';
$_['text_empty_hint']     = 'When a product that you sold turns out to be dangerous, make a recall here. The shop shows it, the product is no longer for sale, and everybody who bought it gets an email.';
$_['text_type_recall']    = 'Recall: the product has to come back';
$_['text_type_warning']   = 'Safety warning: customers have to do something, but keep the product';
$_['text_remedy_repair']  = 'Repair of the product';
$_['text_remedy_replace'] = 'Replacement with a safe product';
$_['text_remedy_refund']  = 'Refund of what was paid';
$_['text_gone']           = 'Product %s, not in the shop any more';
$_['text_view']           = 'Show it in the shop';
$_['text_buyers']         = 'Buyers';
$_['text_buyers_help']    = 'Everybody who bought one of the products in these days, also without an account. The law asks you to tell them directly and without delay.';
$_['text_buyers_off']     = 'Switch the recall on and save it. Then you can tell the buyers.';
$_['text_buyers_none']    = 'Nobody is on the list yet. The button below looks for them.';
$_['text_progress']       = '%s of %s buyers have the email.';
$_['text_nobody']         = 'Nobody bought these products in these days.';
$_['text_confirm_send']   = 'Send the notice to everybody who bought these products, and does not have it yet?';
$_['text_state_told']     = 'Told on %s';
$_['text_state_waiting']  = 'Waiting';
$_['text_state_failed']   = 'Could not be sent';
$_['text_failed']         = '%s emails could not be sent. Call these customers, or write to them by post.';
$_['text_on']             = 'On';
$_['text_off']            = 'Off';

// Tab
$_['tab_product'] = 'Products';
$_['tab_notice']  = 'Notice';
$_['tab_contact'] = 'Contact';

$_['text_notice_help']  = 'The notice has the form that EU law lays down (regulations 2023/988 and 2024/1435). Say clearly what can happen. Words that make the danger look smaller are not allowed, such as "voluntary", "as a precaution", "in rare cases", or that there were no accidents.';
$_['text_contact_help'] = 'Where customers can ask questions in their language: a telephone number without charge, an email address or a web page. One is enough.';

// Entry
$_['entry_type']      = 'What is it?';
$_['entry_product']   = 'Products';
$_['entry_batch']     = 'Batch or serial numbers';
$_['entry_date_from'] = 'Sold from';
$_['entry_date_to']   = 'Sold until';
$_['entry_stop_sale'] = 'Stop selling';
$_['entry_status']    = 'Show it in the shop';
$_['entry_name']      = 'Name of the product in the notice';
$_['entry_image']     = 'Picture';
$_['entry_hazard']    = 'Why is this product dangerous?';
$_['entry_action']    = 'What to do';
$_['entry_remedies']  = 'What customers can choose from';
$_['entry_remedy']    = 'More about it';
$_['entry_telephone'] = 'Telephone';
$_['entry_email']     = 'Email';
$_['entry_url']       = 'Web page';

// Help
$_['help_product']   = 'Type a few letters of the name. The variants of a product come with it.';
$_['help_batch']     = 'Leave it empty when every piece is dangerous. Say where customers find the number.';
$_['help_date_from'] = 'Only who ordered from this day on gets the email. Empty: everybody.';
$_['help_stop_sale'] = 'The products stay in the shop with the notice, but nobody can order them.';
$_['help_status']    = 'Shows the notice on the page of the product, in the footer and on a page of its own.';
$_['help_name']      = 'With the brand. One language is enough: the others show it too.';
$_['help_image']     = 'Best with a mark where the batch or serial number is.';
$_['help_hazard']    = 'What can happen, and why. Example: "Small parts can come off. Children can choke on them."';
$_['help_action']    = 'Example: "Stop using the product at once. Send it back to us without charge."';
$_['help_remedies']  = 'The law asks for at least two, unless the other ones are not possible or cost far too much.';
$_['help_remedy']    = 'How it works, how long it takes, and what else customers get.';

// Column
$_['column_name']     = 'Product';
$_['column_type']     = 'What';
$_['column_date']     = 'Date';
$_['column_buyers']   = 'Buyers told';
$_['column_status']   = 'Shown';
$_['column_action']   = 'Action';
$_['column_customer'] = 'Customer';
$_['column_email']    = 'Email';
$_['column_orders']   = 'Orders';
$_['column_state']    = 'Told';

// Button
$_['button_send']   = 'Find the buyers and tell them';
$_['button_export'] = 'Download the list';

// Error
$_['error_warning']    = 'Please check the form.';
$_['error_permission'] = 'You do not have permission to change recalls!';
$_['error_name']       = 'Write the name of the product.';
$_['error_hazard']     = 'Say why the product is dangerous.';
$_['error_action']     = 'Say what customers have to do.';
$_['error_product']    = 'Choose at least one product.';
$_['error_remedies']   = 'Choose what customers get for a recalled product.';
$_['error_date']       = 'The last day is before the first day.';
$_['error_email']      = 'This is not an email address.';
$_['error_url']        = 'The address must start with https:// or http://';
$_['error_contact']    = 'Give a telephone number, an email address or a web page.';
$_['error_status']     = 'Switch the recall on and save it first.';
$_['error_mail']       = 'The shop cannot send emails yet. Set it up in System > Settings > Mail.';
