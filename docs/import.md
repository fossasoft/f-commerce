# Import products

**Catalog > Import** adds and changes many products with one file: a sheet from Excel, LibreOffice or Google Sheets, or the price list of a supplier. You see what will change before anything is saved, and you can take it back for 30 days.

It is part of f-commerce from version 3.4.0. The same import runs from the [command line](#from-the-command-line).

## The four steps

1. **Choose a file.** The names of its columns are recognised, in every language that the shop has.
2. **Columns.** Say what the other columns are. Each one shows what is in its first rows.
3. **Rules and preview.** Choose what happens to empty cells, prices and new brands. Then **Show what will change** lists every product with its values before and after. Nothing is saved yet.
4. **Import.** You see how far it is. When something is wrong with a row, only that row is left out, and the page says why.

You can close the page while it works. Open it again to go on where it stopped.

To begin, take the **Example file**: it has all columns and two products, one of them with variants. Or use **Export for import** in **Catalog > Products** and change your own products in Excel.

## Files

| | |
|---|---|
| Kinds | Excel (`.xlsx`) and text (`.csv`, `.tsv`, `.txt`) |
| Size | Up to 50 MB and 50,000 rows |
| Alphabet and signs | Found by themselves: UTF-8, UTF-16 and the older ones of Windows, with a semicolon, comma, tab or bar between the columns. Change them under **How the file is read** when the letters look wrong. |
| Headings above the names | The row with the names of the columns is found. You can choose another. |

Save an old `.xls` or a LibreOffice `.ods` file as `.xlsx` first. A file with a password cannot be read.

Numbers can be written as `1234.56`, `1.234,56` or `€ 12,90`. Dates as `2026-12-31` or `31/12/2026`. Yes and no as `1` and `0`, or in words.

**Long numbers in Excel.** Excel shows a barcode such as `5201234567890` as `5.20123E+12`, and may shorten it when you save as CSV. The import tells you when that happened. Make the column a text in Excel, or save as `.xlsx`.

## How products are found

Choose one column that tells the products apart: a code such as SKU or EAN, the model, or the number of the product in the shop. A product that has the same value is changed. When there is none, it is new.

When several products have the same value, the row is left out and the page says which ones they are.

## Columns

Give a column one of these names and it is recognised. Many other names are too, such as `Barcode`, `Qty` or `Manufacturer`.

| Column | How to fill it in |
|---|---|
| `Product ID`, `Model`, `SKU`, `EAN` and your other codes | One of them tells the products apart. The number of the product is empty for a new one. |
| `Name`, `Description`, `Search words`, `Title for search engines`, `Description for search engines`, `Page address` | For more than one language, one column each: `Name (en-gb)`, `Name (el-gr)`. A description can have HTML. |
| `Price` | Without VAT, or with it when you say so in the rules |
| `Sale price`, `Sale starts`, `Sale ends` | An amount, or `-20%` |
| `Quantity discounts` | `10: 8.50; 50: -20%` is 8.50 each from 10 pieces, and 20% off from 50. For one customer group: `10: 8.50 {group Wholesale}` |
| `Tax class` | Its name, or the percentage: `24` |
| `Stock`, `Text when out of stock`, `Take sold items off the stock`, `Smallest order quantity`, `Available from`, `Place in the warehouse` | A number, a name, yes or no, or a date |
| `On in the shop` | Yes or no |
| `Brand` | Its name |
| `Categories` | `Clothes > Shirts; New` is two categories. `Shirts` is the one inside `Clothes`. |
| `Filters` | `Colour > Blue; Colour > Red` |
| `Stores` | Names, with `;` between them. `Default` is the main store. |
| `Related products` | Their SKU or model, or `#` and their number, with `;` between them. Both products get the link: when both have a row, name each in the row of the other |
| `Main picture`, `More pictures` | A path in the file manager, such as `shirts/blue.jpg`, or a web address. With `;` between several. |
| `Options` | `Size*: S; M; L \| Colour: Blue; Red`. The `*` says that the customer has to choose. More about a value goes in braces: `M {stock 5, price +2, weight +0.1}` |
| `All attributes` | `Size > Width: 20 cm \| Material: Cotton` |
| `Attribute: Material` | A column for one attribute |
| `Main product of the variant`, `What the variant is` | See [variants](#variants) |
| `Weight`, `Length`, `Width`, `Height` with `Unit of the weight` and `Unit of the sizes` | `1.2` or `1.2 kg` |
| `Contents of the package`, `Unit of the contents` | `250 g`, for the [price per unit](legal.md#the-price-per-unit) |
| `Maker (contact)`, `Responsible in the EU (contact)` | Names from [your contacts](legal.md#product-safety) |
| `Warnings` | `age_3, small_parts`: any of `age_3`, `small_parts`, `small_ball`, `long_cord`, `magnets`, `button_battery`, `adult`, `protective`, `water`, `fire`, `flammable`, `reach`, `plastic_bag`, `hot`, `sharp` |
| `Text of the warning`, `Batch or type number`, `Guarantee in years`, `Needs no safety details` | For [product safety](legal.md#product-safety) |

- **A sign that belongs to a name** gets a `\` in front: `Salt \> Pepper`.
- **A column for new products only.** Under **For** choose **New products only** and the products that you have keep what they have. Use it for names and texts that you wrote better than the supplier did.
- **The same for all rows** gives every product a value that the file does not have, such as the brand of the supplier.

A list in a cell is the whole list. When the cell says one category, the product is in that category only. Options that variants are made of always stay.

## Variants

A variant is a row of its own. **Main product of the variant** is the SKU or model of its main product, and **What the variant is** says how it differs:

| SKU | Name | Price | Stock | Options | Main product of the variant | What the variant is |
|---|---|---|---|---|---|---|
| SHIRT | Cotton shirt | 15 | 20 | `Size*: S; M` | | |
| SHIRT-S | | | 12 | | SHIRT | `Size: S` |
| SHIRT-M | | 16 | 8 | | SHIRT | `Size: M` |

An empty cell of a new variant follows the main product, also when that changes later. SHIRT-S costs 15, and SHIRT-M has a price of its own.

Always fill in the stock. Give the main product the total of its variants, here 12 + 8 = 20. The checkout looks at both numbers, and with 0 on the main product an order for a size is held for review.

When the main product does not have the option or the value yet, it gets it.

## Rules

| Rule | |
|---|---|
| What to do | Change products and add new ones, only change, or only add |
| New products are | Off until you have looked at them, or on |
| An empty cell | Changes nothing, or empties the field |
| Brands, categories, options, attributes and filters that the shop does not have | Added, or the row is left out and you are told. The preview lists what will be added, so you find a brand that is only written differently. |
| Prices in the file are | Without VAT, or with it. Then it is taken off with the tax class of each product. |
| Change prices by % | `24` for a price list without your profit |
| Round prices | To cents, 5 cents, 10 cents or whole numbers, or up to the next price that ends in .90, .95 or .99 |
| HTML in descriptions | Only headings, lists, tables, links and pictures stay. For files that you wrote yourself you can keep all of it. |
| Products that are not in the file | Nothing, set their stock to 0, or switch them off. Only in the brands or categories that you choose. A main product that is switched off takes its variants with it. When the shop knows no product of the file, the others stay as they are. |

## Profiles

A profile keeps the columns and rules for the files of one supplier. Save it under the rules, before you look at the preview. The next file with the same columns uses it by itself. A file that has more columns the shop knows does not, so that nothing is left out: choose the profile yourself, or choose the columns.

## Automatic imports

From version 3.4.2 the shop can fetch the price list of a supplier from a web address and import it by itself, every night or every few hours.

1. Import a file of the supplier by hand once, and save its columns and rules as a [profile](#profiles).
2. Under **Automatic imports** choose **Add an automatic import**. Give it the address of the file, the profile, and when it runs. When the supplier gave you a user name and password, write them in their own fields.
3. The first file waits for you. Look at the preview and press **Import**. From then on it goes by itself. When the shop already has everything that is in the first file, there is nothing to look at and it does not wait.

The file has to be Excel (`.xlsx`) or text (`.csv`, `.tsv`, `.txt`), at an address that starts with `https://` or `http://`. When it is the same as the last time, nothing happens. So a price that you change by hand stays until the supplier sends another file with that product.

**Fetch now** gets the file at once, so that you can look at it and import it by hand.

### When it waits for you

Before anything is saved, the shop compares the file with what is there. It saves nothing, sends an email and waits when:

| What | At first |
|---|---|
| The file has fewer rows than the last one | more than 20% fewer |
| Rows have an error | more than 10% |
| Prices go up or down much | by more than 30%, on more than 5% of the products |
| A price becomes 0 | always |
| Products would have no stock any more, or be switched off | more than 20% |
| The file does not have all columns of the profile, or not its sheet | always |

You can change these for each automatic import, or leave a field empty to import anyway. Up to four products never stop it, apart from a price of 0. Open the preview to import it all the same, or delete it. The next file that is different takes its place.

It also sends an email when the file cannot be fetched or read. The same problem is not sent twice in a row.

### Good to know

- It works in the name of the user who saved it last, with the rights that this user has at that moment. When the user may not import any more, it switches itself off and sends an email.
- It can be [taken back](#take-it-back) for 30 days like every other import. Then it switches itself off, so that the next file does not do the same again.
- When somebody is importing by hand, it waits until that is finished and compares the file again.
- When an import stops in the middle, it switches itself off until you have gone on with that one or taken it back.
- The password is saved encrypted. It is never shown again, and never sent to another server. When you move the shop, copy the storage folder too: the key is in it.
- It needs the [scheduled tasks](install.md) of the server. The task is called `import_auto`. A large file can take several minutes, and the other tasks wait for up to ten of them. Give it a line of its own when that is too long: `php cron.php --task=import_auto`.
- The address has to be public. For a server in your own network, name it in `config.php` and `admin/config.php`: `define('IMPORT_HOSTS', ['stock.example.lan']);`
- **System > Features > Automatic imports** switches all of them off.

## Pictures from the web

Pictures with a web address are fetched after the products are saved, so a slow server does not hold up the rest. A picture that is in many rows is fetched and kept once. When one cannot be fetched, the product keeps the pictures it has and the result says which address did not work.

They have to be JPG, PNG, WebP or GIF, up to 15 MB each, on a public address.

## Take it back

**Take back** gives the products their old values again and deletes the new ones. Until 30 days after the import.

- What somebody changed after the import stays the way it is.
- Stock goes back by what the import added or took, so sales since then still count. It never takes a stock below 0.
- A new product that somebody ordered, or changed after the import, is switched off instead of deleted.
- Brands, categories, options and pictures that the import added stay.
- Prices that were in the shop, even for a short time, still count for the [lowest price of 30 days](legal.md#the-lowest-price-of-30-days).

## Export

**Export for import** in **Catalog > Products** saves the products of the list, with the filters you chose. **Catalog > Import** saves all of them. The file has all fields, in all languages, and each variant in a row of its own. When you import it again without changes, nothing changes.

**Export to Excel** next to it makes a list to read, with links and names. It is not for the import.

## Who can import

The user group needs `catalog/import` and the right to change `catalog/product` in **System > Users > User Groups**. A new brand, category, option, attribute or filter also needs the right to change those, and for attributes and filters their groups too. Without it, the row is left out.

**System > Features > Import products** switches it off.

## From the command line

```sh
php fc product import prices.xlsx --dry-run                 # only say what would change
php fc product import prices.xlsx --match=SKU --mode=change
php fc product import new.csv --percent=24 --round=.90 --status=on
php fc product import supplier.csv --profile="My supplier"
php fc product import supplier.csv --rest=stock --brands=8,11
php fc product imports                                      # the last ones
php fc product schedules                                    # the automatic imports
php fc product fetch "My supplier"                          # one of them now
php fc product undo 12
php fc product export products.xlsx
php fc product export prices.csv --groups=price,stock
php fc product export example.xlsx --example
```

A profile that has the same columns is used by itself here too. `php fc help product import` lists all options.

## When something is wrong

- **Rows with errors.** Open **Errors** in the result, or save **Errors as an Excel file**. It has the rows with what is wrong. Put them right in that file and import it.
- **"A formula without a result".** The program that made the file did not save what the formula gives. Open the file in Excel or LibreOffice and save it again.
- **"Do the columns look wrong?"** One long column means another sign between the columns: change it under **How the file is read**.
- **The import stopped.** Open it again and press **Go on**. No row is done twice. After two days without work the file is deleted, but you can still take back what was done.

For programs that change products every few minutes, use the [REST API](rest-api.md#many-products).

Do you write an extension? It can [add columns and kinds of files](extensions.md#the-import-of-products).
