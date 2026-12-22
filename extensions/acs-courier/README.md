# ACS Courier for f-commerce

A sample extension you can use in a shop: it makes ACS Courier vouchers from orders. It does not add a shipping method or prices to the checkout: use one of the built-in shipping methods for that.

- **Order page**: an ACS Courier tab with the address, weight and cash on delivery filled in. One press creates the voucher, then you print its label (thermal or A4). It can change the order status and email the customer the tracking number.
- **Vouchers without an order**
- **Pickup lists**: issue, show and print the list of the day
- Test and live credentials side by side, English and Greek

You need the ACS web service credentials: company ID and password, user ID and password, API key and billing code. ACS gives them to its business customers. Ask for test credentials too.

## Install

1. Get `acs_courier.fcmod.zip`, or build it: `./build.sh` writes it to the repository's `dist/`. Keep the file name: it is the extension's code.
2. In the admin, open **Extensions > Installer**. Under **Upload a package**, choose the zip and press **Upload**.
3. Press **Install** beside ACS Courier. This copies its files.
4. Open **Manage extensions** and choose **Other**. Press **Install** beside ACS Courier. This creates its table and adds the tab to the order page.
5. Press **Edit** (the pencil) to open the settings.

Or over SSH, in the shop's folder:

```sh
php fc package add acs_courier.fcmod.zip
php fc package install acs_courier
php fc extension install other acs_courier
```

Then fill in the settings in the admin.

## Set up

1. Leave **Environment** on Test, fill in the test credentials, turn **Status** on and save.
2. Open an order, choose the **ACS Courier** tab and press **Create voucher**. Print the label and check it. Test vouchers do not change the order or email the customer.
3. Choose Live, fill in the live credentials and save. **Live vouchers are real, and ACS charges for them.**

| Setting | |
|---|---|
| Sender | The sender name on the voucher. Your shop's name at first. |
| Weight | For orders whose products have no weight. ACS takes 0.5 kg or more. |
| Label | The label of the "Print the label" link. The list offers both kinds. |
| Paid on delivery | Payment methods that fill in cash on delivery with the order's total, in euro. Cash On Delivery is selected by default. |
| Order status, Email the customer | Filled in on the order page; you can change them for each voucher |

Saved passwords and the API key are never shown again. Leave them empty to keep them.

Other user groups need access to `extension/acs_courier/other/acs_courier` in System > Users > User Groups: "access" to see and print, "modify" to create. Changing the order status also needs "modify" on `sale/order`.

## Every day

1. Create and print the vouchers of the day's orders.
2. In the extension's **Pickup lists** tab, issue the list, print it and give it to the driver.

Good to know:

- When ACS gives no clear answer (a timeout, for example), the voucher shows as **Not confirmed**. Look for it at ACS before you make another one.
- The bin takes a voucher off the shop's list only. **Cancel it at ACS yourself.**
- Labels are not stored in the shop. Each print asks ACS for the PDF.
- Live requests are kept 4 seconds apart, so issuing many vouchers takes a while.
- The weight is the sum of the products' weights, without weights added by options.
- More than one parcel on a voucher has not been tried with ACS. Test it first, and check that every parcel gets a label.

## Remove

Press **Uninstall** beside ACS Courier in Manage extensions > Other first, then in Extensions > Installer. Its settings are deleted. The table with your vouchers (`acs_voucher`, after your table prefix) stays.

## Updates from GitHub

Paste `https://github.com/fossasoft/f-commerce-acs-courier` under **Extensions > Installer > Add from GitHub**. The installer downloads and installs the published package and saves this repository as its source. Open **Manage extensions > Other** to enable and configure ACS Courier.

The Installer can check releases manually. To apply updates on a schedule, enable **Automatic updates** for the package and schedule `php fc package auto-update` from the shop directory as the account that owns the shop files.

Maintainers can raise the version in `package/install.json`, run `./build.sh ./dist`, and attach both files to the matching GitHub release:

```sh
gh release create v1.1.0 dist/acs_courier.fcmod.zip dist/acs_courier.fcmod.zip.sha256 \
  --title "ACS Courier 1.1.0" --notes "What changed"
```

The package identifies the courier using the [official ACS media kit logo](https://www.acscourier.net/en/useful-info/about-acs/acs-media-kit/).

## Code

```
package/                          what goes in the zip
  install.json, icon.png
  system/library/acs_client.php   the ACS web service, without anything of the shop
  admin/controller/other/         settings, vouchers, pickup lists
  admin/controller/event/         adds the tab to the order page: no core file is changed
  admin/model/other/              the voucher table
  admin/language/, admin/view/
tests/stub.php                    stands in for ACS
acs-logo.png                      original ACS media kit logo
```

To develop without ACS, run `ACS_STUB_LOG=/tmp/acs.log php -S 127.0.0.1:9099 tests/stub.php` and add this to **admin/config.php** of a development shop:

```php
define('ACS_COURIER_URL', 'http://127.0.0.1:9099/');
```

In the settings use company ID `demo`, company password `p&ss"word`, API key `stub-key` and anything for the rest. Recipient names `FAIL 500`, `FAIL ROW` and `FAIL HTML` make it fail. Never leave that line in a live shop: vouchers would not reach ACS.
