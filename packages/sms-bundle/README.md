# phil/sms-bundle

**Send and receive SMS on symfony/notifier: segments counted before sending, STOP, START and HELP read on reception,
consent withdrawn at once and kept as proof, provider reports read from webhooks.**

phil/sms-bundle sends texts through the **texter** of `symfony/notifier`, whatever transport the application chose —
Twilio, Vonage, Brevo, OVHcloud or any other. Before a text leaves, the bundle checks what the law and the bill ask
for: the number belongs to a numbering plan and is a **mobile** number (read by `phil/phone`), its owner has **not
withdrawn their consent**, and the text takes no more **segments** than allowed. The segments are counted as the
networks bill them — 160 characters in GSM-7, 153 each once concatenated, 70 and 67 in UCS-2 — and the characters that
moved a text to UCS-2 are named, so that a form warns before a single `ô` doubles the cost.

On reception, the bundle reads the **keywords** a recipient answers with: **STOP**, **ARRÊT** and their kin withdraw
the consent at once, the message kept as proof, as the Canadian anti-spam law and the TCPA ask; **START** gives it
back; **HELP** and **AIDE** ask who writes. Each keyword may be answered with a text of its own. The reports a provider
posts to a webhook of `symfony/webhook` are read too: `SmsEvent::UNSUBSCRIBED` withdraws the consent, and a delivery,
a failure or a click leaves as an event.

The changes of consent live in a store behind one interface: a table of a Doctrine connection, the application's own
store, or memory outside production only. The quiet hours, the bulk promotional sending and the parsing of each provider's inbound payload belong
to the application or to other packages.

## Status

| Part | State |
|---|---|
| `PhilSmsBundle` and its configuration `phil_sms` | Implemented and tested |
| Segments counted in GSM-7 and UCS-2, extension characters and surrogate pairs never split, UCS-2 characters named | Implemented and tested |
| Sending through the texter: a number of a plan, mobile unless told otherwise, consent, segments allowed | Implemented and tested |
| STOP, START and HELP read on reception, in English and French; consent withdrawn at once; a reply per keyword | Implemented and tested |
| Consent records kept as proof, in a table through DBAL, in the application's store, or in memory outside production | Implemented and tested |
| Provider reports read through symfony/webhook: `SmsEvent::UNSUBSCRIBED`, delivered, failed, clicked | Implemented and tested |
| The consents in the access and erasure requests of `phil/privacy-bundle` | Implemented and tested |
| A fuzz target for the segment counter and the keyword reader | Implemented and tested |
| Quiet hours in the recipient's time zone; a template of the reply texts | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Sending and receiving](doc/sending-and-receiving.md) | Segments, the checks before sending, keywords, consent and provider reports. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\SmsBundle\PhilSmsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_sms.yaml
phil_sms:
    from: '+15145550100'
    replies:
        stop: 'You will receive no more texts. Reply START to resume.'
    remote_event_consumers: [twilio]
```

```php
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\SmsSender;

$sender->preview('Coût : 5 €')->ucs2Triggers; // ['û']: one character moves the text to UCS-2
$sender->send(PhoneNumber::parse('+33 6 12 34 56 78'), 'Table {table} is ready.', ['{table}' => 12]);
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, and Symfony 8.2 or later with a texter transport of `symfony/notifier`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
