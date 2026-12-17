# phil/digital-downloads

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-downloads/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-downloads)

**Sell files and deliver them: one download page per buyer without an account, short-lived signed links, rights fixed
at purchase, PDF stamped.**

phil/digital-downloads grants the files of a product when an order is paid, and delivers them. The buyer needs no
account: their address gets one **download page**, at a secret address sent by email, which lists every purchase made
with that address. From it, they get **download links** signed for a few minutes, as often as they like.

- **Rights fixed at purchase**: an `Entitlement` keeps the files the product sold when it was paid. A file withdrawn
  later stays with those who bought it; a new version replaces the old one for everyone; a file added later goes to
  earlier buyers too, unless it is kept for later buyers. A refund revokes the rights of the order, and their links stop
  at once.
- **No account, no counter**: the page's secret is 256 bits, of which only the SHA-256 is kept, and a new page ends the
  previous one. Downloads are neither counted nor limited: nothing locks a file the buyer paid for.
- **Signed links**: Symfony's `UriSigner` signs each link with the application's secret and an expiry, 15 minutes by
  default, from 1 minute to 1 day; the purchase is checked again at the download.
- **Free files against an address, by double opt-in**: a product marked `free` is given by `Giveaways` to an address
  that asked for it and opened the link sent there, once; a request repeated within a minute sends nothing, and an
  unconfirmed one is purged after a day by default.
- **PDF stamped by context**: the PDF of a product are stamped by [phil/pdf-watermark](../pdf-watermark/README.md) with
  the holder's name, or address, and the order. A free product is stamped by default, a product for sale is not; each
  product may say otherwise with `watermark`.
- **Served by the web server**: the package says what to serve; the application serves a file without a mark straight
  from its storage, by `BinaryFileResponse` and `X-Sendfile` with FrankenPHP, and caches a stamped PDF.

It is a plain PHP library on `symfony/http-foundation`, `psr/clock` and Doctrine DBAL. The emails, the routes and the
templates belong to the application, or to phil/digital-downloads-bundle; the application calls `grant()` and
`revokeOrder()` from its own order events.

## Status

| Part | State |
|---|---|
| Products, files, formats and versions, and the rights fixed at purchase | Implemented and tested |
| The grant and the refund of an order, idempotent | Implemented and tested |
| The download page by secret address, and the signed links | Implemented and tested |
| Free products against a confirmed address, by double opt-in | Implemented and tested |
| The PDF stamped with the holder's name and order, by default for free products only | Implemented and tested |
| The stores in memory and in Doctrine DBAL, with their tables | Implemented and tested |
| The rights of 0.1 moved to the address of their order, the keys two mailboxes share refused | Implemented and tested |
| The emails, the routes and the templates | Not in the library: phil/digital-downloads-bundle provides them |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the services and the tables. |
| [Delivery](doc/delivery.md) | Granting, refunding, free files against an address, the download page, the links, serving the files, new versions. |
| [Extension points](doc/extension-points.md) | The catalogue, the store, the storage, and what is stable. |
| [Testing](doc/testing.md) | The tests, testing code that sells and delivers. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/digital-downloads
```

```php
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Giveaways;
use Symfony\Component\HttpFoundation\UriSigner;

$downloads = new Downloads(new DbalEntitlementStore($connection), $catalog, new UriSigner($secret), $clock);

// The order is paid.
$downloads->grant($order->number, $order->email, 'field-guide', $order->buyerName);
$secret = $downloads->issuePage($order->email); // put it in the address of the page sent by email

// On the page, then at the download.
$shelf = $downloads->shelf($secret);
$link = $downloads->link($secret, $entitlementId, 'book', 'pdf', $urlOfTheDownloadRoute);
$delivery = $downloads->deliver($request);

// A free product, against a confirmed address.
$giveaways = new Giveaways($downloads, $catalog, new DbalClaimStore($connection), $clock);
$secret = $giveaways->request($email, 'sample-chapter'); // put it in the address of the confirmation link
$right = $giveaways->confirm($secret);                  // when the link is opened and confirmed
```

## Requirements

PHP 8.5 or later with the extensions `mbstring` and `sodium`, `doctrine/dbal` 4.6, `symfony/http-foundation` 8.2,
`psr/clock` and `phil/pdf-watermark`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
