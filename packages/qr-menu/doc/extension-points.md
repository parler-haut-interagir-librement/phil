# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store a menu | Keep `MenuJson::encode()`, or `toArray()` in a JSON column |
| Offer the menu in several languages | Keep one menu per language, with the same ids, and pick it by the guest's language |
| Write the page in another language | Pass `MenuHtml::render()` a `Wording` built from the application's translations |
| Style the page | Style the classes `MenuHtml` writes, such as `qr-menu-item` and `isSoldOut`; the page holds no style of its own |
| Lay the page out otherwise | Write it from `Menu::listed()`, and keep the allergens, diets and sold-out items in words |
| Sell out items from the inventory | Call `Menu::withAvailability()` when the stock reaches zero, and store the new menu |
| Retire a printed code | Draw a new `Spot` for the table, and stop finding the old token |
| Draw the code otherwise | Pass `MenuQr` a `SvgWriter` with its colours and size, or another error correction level |
