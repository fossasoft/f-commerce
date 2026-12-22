# Storefront

How the shop behaves for visitors: the cart, search, lists of products and the labels on them. It is in **Design > Storefront**, with settings for each store.

## Cart

The cart opens as a panel from the side, where visitors change quantities, remove products and see the total. It can also be the older menu under the cart button.

After "Add to cart" the shop opens the panel, shows a pop-up with suggestions, or shows a short message.

**Suggestions** are the related products of what is in the cart. Set them in Catalog > Products > Links. When there are too few, others from the same category fill the list. Products that are sold out are left out.

## Free shipping

A bar in the cart shows how much is left for free shipping. The amount comes from the Free Shipping method and from each [shipping rule](extensions.md#badges-and-the-free-shipping-bar) with a cost of 0, whichever is nearer. Or you set one here when free shipping comes from another method. The bar only tells visitors about it: the method or the rule gives the free shipping. When free shipping has a weight limit, the bar hides for heavier carts.

## Search

Products, categories and brands show while the visitor types. The arrow keys go through them. Products in stock come first, then names that start with the word.

## Product lists

- **Change without loading the page**: filters, order and pages change the list at once. Each choice has its own address, so it can be shared, and the back button works.
- **More products**: page numbers, a "Load more" button, or more products while scrolling.
- **Products of subcategories**: a category also shows what is in the categories under it.

### Filters

The **Filter** module shows price, brand, "In stock", "On sale", and the filters you gave the category (Catalog > Filters). It leaves out a filter that would change nothing. New shops have it on category pages. Add it to other layouts in Design > Layouts: it also works on search, brand and special offer pages. On a phone the filters open as a panel.

## Badges

Small labels on products: sale percentage, new, free shipping, free cash on delivery, few left and sold out.

## Pictures

With **WebP pictures** the shop sends product pictures as WebP, usually less than half the size. Your own files stay as they are.

## For theme developers

The templates carry the settings in `data-fc-*` attributes and `common.js` does the rest, so a theme can move the parts or leave them out:

| Attribute | |
|---|---|
| `data-fc-cart` | A link to the cart that opens the panel. The value is the panel's address. |
| `data-fc-suggest` | A search form that shows results while typing |
| `data-fc-list` on `#product-results` | A list that changes without loading the page: `1` or `0` |
| `data-fc-go` | A link or a menu that shows another list |
| `data-fc-filter-open` | A button that opens the filters as a panel |

The new templates are `common/cart_panel.twig`, `common/cart_added.twig`, `common/suggest.twig`, `common/free_shipping.twig` and `common/search_suggest.twig`. A product card gets `badges`, each with a `code` and a `text`.

### Events

```js
$(document).on('fc:added', function(e, added) {
    // added.product_id, name, model, brand, quantity, price, currency
});
```

`fc:cart` runs when the cart changes, and `fc:list` when a list was filled again. `fc.cart()` opens the cart panel, and `fc.go(address)` shows another list.
