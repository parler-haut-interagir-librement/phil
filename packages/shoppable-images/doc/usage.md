# Usage

## Describing an image

A `ShoppableImage` holds the address of the file, its text alternative, its width and height in pixels, and its
hotspots in reading order. The text alternative is required: the image shows products, so it is never decorative.

A `Hotspot` places a SKU at a `Position`, in hundredths of a percent of the image from its top left corner:
`new Position(1250, 4000)` and `Position::percent(12.5, 40)` are the same point. A point outside the image is refused.
The same SKU may appear at several hotspots; the product list names it once.

An image has from 1 to 50 hotspots, and a SKU at most 64 characters, none of them a control character.

## Giving the product cards

The renderer asks a `ProductCards` for the cards of the image's SKUs, in one call. A card holds the product's name,
the address of its page — an `http(s)` address or a path of the site, never `javascript:` or `data:` — and its price as
the application formats it. An `AddToCart`, when the product can be ordered from the image, gives its card a form.

With `phil/commerce-catalog-bundle`, the application gives no card for a `ListedProduct` whose offer is not reachable,
and no price when its offer does not show it. A SKU without a card is left out: its hotspots and its line of the list
are not written. The package, a library, depends on no bundle: the application writes the card of a product, such as
this one, whose page, price, cart address and CSRF token it already knows.

```php
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\ShoppableImages\{AddToCart, ProductCard};

function card(ListedProduct $product, string $page, string $price, string $cart, string $token): ?ProductCard
{
    if (!$product->offer->isReachable()) {
        return null;
    }

    return new ProductCard(
        $product->sku,
        $product->name,
        $page,
        $product->offer->priceShown ? $price : null,
        $product->offer->orderable && !$product->isFamily()
            ? new AddToCart($cart, ['sku' => $product->sku, 'quantity' => '1', '_token' => $token])
            : null,
    );
}
```

A family has no form: its buyer chooses a variant on its page.

## Adding to the cart

`AddToCart` holds the address the form posts to and its hidden fields, at most 20, named as the application's cart
reads them. The address is a path of the site, never another site: the fields carry its CSRF token. The form is a plain
`POST`, which works without JavaScript; the application checks the token, the product and the quantity as it does for
any other form of its cart. A page that holds a CSRF token of the session, or a product
reserved to an audience, is not kept in a shared cache.

`InMemoryProductCards` holds cards given once, for tests and for pages whose products are known in advance.

## The HTML

`ShoppableImageRenderer::render($image, $id)` writes a `figure`. The id, a letter followed by letters, digits, `-` or
`_`, is unique in the page; the cards are numbered from it in the order of the hotspots shown, so no other id of the
page starts with it and a dash: `salon` and `salon-1` would collide.

- Each hotspot is a `button` whose text is the product's name and whose `popovertarget` opens its card, a `div` with
  the `popover` attribute and the `dialog` role: the browser opens and closes it, gives the next Tab to its first link,
  and closes it on Escape.
- The list of the products, under the image, is read in order by screen readers and stays where popovers are not
  supported. It has the same form to add to the cart as the cards.
- Every text and address is escaped; invalid UTF-8 is replaced by U+FFFD rather than dropped.

## The words of the page

The package adds two texts: the name of the product list and the add-to-cart button. `ShoppableImageLabels::english()`
is the default, `ShoppableImageLabels::french()` is ready, and `new ShoppableImageLabels(...)` takes the application's
translations. They are given to the renderer, or to `render()` for one image.

```php
$renderer = new ShoppableImageRenderer($cards, ShoppableImageLabels::french());

echo $renderer->render($image, 'salon');
echo $renderer->render($image, 'living-room', ShoppableImageLabels::english());
```

## The controller and the CSS

The position of a hotspot is written in `data-x` and `data-y`, never in a `style` attribute: the page holds under a
Content-Security-Policy without `unsafe-inline`. The `hotspots` controller sets it as `--x` and `--y` on the button,
marks the figure with `data-placed`, and places each card beside its button when it opens, inside the window, as the
page scrolls.

Without JavaScript, the buttons stay under the image with their names shown, and still open their cards, which the
browser centres.

`shoppable-image.css` holds the least the image needs: the buttons over the image once the figure is `data-placed`, at
the 24 pixels WCAG 2.2 asks of a target (2.5.8), as the links and buttons of the cards and of the list, and the names
of the hotspots hidden from the eye only. An application styles the
`shoppable-image__hotspot`, `shoppable-image__card`, `shoppable-image__price` and `shoppable-image__products` classes
over it.

## Placing the hotspots

`HotspotEditorRenderer` writes the fields of an image's hotspots, a `fieldset` the application puts in a form of its
administration, with its own CSRF token and submit button. `SubmittedHotspots` reads what the form sends.

```php
use Phil\ShoppableImages\Editor\{EditedImage, EditorLabels, HotspotEditorRenderer, SubmittedHotspots};

$editor = new HotspotEditorRenderer(EditorLabels::english());
$edited = new EditedImage('/images/salon.jpg', 'A living room with a lamp and a sofa', 1200, 800);

// Shown the first time, or EditedImage::of($image) for an image that already has hotspots.
echo $editor->render($edited, 'salon-hotspots', 'hotspots', ['LAMP-01' => 'Brass lamp', 'SOFA-02' => 'Velvet sofa']);

// Once the user's right and the CSRF token are checked.
$submitted = SubmittedHotspots::read($request->request->all()['hotspots'] ?? null);

if ($submitted->isValid()) {
    $hotspots = $submitted->hotspots();
} else {
    echo $editor->render($edited->with($submitted), 'salon-hotspots');
}
```

- Each hotspot is a row: its SKU, its distance from the left and from the top in percent, and a box that removes it.
  Without JavaScript, three blank rows add some; a row left blank is dropped.
- The `editor` controller shows a marker on the image for each row. A click on the image places the row whose SKU waits
  for a position, or fills a blank one; a marker is dragged by a pointer or moved by the arrow keys — one percent, or a
  tenth with Shift —, and buttons add a row or change the reading order. The fields of a row marked for removal are
  disabled, so none of them stops the form. The hint above the image, which speaks of the markers, shows only with it.
  The fields stay the way that needs no dragging (WCAG 2.2, 2.5.7).
- The fourth argument suggests products as the user types a SKU. Whether a SKU exists is for the application to check:
  the package only refuses one no product could have.
- `isValid()` is false with a row to correct, with more than 50 hotspots, or without the fields of the editor; each
  problem is then shown beside its field. `hotspots()` is empty when the user removed them all: the application decides
  whether the image is then shown without hotspots, since a `ShoppableImage` has at least one.

The application stores the hotspots as it likes: two integers and a SKU each, `position->x`, `position->y` and `sku`.
