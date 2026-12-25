# REST API

The REST API lets other software read and change the shop: a warehouse system, an accounting tool, a mobile app, a script. It speaks JSON over HTTPS.

```sh
curl https://shop.example/admin/rest.php/v1/products?limit=5 \
  -H "Authorization: Bearer fc_3c9d…"
```

## The admin page

System > REST API has four tabs:

| Tab | |
|---|---|
| API keys | Make a key for each app. Choose what it may read or write, from which addresses, and until when. |
| Explorer | Pick an endpoint, paste a key and send real requests. It shows the status, the time, the JSON and a `curl` line to copy. |
| Request log | Every request: time, method, address, response code, key, address and duration. Filter by key or by 2xx, 4xx and 5xx. |
| Settings | Turn the API on or off, the rate limit, the browser origins allowed (CORS) and how long the log is kept |

The **OpenAPI** button downloads a description of the whole API (OpenAPI 3.1). Load it into Postman, Insomnia, Swagger UI or a code generator.

## Turn it on

1. System > REST API > Settings: turn on **Status** and save. While it is off, every request gets `503`.
2. API keys > **New key**: give it a name, choose its access and save.
3. Copy the key. It is shown **once**: the shop keeps only a fingerprint (SHA-256) of it. Lost it? Press the rotate button for a new secret. The old one stops working at once.

On Apache, rename `.htaccess.txt` to `.htaccess`. It passes the `Authorization` header to PHP, which Apache does not do by itself. If you cannot, send the key as `X-Api-Key: fc_…` instead.

## Addresses

The API lives at `https://shop.example/admin/rest.php/v1`. If you renamed the `admin` folder, use that name. The page shows the exact address.

`GET /v1` and `GET /v1/openapi.json` need no key.

## Keys and scopes

Send the key in a header:

```
Authorization: Bearer fc_3c9d…
```

Each key has a scope for each resource: **none**, **read** or **read and write**.

| Scope | Endpoints |
|---|---|
| store | `GET /store` |
| products | `/products`, `/stock` |
| options | `/options`, `/attributes`, `/attribute-groups`, `/filters`, `/filter-groups` |
| images | `/images` |
| stock | `/stock` |
| categories | `/categories` |
| manufacturers | `/manufacturers`, `/safety-contacts` |
| customers | `/customers` |
| orders | `/orders` |

A key can also have:

- **Allowed IP addresses**: one address or CIDR range per line, such as `203.0.113.7` or `10.0.0.0/8`. IPv6 works too. Empty allows every address.
- **Expires on**: after this date the key stops working.
- **Status**: turn a key off without deleting it.

## Endpoints

| Method | Path | Scope | |
|---|---|---|---|
| GET | `/store` | store: read | The shop, its stores, languages, currencies and the lists other resources refer to (order statuses, stock statuses, customer groups, tax, weight and length classes, product codes), and which [features](features.md) are on |
| GET | `/products` | products: read | List products |
| POST | `/products` | products: write | Create a product |
| GET | `/products/{id}` | products: read | Get a product |
| PATCH | `/products/{id}` | products: write | Change a product (send only the fields to change) |
| DELETE | `/products/{id}` | products: write | Delete a product |
| GET, POST | `/products/{id}/variants` | products | List, create the [variants](#many-products) of a product |
| POST | `/products/batch` | products: write | Create or change up to 100 products |
| GET, POST | `/stock` | stock | Codes, stock and price of all products and variants, 100 to 500 at a time. POST changes up to 500. |
| POST | `/images` | images: write | Add a picture to the file manager |
| GET, POST | `/options`, `/attribute-groups`, `/attributes`, `/filter-groups`, `/filters` | options | List, create |
| GET, PATCH, DELETE | The same with `/{id}` | options | Get, change, delete one that no product needs |
| GET, POST | `/categories` | categories | List, create |
| GET, PATCH, DELETE | `/categories/{id}` | categories | Get, change, delete |
| GET, POST | `/manufacturers` | manufacturers | List, create |
| GET, PATCH, DELETE | `/manufacturers/{id}` | manufacturers | Get, change, delete |
| GET, POST | `/safety-contacts` | manufacturers | List, create the makers and responsible persons for [product safety](legal.md#product-safety) |
| GET, PATCH, DELETE | `/safety-contacts/{id}` | manufacturers | Get, change, delete |
| GET, POST | `/customers` | customers | List, create |
| GET, PATCH, DELETE | `/customers/{id}` | customers | Get, change, delete |
| GET | `/orders` | orders: read | List orders, newest first |
| GET | `/orders/{id}` | orders: read | An order with its products, totals and history |
| GET | `/orders/{id}/history` | orders: read | Status history of an order |
| POST | `/orders/{id}/history` | orders: write | Change the status of an order. Stock, reward points and emails work like in the admin. |

### Variants

A variant is a product too, with its own `id`. When you change its main product, the variant gets the same change. It keeps its own stock, model, codes and page address, and every value that was set for the variant itself. What you send for a variant becomes its own: later changes of the main product leave it alone. In the admin this is the switch next to the field. Turn it off there to follow the main product again.

### Filters

All lists take `page` (from 1) and `limit` (1 to 100, default 20).

| List | Filters |
|---|---|
| `/products` | `search` (words in the name), `model`, `sku`, `code` (any kind, also of variants), `ids`, `main_id`, `include`, `category_id`, `manufacturer_id`, `status`, `modified_since`, `sort` (`id`, `price`, `quantity`, `model`, `date_modified`, `sort_order`), `order` (`asc`, `desc`) |
| `/categories` | `search`, `parent_id` (0 for the top level), `status` |
| `/manufacturers` | `search` |
| `/customers` | `search` (name, email or telephone), `email`, `customer_group_id`, `status` |
| `/orders` | `status_id`, `customer_id`, `email`, `date_from`, `date_to` (`YYYY-MM-DD`), `modified_since` |

`modified_since` takes an ISO 8601 date and time, such as `2026-12-01T00:00:00Z`. Use it to sync only what changed.

### Answers

One item comes in `data`. A list comes in `data` with `meta` for paging:

```json
{
  "data": [{ "id": 42, "model": "TSHIRT-01", "price": 19.9, "...": "..." }],
  "meta": { "page": 1, "limit": 20, "total": 57, "pages": 3 }
}
```

Create answers `201` with a `Location` header. Delete answers `204` with no body.

Text is plain text, not HTML-escaped. Prices are in the shop's default currency. Dates are ISO 8601. Text in several languages is keyed by language code:

```json
"descriptions": {
  "en-gb": { "name": "Cotton T-shirt", "description": "<p>Soft and light.</p>" },
  "el-gr": { "name": "Βαμβακερό μπλουζάκι" }
}
```

## Examples

Create a product. Only `model` and one name are required. Languages you leave out get the first one you send. The SEO address is made from the name when you send none.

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

Mark an order as shipped and email the customer:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/orders/1001/history \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"status_id":3,"comment":"On its way","notify":true}'
```

Get the status ids first from `GET /store` (`order_statuses`).

Create a customer. The password is optional and never returned:

```sh
curl -X POST https://shop.example/admin/rest.php/v1/customers \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"firstname":"Maria","lastname":"Papadopoulou","email":"maria@example.com","status":true}'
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

Errors have one shape:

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
| 500 | `server_error` | Something broke. The details are in the shop's error log, not in the answer. |
| 503 | `disabled` | The API is turned off |

## Rate limit

Each key may make a number of requests per minute (default 120, set in Settings, 0 means no limit). Every answer says where you are:

```
X-RateLimit-Limit: 120
X-RateLimit-Remaining: 117
```

## Browsers (CORS)

Servers can call the API from anywhere. A web page on another site can only call it when its origin is listed in Settings > **Allowed browser origins**, one per line, such as `https://app.example.com`. `*` allows every site; use it only for keys that are read only. Keep keys with write access out of web pages anyone can open.

## Good practice

- One key per app, with only the scopes it needs. Turn a key off when an app is retired.
- Add the app's server address to the key's allowed IP addresses.
- Give keys an expiry date and rotate them.
- Use HTTPS. The key travels in every request.
- Look at the request log now and then.
