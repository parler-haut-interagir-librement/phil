# phil/fraud-signals

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/fraud-signals/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/fraud-signals)

**Fraud signals for an order or a sign-up: country mismatches, card attempts, velocity by keyed digest, listed IPs and
email domains, an explained accept, review or hold, and an observe option.**

phil/fraud-signals reads the facts the application knows when an order or a sign-up is submitted — the email address,
the IP address, the countries declared, of billing, of shipping, of the card and of the IP, the shipping address, the
fingerprint of the payment method, the card attempts — and runs **signals** on them. Each signal that finds something
says why, in a stable reason code and an English sentence, and adds its **weight** to a score. A **policy** turns the
score into a decision: **accept**, **review** afterwards, or **hold** until a person looks. There is no refusal: a held
order waits for someone who reads its reasons.

- **Readable signals**: two countries that differ, many card attempts on one order, too many orders to one shipping
  address or sign-ups from one network within a window, an IP address on a list of Tor exit nodes or hosting providers,
  an email domain on a list of disposable services. Each is named, weighted and explained.
- **No identifier kept**: the velocity signals count by keyed digest — an HMAC under a key derived from the
  application's secret —, never by the email address, the address or the IP. A reason never names them either. No
  device fingerprint, no shared network of data, no third party.
- **An observe option**: with `observe`, every signal runs, counts and reports, but nothing is held, and a warning is
  logged when the decision would have been harsher. `observing` does the same for some signals only, to try a new list
  or a new weight while the others decide. The same word as the `observe` option of `rate-limit-bundle`.
- **Lists the application downloads**: the package distributes no list. The application fetches each one under its
  licence and reads it with `IpRangeList` (IPv4 and IPv6, CIDR, merged and binary-searched) or `DomainList`.
- **Bounded and fast**: every fact and every list has a bound and a typed exception past it; an assessment keeps
  nothing between calls but the counters of its store, so one service serves every request of a worker.

It is a plain PHP library on `psr/clock` and `psr/log`. The review queue, its screen and the counters shared between
servers belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| The submission of an order or a sign-up, its facts checked and bounded | Implemented and tested |
| The signals: country mismatch, card attempts, velocity, listed IP, listed email domain | Implemented and tested |
| The score, the policy and its decision, with the reasons of each finding | Implemented and tested |
| The `observe` option, for every signal or some, and its warning | Implemented and tested |
| The keyed digests and the counter store in memory | Implemented and tested |
| The lists of IP ranges and of email domains | Implemented, tested and fuzzed |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, a first assessment. |
| [Signals](doc/signals.md) | Each signal, the score and the policy, observation, the lists, the privacy of the facts. |
| [Extension points](doc/extension-points.md) | Writing a signal, sharing the counters, what is stable. |
| [Testing](doc/testing.md) | The tests, the fuzz targets, testing code that assesses. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/fraud-signals
```

```php
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;

$assessor = new FraudAssessor([
    new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, weight: 30),
    new CardAttempts(threshold: 4, weight: 40),
    new Velocity(VelocityKey::ShippingAddress, new Digester($secret), new InMemoryCounterStore($clock), limit: 3, windowSeconds: 86_400, weight: 30),
], Policy::of(review: 30, hold: 70, observe: true), $logger);

$assessment = $assessor->assess(Submission::order(
    email: $order->email,
    ip: $request->getClientIp(),
    billingCountry: $order->billingCountry,
    shippingCountry: $order->shippingCountry,
    shippingAddress: $order->shippingAddress,
    cardAttempts: $payment->attempts,
));

$assessment->decision;  // Decision::Accept while the policy observes
$assessment->wouldBe;   // what enforcement would decide
$assessment->reasons(); // the reasons, in English sentences
```

## Requirements

PHP 8.5 or later with the extensions `filter` and `mbstring`, `psr/clock` and `psr/log`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
