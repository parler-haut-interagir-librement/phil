# phil/fraud-signals-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/fraud-signals-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/fraud-signals-bundle)

**Fraud signals of phil/fraud-signals in Symfony: the signals and the policy from configuration, counters in a cache
pool shared by the workers, and a command that downloads the IP and email domain lists.**

phil/fraud-signals-bundle brings `phil/fraud-signals` into a Symfony application. The configuration names the signals
and their weights, the scores of a review and of a hold, and what is only observed; the application asks the
`FraudAssessor` service about an order or a sign-up, and acts on its decision: accept, review or hold, never a silent
refusal.

The velocity signals count in a cache pool every worker shares, under a keyed digest: the pool never sees an email
address, a postal address or an IP address. The lists of IP addresses and email domains are files that the command
`phil:fraud-signals:fetch-lists` downloads, checks and replaces whole; the bundle names no list, the application chooses
each one under its licence.

## Status

| Part | State |
|---|---|
| `PhilFraudSignalsBundle` and its configuration `phil_fraud_signals`: policy, signals, store, lists | Implemented and tested |
| The velocity counters in a cache pool, under a lock when the application has a lock factory | Implemented and tested |
| The lists read from their files, again when a file changes, and the command that downloads them | Implemented and tested |
| The application's own signals, by autoconfiguration | Implemented and tested |
| The Flex recipe: the bundle and a configuration that observes | Implemented and tested |
| The manual review queue and its screen | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Assessing a submission, observing first, the lists and their command. |
| [Extension points](doc/extension-points.md) | The services to replace, the tag to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and testing an application. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\FraudSignalsBundle\PhilFraudSignalsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_fraud_signals.yaml
phil_fraud_signals:
    policy: { observe: true }
    signals:
        country_mismatches: [{ first: billing, second: shipping, weight: 25 }]
        card_attempts: { enabled: true }
        velocity:
            shipping-address: { limit: 3, window: 86400, weight: 30 }
```

```php
$assessment = $assessor->assess(Submission::order(
    billingCountry: $order->billingCountry(),
    shippingCountry: $order->shippingCountry(),
    shippingAddress: $order->shippingAddress(),
    cardAttempts: $payment->attempts(),
));
```

## Requirements

PHP 8.5 or later and Symfony 8.2.2 or later. `symfony/lock` is suggested: with a lock factory, two workers never count
one key at once.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
