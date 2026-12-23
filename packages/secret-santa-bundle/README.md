# Secret Santa bundle

**Secret Santa in Symfony: gift exchanges sealed at rest, addresses shown to the giver alone, and an organizer who never
sees the pairs.**

The bundle registers the `GiftExchanges` service, which runs the draws of
[phil/secret-santa](https://github.com/parler-haut-interagir-librement/secret-santa) so that each person learns only
their own part. A giver reads their receiver, asks them questions without being named, and reads their address when the
exchange is by post and its time has come. A receiver reads the questions asked of them and answers them. The organizer
opens the exchange, draws it and follows who still has to give an address; the draw never comes back to them. The draw,
the addresses, the questions and the answers are sealed with a secret of the application before they reach the store,
and no column holds a pair in clear.

## Status

| Part | State |
|---|---|
| `PhilSecretSantaBundle` and its configuration `phil_secret_santa` | Implemented and tested |
| `GiftExchanges`: exchanges, draws, receivers, organizer's overview | Implemented and tested |
| Anonymous questions to the receiver and their answers | Implemented and tested |
| Address shown to the giver alone, from the moment the organizer chose | Implemented and tested |
| Withdrawal of an address, export and erasure through phil/privacy-bundle | Implemented and tested |
| Doctrine DBAL store and its tables in the ORM's schema, sealing at rest | Implemented and tested |
| Participants who withdraw or arrive late after the draw, price cap, wish lists, pages | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing and the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Privacy](doc/privacy.md) | Who reads what, every refusal, and what the sealing protects. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\SecretSantaBundle\PhilSecretSantaBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_secret_santa.yaml
phil_secret_santa:
    secret: '%env(SECRET_SANTA_SECRET)%'
```

```php
$exchanges->open('office-2026', $organizer, $participants, Delivery::ByPost, new DateTimeImmutable('2026-12-10'));
$exchanges->draw('office-2026', $organizer);

$receiver = $exchanges->receiverOf('office-2026', $me);
$exchanges->ask('office-2026', $me, 'Which size do you wear?');
```

## Requirements

PHP 8.5 or later with ext-sodium and ext-mbstring, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
