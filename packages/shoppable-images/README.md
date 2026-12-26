# phil/shoppable-images

**Images where each object links to its product page.**

phil/shoppable-images is a plain PHP library.

A photo of a living room, a costume or a shelf carries hotspots, each placed in percent of the image so it follows the
image when it is resized. Each hotspot is a button named by its product that opens the product's card — its name, a
link to its page, its price when the channel shows it, a button that adds it to the cart — in a native popover,
reached by the keyboard and screen readers without JavaScript; a Stimulus controller places the card beside its
hotspot. Under the image, the list of its products is the fallback where popovers are not supported.

A hotspot names a SKU; the application gives the card of each product from its catalogue, and a product it gives no
card for — unknown, or hidden by the channel — is left out of the image. An editor for the administration places the
hotspots, by pointer, by keyboard or by typing their positions.

## Status

| Part | State |
|---|---|
| Hotspots in hundredths of a percent, and the image they sit on | Implemented and tested |
| Product cards, given by the application | Implemented and tested |
| The HTML: buttons, native popovers, product list | Implemented and tested |
| A Stimulus controller placing the hotspots and the card beside its hotspot | Implemented; tested in Chrome in an application with AssetMapper |
| An add-to-cart button on the card | Implemented and tested |
| The editor of the hotspots, for the administration | Implemented and tested; its controller tested in Chrome |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the Stimulus controllers. |
| [Usage](doc/usage.md) | Describing an image, giving its product cards, its HTML and CSS, adding to the cart, and the editor. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The PHP and Node tests, and the browser suite. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/shoppable-images
```

```php
use Phil\ShoppableImages\{Hotspot, InMemoryProductCards, Position, ProductCard, ShoppableImage, ShoppableImageRenderer};

$image = new ShoppableImage('/images/salon.jpg', 'A living room with a lamp and a sofa', 1200, 800, [
    new Hotspot(Position::percent(12.5, 40), 'LAMP-01'),
    new Hotspot(Position::percent(50, 75), 'SOFA-02'),
]);

$renderer = new ShoppableImageRenderer(new InMemoryProductCards(
    new ProductCard('LAMP-01', 'Brass lamp', '/products/lamp-01', '$49.00'),
    new ProductCard('SOFA-02', 'Velvet sofa', '/products/sofa-02'),
));

echo $renderer->render($image, 'salon');
```

## Requirements

PHP 8.5 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
