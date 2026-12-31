# phil/preorders-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/preorders-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/preorders-bundle)

**Take pre-orders for what comes out later: a deposit now, the balance charged at release, orders editable until the
lock, digital items delivered at once.**

phil/preorders-bundle is a Symfony bundle.

A release is announced with an estimated date. Orders wait for it with a deposit, through the deferred sales of
phil/commerce-bundle, and stay editable until it locks; when it comes out, each buyer is told, then their balances are
called in batches. Lines delivered on purchase, a PDF for instance, leave at once, the others once the order is billed.

- One release per order, so one deferred balance per order; 100 lines at most.
- A lock at a set time or by hand: no new pre-order and no change after it, but withdrawal until billed. The lock is a
  soft close: its time may be moved and a locked release reopened, until it comes out.
- Reminders before the lock, two weeks ahead and weekly by default, which each buyer may stop;
  `phil:preorders:remind`.
- A release notice to every buyer, a week ahead by default: a balance is called only once its notice is confirmed.
- A price guarantee: the buyer never pays more than the lowest total announced for what they ordered, plus what they
  added at its price then, a ceiling the commerce core applies.
- A date postponed with an event for the buyers; a release given up cancels its open pre-orders,
  each told to the application until it confirms the refund.
- A pre-order whose deposit was never paid lapses at release instead of being billed.
- A pre-order billed or lapsed is told to the application until it confirms it, so that no balance called goes uncharged.
- Doctrine DBAL and in-memory stores; `phil:preorders:release`, which takes up where it stopped.

## Status

| Part | State |
|---|---|
| `PhilPreordersBundle` and its configuration `phil_preorders` | Implemented and tested |
| Releases, pre-orders, billing at release, `phil:preorders:release` | Implemented and tested |
| Release notice before the balance, price guarantee | Implemented and tested |
| Reminders before the lock, soft close moved or undone | Implemented and tested |
| Doctrine DBAL and in-memory stores | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Pre-orders](doc/preorders.md) | Releases, pre-orders, the lock, the release and what the application does. |
| [Upgrade](UPGRADE.md) | What changes from one version to the next, and what an application does about it. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\PreordersBundle\PhilPreordersBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_preorders.yaml
phil_preorders: ~
```

```php
$preorders->announce('deck-2', new DateTimeImmutable('2027-03-01'));
$preorders->place($order, 'deck-2', Deposit::share(2_000), ['product:deck-2-pdf']);
$preorders->release('deck-2');
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
