# phil/qr-menu

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/qr-menu/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/qr-menu)

**Menus read from a QR code: allergens, sold-out items, accessible HTML, schema.org JSON-LD and printed cards.**

phil/qr-menu is a plain PHP library.

A guest scans the code on the table and reads the menu on the phone: no application to install, a web page. The
library keeps the menu in immutable objects, always valid: sections, items priced in one currency with
`phil/money`, the allergens each item contains and the diets it suits, and variants such as sizes, each with its own
price. An item that sells out stays on the menu, greyed and named so; a hidden one leaves it until it comes back.

The menu is written as a page that reads in order by keyboard and screen reader, with no script, and as schema.org
JSON-LD for search engines. It is stored in a strict JSON of its own. Each table or counter is a spot under a token
drawn at random, so that no guest reaches another table's address by changing a digit; its card, printed by
`phil/qr-code`, shows the code and the short address written out, for a guest without a camera.

Reading the menu is all this package does. Ordering, paying and picking up at the counter are other packages', put
together by the application: the commerce modules, `phil/local-pickup` and `phil/reservation`.

## Status

| Part | State |
|---|---|
| `Menu`, `MenuSection`, `MenuItem` and `Variant`: a valid menu in one currency, at most 100 sections and 1000 items | Implemented |
| The fourteen declared allergens and six diets of each item | Implemented |
| Items and variants sold out, back or hidden while guests read the menu | Implemented |
| `MenuJson`: the stored form, strict, each error with its place | Implemented |
| `MenuHtml`: the accessible page, in English, in French or in the application's words | Implemented |
| `MenuJsonLd`: the menu as schema.org `Menu` | Implemented |
| `Spot` and `MenuQr`: unguessable addresses, the code and its printed card | Implemented |
| Ordering and paying from the menu | Not planned: the commerce modules and `phil/local-pickup` |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Building and storing a menu, selling out, the page, the JSON-LD, the spots and their cards. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/qr-menu
```

```php
use Phil\QrMenu\{Availability, MenuQr, Spot};
use Phil\QrMenu\Format\MenuJson;
use Phil\QrMenu\Html\MenuHtml;

$menu = MenuJson::decode(file_get_contents('menu.json'));
$menu = $menu->withAvailability('latte', Availability::SoldOut);

echo MenuHtml::render($menu);
echo new MenuQr()->card(Spot::create('Table 4'), 'https://menu.example.com/m');
```

## Requirements

PHP 8.5 or later, with the intl and mbstring extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
