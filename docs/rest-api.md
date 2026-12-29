# REST API

f-commerce has a built-in REST API. Other software can read and change the shop over HTTPS: a warehouse, an accounting tool, a mobile app, a script, a second shop. It speaks JSON. The same fields are used by `php fc product`, `php fc order` and `php fc customer`.

The API is **off until you turn it on**. A new shop does not answer API calls.

```sh
curl https://shop.example/admin/rest.php/v1/products?limit=5 \
  -H "Authorization: Bearer fc_3c9d…"
```

The public site documents the same API at [f-commerce.io/api](https://f-commerce.io/api).

Connect Claude Code, Codex or Grok Build with the same keys through the [MCP server](mcp.md).

## What you can do

| Resource | Read | Write |
|---|---|---|
| Store | Shop name, version, stores, languages, currencies, order statuses, stock statuses, customer groups, tax, weight and length classes, product codes | — |
| Products | List, get, filter, sort | Create, change, delete, [many at once](#many-products) |
| Stock and prices | List | Change up to 500 at once |
| Options, attributes, filters | List, get | Create, change, delete |
| Categories | List, get | Create, change, delete |
| Manufacturers | List, get | Create, change, delete |
| Customers | List, get | Create, change, delete |
| Orders | List, get, status history | Change status (stock, points, emails like the admin) |

Orders cannot be created or deleted through the API. Place orders in the shop, then read and update them here.

## The admin page

**System > REST API** has four tabs:

| Tab | |
|---|---|
| API keys | Make a key for each app. Choose what it may read or write, from which addresses, and until when. |
| Explorer | Pick an endpoint, paste a key and send real requests. It shows the status, the time, the JSON and a `curl` line to copy. |
| Request log | Every request: time, method, address, response code, key and duration. Filter by key or by 2xx, 4xx and 5xx. |
| Settings | Turn the API on or off, the rate limit, the browser origins allowed (CORS) and how long the log is kept |

The **OpenAPI** button downloads a description of the whole API (OpenAPI 3.1). Load it into Postman, Insomnia, Swagger UI or a code generator. The same file is at `GET /v1/openapi.json` and needs no key.

A user group needs `tool/rest` to open this page. Giving **modify** on it lets that group make keys.

## Turn it on

1. **System > REST API > Settings**: turn on **Status** and save. While it is off, every request gets `503` with code `disabled`.
2. **API keys > New key**: give it a name, choose its access and save.
3. Copy the key. It is shown **once**. The shop keeps only a SHA-256 fingerprint. Lost it? Press rotate. The old secret stops at once.

On Apache, rename `.htaccess.txt` to `.htaccess`. It passes the `Authorization` header to PHP. If you cannot, send the key as `X-Api-Key: fc_…` instead.

## Base address

```
https://shop.example/admin/rest.php/v1
```

If you renamed the `admin` folder, use that name. The REST API page shows the exact address.

| Call | Key |
|---|---|
| `GET /v1` | No |
| `GET /v1/openapi.json` | No |
| Everything else | Yes |

`GET /v1` returns the API name, the shop version and the OpenAPI address.

## Authentication

Send the key in a header:

```
Authorization: Bearer fc_3c9d…
```

or

```
X-Api-Key: fc_3c9d…
```

A missing, unknown, disabled or expired key gets `401` `unauthorized`.

Each key has a scope for each resource: **none**, **read**, or **read and write**.

| Scope | Endpoints |
|---|---|
| `store` | `GET /store` |
| `products` | `/products`, `/stock` |
| `options` | `/options`, `/attributes`, `/attribute-groups`, `/filters`, `/filter-groups` |
| `images` | `/images` |
| `stock` | `/stock` |
| `categories` | `/categories` |
| `manufacturers` | `/manufacturers`, `/safety-contacts` |
| `customers` | `/customers` |
| `orders` | `/orders` |

Read covers GET. Write covers POST, PATCH and DELETE, and also needs read for the same resource when the explorer or a client lists first.

A key can also have:

- **Allowed IP addresses**: one address or CIDR range per line, such as `203.0.113.7` or `10.0.0.0/8`. IPv6 works. Empty allows every address.
- **Expires on**: after this date the key stops working.
- **Status**: turn a key off without deleting it.

Nobody can make a key with scopes beyond their own admin rights.

## Endpoints

| Method | Path | Scope | |
|---|---|---|---|
| GET | `/store` | store: read | The shop and the lists other resources refer to by id |
| GET | `/products` | products: read | List products |
| POST | `/products` | products: write | Create a product |
| GET | `/products/{id}` | products: read | Get a product |
| PATCH | `/products/{id}` | products: write | Change a product. Send only the fields to change. |
| DELETE | `/products/{id}` | products: write | Delete a product |
| GET, POST | `/products/{id}/variants` | products | List, create the [variants](#many-products) of a product |
| POST | `/products/batch` | products: write | Create or change up to 100 products |
| GET, POST | `/stock` | stock | Codes, stock and price of all products and variants, 100 to 500 at a time. POST changes up to 500. |
| POST | `/images` | images: write | Add a picture to the file manager |
| GET, POST | `/options`, `/attribute-groups`, `/attributes`, `/filter-groups`, `/filters` | options | List, create |
| GET, PATCH, DELETE | The same with `/{id}` | options | Get, change, delete one that no product needs |
| GET | `/categories` | categories: read | List categories |
| POST | `/categories` | categories: write | Create a category |
| GET | `/categories/{id}` | categories: read | Get a category |
| PATCH | `/categories/{id}` | categories: write | Change a category |
| DELETE | `/categories/{id}` | categories: write | Delete a category |
| GET | `/manufacturers` | manufacturers: read | List brands |
| POST | `/manufacturers` | manufacturers: write | Create a brand |
| GET | `/manufacturers/{id}` | manufacturers: read | Get a brand |
| PATCH | `/manufacturers/{id}` | manufacturers: write | Change a brand |
| DELETE | `/manufacturers/{id}` | manufacturers: write | Delete a brand |
| GET | `/safety-contacts` | manufacturers: read | List the makers and responsible persons for [product safety](legal.md#product-safety) |
| POST | `/safety-contacts` | manufacturers: write | Create one |
| GET | `/safety-contacts/{id}` | manufacturers: read | Get one |
| PATCH | `/safety-contacts/{id}` | manufacturers: write | Change one |
| DELETE | `/safety-contacts/{id}` | manufacturers: write | Delete one that nothing uses |
| GET | `/customers` | customers: read | List customers |
| POST | `/customers` | customers: write | Create a customer |
| GET | `/customers/{id}` | customers: read | Get a customer |
| PATCH | `/customers/{id}` | customers: write | Change a customer |
| DELETE | `/customers/{id}` | customers: write | Delete a customer |
| GET | `/orders` | orders: read | List orders, newest first |
| GET | `/orders/{id}` | orders: read | An order with products, totals, history and invoice details |
| GET | `/orders/{id}/history` | orders: read | Status history of an order |
| POST | `/orders/{id}/history` | orders: write | Change the status. Stock, reward points and emails work like the admin. |

`{id}` is the numeric id.

## Paging and filters

Every list takes `page` (from 1) and `limit` (1 to 100, default 20).

| List | Filters |
|---|---|
| `/products` | `search` (words in the name), `model` (exact), `sku` (exact), `code` (any kind, also of variants), `ids`, `main_id`, `include`, `category_id`, `manufacturer_id`, `status`, `modified_since`, `sort` (`id`, `price`, `quantity`, `model`, `date_modified`, `sort_order`), `order` (`asc`, `desc`) |
| `/categories` | `search`, `parent_id` (0 for the top level), `status` |
| `/manufacturers` | `search` |
| `/customers` | `search` (name, email or telephone), `email`, `customer_group_id`, `status` |
| `/orders` | `status_id`, `customer_id`, `email`, `date_from`, `date_to` (`YYYY-MM-DD`), `modified_since` |

`modified_since` takes an ISO 8601 date and time, such as `2026-12-01T00:00:00Z`. Use it to sync only what changed.

Boolean filters accept `true` / `false` or `1` / `0`.

## Answers

One item comes in `data`. A list comes in `data` with `meta` for paging:

```json
{
  "data": [{ "id": 42, "model": "TSHIRT-01", "price": 19.9 }],
  "meta": { "page": 1, "limit": 20, "total": 57, "pages": 3 }
}
```

| Result | Status | Body |
|---|---|---|
| Read or update | 200 | `{ "data": … }` |
| Create | 201 | `{ "data": … }` and a `Location` header |
| Delete | 204 | Empty |

Text is plain text, not HTML-escaped. Prices are in the shop default currency. Dates are ISO 8601. Text in several languages is keyed by language code:

```json
"descriptions": {
  "en-gb": { "name": "Cotton T-shirt", "description": "<p>Soft and light.</p>" },
  "el-gr": { "name": "Βαμβακερό μπλουζάκι" }
}
```

SEO addresses are a list of `{ "store_id", "language", "keyword" }`.

## Store

`GET /store` returns:

| Field | |
|---|---|
| `name`, `url`, `email`, `version` | The shop |
| `currency`, `language` | Defaults |
| `stores` | `{ id, name, url }`, including store 0 |
| `languages` | `{ code, name, status }` |
| `currencies` | `{ code, title, value, status }` |
| `order_statuses`, `stock_statuses`, `customer_groups` | `{ id, name }` |
| `tax_classes`, `weight_classes`, `length_classes` | `{ id, name }` |
| `product_codes` | Enabled identifier names, such as `SKU` |
| `features` | Which [parts of the shop](features.md) are on: `{ "wishlist": true, … }` |

Use these ids when you create a product, a customer or an order status change.

## Products

Create needs `model` and at least one name in `descriptions`. Languages you leave out get the first name you send. The SEO address is made from the name when you send none.

| Field | |
|---|---|
| `model`, `location` | Text |
| `price`, `quantity`, `minimum` | Price, stock, minimum order |
| `subtract` | Take sold items off the stock |
| `stock_status_id`, `status` | Out-of-stock status, enabled |
| `image`, `images` | Path under `image/`, plus extra pictures |
| `manufacturer_id`, `tax_class_id` | Brand and tax |
| `shipping`, `points` | Needs shipping, reward points |
| `weight`, `weight_class_id` | Weight |
| `length`, `width`, `height`, `length_class_id` | Size |
| `sort_order`, `date_available` | Order and date (`YYYY-MM-DD`) |
| `descriptions` | Per language: `name`, `description`, `tag`, `meta_title`, `meta_description`, `meta_keyword` |
| `codes` | `{ "SKU": "A-1", "EAN": "…" }` |
| `categories`, `stores` | Id lists |
| `seo_urls` | Clean addresses |
| `date_added`, `date_modified` | Read only |

PATCH sends only the fields to change. Nested lists you send replace the old ones.

**Variants.** A variant is a product too, with its own `id`. When you change its main product, the variant gets the same change. It keeps its own stock, model, codes and page address, and every value that was set for the variant itself. What you send for a variant becomes its own: later changes of the main product leave it alone. In the admin this is the switch next to the field. Turn it off there to follow the main product again.

## Categories and brands

A category has `parent_id`, `image`, `sort_order`, `status`, `descriptions` (`name`, `description`, `meta_title`, `meta_description`, `meta_keyword`), `stores`, `seo_urls`, and on read `path` (ids from the top, such as `20_27`).

A manufacturer has `name`, `image`, `sort_order`, `stores` and `seo_urls`.

## Customers

| Field | |
|---|---|
| `firstname`, `lastname`, `email`, `telephone` | |
| `customer_group_id`, `store_id`, `language` | |
| `newsletter`, `status`, `safe`, `commenter` | Booleans |
| `password` | Write only. Never returned. |
| `addresses`, `date_added` | Read only |

Email must be unique. A clash answers `409` `conflict`.

## Orders

An order includes `status_id`, `status`, `store_id`, `invoice`, `customer`, `business` (invoice details, or empty for a receipt), `payment_address`, `shipping_address`, `payment_method`, `shipping_method`, `comment`, `total`, `currency`, `language`, `products`, `totals`, `history`, `date_added`, `date_modified`.

Each product line has `product_id`, `name`, `model`, `quantity`, `price`, `tax`, `total`, `reward` and `options`.

`POST /orders/{id}/history` needs `status_id`. Optional: `comment`, `notify` (email the customer), `override` (skip fraud checks). Get status ids from `GET /store`.

## Examples

Create a product:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/products \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"model":"TSHIRT-01","price":19.9,"quantity":10,"status":true,
       "codes":{"SKU":"TS-01"},"categories":[20],
       "descriptions":{"en-gb":{"name":"Cotton T-shirt"}}}'
```

Change stock and price:

```sh
curl -X PATCH https://shop.example/admin/rest.php/v1/products/42 \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"quantity":25,"price":17.5}'
```

List orders changed today:

```sh
curl "https://shop.example/admin/rest.php/v1/orders?modified_since=2026-12-22T00:00:00Z" \
  -H "Authorization: Bearer $KEY"
```

Mark an order as shipped and email the customer:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/orders/1001/history \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"status_id":3,"comment":"On its way","notify":true}'
```

Create a customer:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/customers \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"firstname":"Maria","lastname":"Papadopoulou","email":"maria@example.com","status":true}'
```

Sync products that changed:

```sh
curl "https://shop.example/admin/rest.php/v1/products?modified_since=2026-12-01T00:00:00Z&limit=100" \
  -H "Authorization: Bearer $KEY"
```

## Many products

From f-commerce 3.4.0 a program can keep a whole catalog up to date.

### Stock and prices

A warehouse or a till sends what changed, up to 500 lines at a time. Products and variants are found by SKU, or by another code, `model` or `id` in `match`:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/stock \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"items":[{"sku":"TS-01","quantity":25},{"sku":"TS-02","price":17.5},{"sku":"TS-03","add":-2}]}'
```

`quantity` is the new stock. `add` is how many came in, or went out when it is below 0. Use `add` when two systems sell the same product.

The key needs only the scope **stock**: it can read and change codes, stock and prices, and nothing else. A key for products can do it too.

### Several products in one request

```sh
curl -X POST https://shop.example/admin/rest.php/v1/products/batch \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -H "Idempotency-Key: import-2026-12-25-1" \
  -d '{"match":"SKU","products":[
        {"codes":{"SKU":"TS-01"},"price":18.9},
        {"codes":{"SKU":"TS-09"},"model":"TS-09","descriptions":{"en-gb":{"name":"Linen T-shirt"}}}]}'
```

A product that is there is changed and one that is not is created. `"create": false` only changes. Each one is saved by itself, so a mistake in one does not stop the others. The answer is `200` and says what happened to each:

```json
{
  "data": [
    { "index": 0, "id": 42, "result": "changed" },
    { "index": 1, "id": null, "result": "error", "error": { "code": "invalid", "message": "…", "fields": { "…": "…" } } }
  ],
  "meta": { "created": 0, "changed": 1, "same": 0, "errors": 1 }
}
```

### Options, attributes, filters and the rest of a product

`GET /products/{id}` has everything. A list has the main fields, and more with `include`: `stores`, `images`, `seo_urls`, `options`, `attributes`, `filters`, `discounts`, `related`, `variants`, with commas between them.

| Field | |
|---|---|
| `options` | `[{"option": "Size", "required": true, "values": [{"value": "S"}, {"value": "M", "price": 2}]}]`. Send the `id` of those that stay. |
| `attributes` | `[{"attribute": "Size > Width", "text": "20 cm"}]`, or a text for each language |
| `filters`, `related` | Lists of ids |
| `discounts` | Sale prices and quantity discounts: `price`, `type` (`fixed`, `subtract`, `percent`), `quantity`, `sale`, `date_start`, `date_end`, `customer_group_id` |

The options, attributes and filters have to be in the shop. Make them with `/options`, `/attributes` and `/filters`: a key needs the scope **options** for that, but not to use them in a product. The `id` of an option or a value always means the same one. Leave it out for another one.

### Variants

Make one with `POST /products/{id}/variants`. It needs `model` and `values`, and has all the rest from its main product:

```json
{ "model": "TS-01-M", "values": { "Size": "M", "Colour": "Red" }, "quantity": 8 }
```

`own` in the answer lists what the variant has by itself. `"follow": ["price"]` gives the value of the main product back to it. Its stock, model and codes are always its own. `GET /products?main_id=42` lists the variants of a product.

### Pictures

`POST /images` takes a file (`multipart/form-data`), a public web address (`url`) or the picture in base64 (`data`), up to 15 MB. Use the `path` of the answer in `image` and `images` of a product. The key needs the scope **images**.

### The same request again

When the answer of a POST gets lost, you do not know if it was done. Send your own name for each request in `Idempotency-Key`, such as a UUID. Then you can send the same request again: it is not done twice and you get the first answer. The shop keeps it for a day. After an error with your data (`4xx`) put it right and send it with the same name. After a `500` look at what was saved first, then use a new name.

## Errors

```json
{
  "error": {
    "code": "invalid",
    "message": "Some fields are not valid.",
    "fields": { "model": "Model must be 1 to 64 characters." }
  }
}
```

| Status | Code | When |
|---|---|---|
| 400 | `bad_request` | The body is not valid JSON |
| 401 | `unauthorized` | No key, an unknown key, a key that is off or expired |
| 403 | `forbidden` | The key's scope does not allow this, or the request comes from an address the key does not allow |
| 404 | `not_found` | No such address or item |
| 405 | `method_not_allowed` | The address exists, the method does not |
| 409 | `conflict` | An email or SEO keyword that is already used |
| 409 | `in_progress` | The same request with this `Idempotency-Key` is still running. Ask again in a moment. |
| 413 | `too_large` | The body is larger than 2 MB. Send it in several requests. |
| 422 | `invalid` | Fields are wrong: see `fields` |
| 422 | `idempotency_key_used` | This `Idempotency-Key` was used for another request |
| 429 | `too_many_requests` | Over the rate limit: wait the seconds in `Retry-After` |
| 500 | `server_error` | Something broke. Details are in the shop error log, not in the answer. |
| 503 | `disabled` | The API is turned off |

## Rate limit

Each key may make a number of requests per minute (default 120, set in Settings, 0 means no limit). Every answer says where you are:

```
X-RateLimit-Limit: 120
X-RateLimit-Remaining: 117
```

Over the limit, the answer is `429` and `Retry-After` is the seconds to wait.

## Browsers (CORS)

Servers can call the API from anywhere. A web page on another site can only call it when its origin is listed in Settings > **Allowed browser origins**, one per line, such as `https://app.example.com`. `*` allows every site; use it only for keys that are read only. Keep keys with write access out of web pages anyone can open.

The shop itself does not send `Access-Control-Allow-Origin: *`. Only the origins you allow get CORS headers.

## Command line

`php fc product`, `php fc order` and `php fc customer` use the same fields. `--json=<file>` takes the same JSON as `POST /v1/products` or `/v1/customers`. `--format=json` prints what `GET` returns. See [command line](cli.md).

## Good practice

- One key per app, with only the scopes it needs. Turn a key off when an app is retired.
- Add the app's server address to the key's allowed IP addresses.
- Give keys an expiry date and rotate them.
- Use HTTPS. The key travels in every request.
- Look at the request log now and then.
- Prefer `modified_since` over downloading the whole catalog on every sync.
