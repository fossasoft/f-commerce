# Orders, shipments and stock

## Set up the orders list

Open **Sales > Orders** and press **Customise this list** at the top. Tick the columns you want. Drag a row or use its up and down buttons. Choose compact rows, the number per page and where the filters go. Leave the number empty for the admin setting.

Choose any statuses to give them shortcuts above the list. **All** and each shortcut count orders that match the other filters. Leave all statuses unticked for no shortcuts. With **Show the status in colour**, the circle beside each status sets its colour. Until you choose, finished orders are green, the ones you work on blue and the rest grey. The page of an order uses the same colours. The text switches between black and white to stay readable.

**Save** keeps the layout for your account. With permission to change settings, **For everybody** saves the shared default. Other users keep their individual layouts. **Reset to standard** removes your layout and uses the shared default, or the original columns when there is none. Reset with **For everybody** ticked to clear the shared default too.

## The page of an order

The top line has the status, total, date, payment and delivery. On the left are the products, parcels, refunds and history. On the right are the customer, comment, addresses, methods, invoice, and the store settings with coupon, points and affiliate under **More**. On a phone they come one after the other.

The pencil beside a part changes it. **Confirm**, under the products, saves the order. A new line in the history, a parcel and a refund are saved at once.

## Send an order in parts

1. Open an order, then **Shipments > Add shipment**.
2. Enter the courier, tracking details and quantities in this parcel. A new parcel starts with everything that is left: lower the numbers for what does not go in it.
3. Add a date, shipment status or customer comment if needed. You can also change the order status.
4. Tick **Email this shipment to the customer** to send one email. Changing the status here adds an entry to the order history without a second notification.

Open a saved shipment to correct or delete it. With permission to change settings, open **Courier patterns** to edit the list. Put one name and address on each line, for example `Parcel|https://example.com/track?id={tracking}`. Leave the tracking URL empty when adding a parcel to fill it from the pattern. Change the URL too when correcting a tracking number.

In **System > Features**, switch on **Show shipments in customer accounts** to show the parcels, their products, comments and tracking links. It starts off. Only put information for the customer in the comment.

## Record a refund

**Return the money through the payment provider or bank first.** The Refunds panel records what you did. It does not send money.

Enter the amount in the currency on the order. The remaining balance uses the exchange rate saved with the order. Add the reason, method and payment reference. For returned goods, enter the quantities. You can record a price adjustment without any goods.

**Return these items to stock** works on processing and completed orders. It restores the product, its master and options that subtract stock. Cancelling later restores only the rest. **Undo refund** removes the record and reverses its stock change while the order is active. It cannot reverse a payment.

Changing the order through **Confirm** replaces its product lines. While a shipment or refund uses the order, change its status through the history instead. The admin also protects these orders from deletion.

Access and changes have separate user group permissions for `sale/shipment`, `sale/refund` and `sale/stock`. Order panels also require access to `sale/order`. To change the order status you need permission to modify `sale/order`.

## Stock alerts

Run the [scheduled tasks](cli.md) and set up email. In **System > Features**, turn on either email separately. Both start off. You can change their texts and the shipment email in [Design > Emails](emails.md).

- **Low stock digest** sends the shop one list of products, variants and options that have reached their limit since the last check. An item must recover above the limit before another alert. Set the limit in **Sales > Stock alerts**. It starts at five. On the product, zero or an empty field uses the shop limit. Only items that subtract stock count. Use **Low stock** in the product filters or open the count in **Shop health**.
- **Email when back in stock** lets a visitor leave an email address on a sold-out product or variant. The standard page and the Page Builder buy block include the form. **Sales > Stock alerts** shows how many are waiting per product. The hourly task sends up to 50 availability emails at a time. It removes addresses after sending, on unsubscribe, on personal data erasure or after 180 days. Requests are included in personal data exports. Mention this in the privacy notice.

## For extensions

### Add an order column

Register an event for `admin/sale/order/columns`. Its method receives the column registry by reference. Use a unique code and a translated label.

```php
public function columns(array &$columns): void {
	$columns['parcel_zone'] = [
		'label' => $this->language->get('column_parcel_zone'),
		'value' => 'parcel_zone',
		'align' => 'start',
		'priority' => 'lg'
	];
}
```

An empty priority shows the column at every width. `lg` and `xl` show it on wider screens. A `template` can name a Twig partial instead of showing the escaped value. It receives `order`. For sorting by an existing key, use its `sort` and `link`, for example `o.total` and `sort_total`.

Register a second event for `admin/sale/order/rows`. Read values for the whole page together.

```php
public function rows(array &$rows, array $visible): void {
	if (!in_array('parcel_zone', $visible, true)) {
		return;
	}

	$zones = $this->model_extension_example_zone->byOrders(array_column($rows, 'order_id'));

	foreach ($rows as &$row) {
		$row['parcel_zone'] = $zones[$row['order_id']] ?? '';
	}
}
```

### Courier and payment records

The library works in admin and shop controllers. Use the ID of the order line as the key in `lines`. A product can appear twice with different options.

```php
$records = new \Fcommerce\System\Library\OrderRecords($this->registry);

$parcel = [
	'source' => 'parcel',
	'external_id' => 'p-208',
	'courier' => 'Parcel',
	'tracking' => '208',
	'tracking_url' => 'https://example.com/track/208',
	'date_shipped' => '2026-12-30',
	'status' => 'Sent',
	'lines' => [$order_product_id => 1]
];

$id = $records->shipment($order_id, $parcel);
$parcel['status'] = 'Delivered';
$records->shipment($order_id, $parcel, $id);
$records->removeShipment($order_id, $id);

$refund_id = $records->refund($order_id, [
	'source' => 'payment',
	'external_id' => 'r-209',
	'amount' => '12.30',
	'method' => 'Card',
	'reference' => '209',
	'reason' => 'Returned',
	'restock' => true,
	'lines' => [$order_product_id => 1]
]);
```

For a correction use `$records->undoRefund($order_id, $refund_id)`. Supply a stable source and external ID. Repeating a create with the same pair on the same order returns the existing ID. An edit takes the complete parcel. Each write owns its transaction, so call it outside another transaction. Invalid amounts, quantities or tracking addresses raise `InvalidArgumentException`. Library calls do not send mail or change the order status.

Read the records with `records($order_id, 'shipment')` or `records($order_id, 'refund')`. [REST](rest-api.md) and MCP order detail include `shipments` and `refunds` with the orders read scope. The product list in the detail includes `order_product_id`.
