# phil/contact-sync

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/contact-sync/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/contact-sync)

**Keep an application's contact cards in step with an address book on a CardDAV server.**

phil/contact-sync is a CardDAV client (RFC 6352) for the contact cards of `phil/contact`. It reads an address book on
the person's own server — Nextcloud, iCloud, Fastmail, Radicale or any other — and writes to it. After the first
reading, it asks only for what changed since the token the server gave last (RFC 6578), so a book of thousands of
cards costs one short report when nothing moved. A card is written only over the version the application knew, by its
entity tag (`If-Match`): when the card changed on the server meanwhile, nothing is written and both versions come back
for review, never one lost to the other.

It reads each vCard into a `ContactCard` — the name and its parts, the organisation, the title, the email addresses
and the phone lines — and keeps every other line as the server wrote it, `UID`, a birthday without a year, a photo or
an address, so that writing the card back loses nothing the card does not map.

It is for an application that offers its members to keep their contacts where they already are, rather than in one
more address book: a directory, a customer file, a member list. It is a plain PHP library, on Symfony's HTTP client
contracts. It is a client only: it does not serve CardDAV, nor discover a book from an account's address; the
application asks the person for the address of the book.

The design keeps the protocol apart from the cards. `CardDavClient` speaks WebDAV and knows nothing of vCards;
`VCardReader` reads a vCard and knows nothing of the network. The client keeps no state: the application stores the
token and each card's path and entity tag beside its own cards.

## Status

| Part | State |
|---|---|
| `CardDavClient`: changes since a token, truncated answers, cards read by path | Implemented and tested |
| `CardDavClient`: cards written and deleted by entity tag, conflicts kept for review | Implemented and tested |
| `VCardReader`, `VCardReading`: vCard 3.0 and 4.0 read into a card, unmapped lines kept, fuzzed | Implemented and tested |
| `AddressBook`, `Credentials`: HTTPS only, paths kept in the book, secrets never shown | Implemented and tested |
| Finding an account's address books (`.well-known/carddav`, RFC 6764) | Not planned for 0.1 |
| JMAP for Contacts (RFC 9610), behind the same objects | Not planned for 0.1 |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Synchronization](doc/synchronization.md) | Pulling the changes since a token, the pages of a large book, an expired token. |
| [Writing and deleting](doc/writing.md) | Writing a card over the version the application knew, deleting one, and conflicts. |
| [vCards](doc/vcard.md) | What `VCardReader` maps, what it keeps as written, and writing a card back. |
| [Security](doc/security.md) | HTTPS, the paths a server may answer with, the credentials, the XML and the limits. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/contact-sync
```

```php
use Phil\ContactSync\AddressBook;
use Phil\ContactSync\CardDavClient;
use Phil\ContactSync\Credentials;
use Phil\ContactSync\VCardReader;
use Symfony\Component\HttpClient\HttpClient;

$book = new AddressBook('https://dav.example.com/addressbooks/ada/contacts/', Credentials::basic('ada', $appPassword));
$client = new CardDavClient(HttpClient::create());

$pull = $client->pull($book, $storedToken);   // null the first time: every card

foreach ($pull->cards as $remote) {
    $reading = VCardReader::read($remote->vcard);
    // Store $reading->card, $reading->kept, $reading->groups, $remote->href and $remote->etag.
}

// Remove the cards at $pull->removed, then store $pull->token for the next pull.
```

## Requirements

PHP 8.5 or later with `ext-dom`, `ext-libxml` and `ext-mbstring`; `phil/contact` 0.1, `phil/phone` and `phil/url` 0.1,
and an implementation of `symfony/http-client-contracts` 3, such as `symfony/http-client`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
