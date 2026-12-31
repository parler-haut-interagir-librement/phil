# phil/wallet-passes

**Make, sign and update passes for Apple Wallet and Google Wallet: tickets, coupons, cards, their save links and the
update service.**

phil/wallet-passes is a plain PHP library. It makes a signed `.pkpass` file for Apple Wallet and a signed link for
Google Wallet, then updates or cancels what it gave. The application keeps its own tables, routes and buttons.

- **Several languages in one pass**: the phone shows its own, or the default one.
- **Verified before the phone sees it**: certificate, key, intermediate, images, contrast of the colors.
- **The whole update service of Apple**: registrations, changed passes, new versions, notifications.
- **No personal data in a Google link**: it holds identifiers only.
- **The name of the holder stays with you**: Google gets it only if the application gives it.
- **Secrets stay secret**: no key, token or barcode in a message, a dump or a log.

It does not decide whether a ticket is valid, admit anyone, send an email or keep any data.

This project is not affiliated with Apple or Google. The package ships none of their certificates, images or buttons.

## Status

Tested with certificates, keys and answers made for the tests: no pass was opened on a phone yet, and neither Apple nor
Google was called. Try yours on real phones before you open a sale: see [Testing](doc/testing.md#on-real-phones).

| Part | State |
|---|---|
| Apple: event tickets, coupons, store cards, generic passes | Implemented and tested |
| Apple: update service and notifications | Implemented and tested |
| Google: event tickets and generic passes | Implemented and tested |
| Google: save links | Implemented and tested |
| Apple: boarding passes, several passes in one file, NFC | Not supported |
| Google: loyalty cards, offers, gift cards, callbacks | Not supported |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Certificates and accounts](doc/accounts.md) | What to ask Apple and Google for, and where to keep it. |
| [Apple Wallet](doc/apple.md) | Making a pass, its images, and keeping it up to date. |
| [Google Wallet](doc/google.md) | Classes, objects, links, updates and cancelling. |
| [In a Symfony application](doc/symfony.md) | Every setting, the routes, and the pass as it is now, ready to copy. |
| [A registry in a database](doc/registry.md) | The tables and the class that keep the passes and the devices. |
| [Showing the buttons](doc/buttons.md) | An accessible page around the passes. |
| [Privacy and limits](doc/privacy.md) | What goes to whom, erasing, and what a pass cannot do. |
| [Extension points](doc/extension-points.md) | What the application implements, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and those of your registry. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/wallet-passes
```

```php
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\SigningIdentity;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\LocalizedText;

$identity = SigningIdentity::fromPem($certificate, $privateKey, '/path/to/wwdr.pem', 'pass.org.example.ticket', 'TEAM123456', $clock);

$pass = new ApplePass(
    PassStyle::EventTicket,
    '0190f6a0-0000-7000-8000-000000000001',
    'Example Hall',
    LocalizedText::of('en', ['en' => 'Ticket for the Big Night', 'fr' => 'Billet de la Grande nuit']),
    [new Barcode(BarcodeFormat::Qr, $admissionCode, $admissionCode)],
    new Fields(primary: [
        Field::dateTime('starts', LocalizedText::of('en', ['en' => 'Starts', 'fr' => 'Début']), $startsAt),
    ]),
    Artwork::of(['icon.png' => $icon, 'icon@2x.png' => $icon2x]),
);

$file = new PassPackager($identity, $clock)->package($pass);
```

Send `$file` with the content type `PassPackager::MEDIA_TYPE`.

## Requirements

PHP 8.5 or later, with the curl, filter, mbstring, openssl and zip extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
