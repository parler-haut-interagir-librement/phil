# phil/inbound-mail-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/inbound-mail-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/inbound-mail-bundle)

**Turn the email people send into content: from a mail server, IMAP, Postmark, Mailgun or SES, checked by DMARC,
scanned, replies threaded, delivered or held.**

phil/inbound-mail-bundle receives the email people send to an application — a reply to a notification, a message to a
support address, a post to a space — and hands each message to the service of the application that creates something
from it. Messages are read by `phil/mime-reader`, which never throws on a hostile message and keeps to its limits.

A raw message comes in through one port, `InboundMailReceiver`, from a mail server's **pipe** (Postfix, Exim, a
`.forward` file) by `phil:inbound-mail:receive`, from an **IMAP mailbox** read by `phil:inbound-mail:fetch`, or from a
**webhook** of Symfony's Webhook component: a relay's signed post, **Postmark**, **Mailgun** or **Amazon SES** through
SNS. It is **kept under its key** — its `Message-ID` with its recipients —, so that a message fetched or posted twice
is processed once, **sealed** through Symfony's KeyManagement component, and **incinerated** after a set retention. A
message whose handler failed is processed again when it comes back, and `phil:inbound-mail:replay` takes those never
processed.

Declared **routes** send each message to a handler, by address (`support@example.org`, with every sub-address
`support+anything@`) or by domain (`*@example.org`). Before the handler sees it, the message is **screened**:

- the SPF, DKIM and DMARC results of `Authentication-Results` are read from the receiving servers the application
  trusts only; a DMARC failure is rejected, and a message nothing authenticates is held or rejected; with the **public
  suffix list**, DKIM and SPF align as DMARC's relaxed alignment does;
- an author unknown to the application's sender directory is held, rejected or accepted, as configured;
- a **signed reply address** (`support+r-<thread>-<signature>@`) gives the thread a reply belongs to, even when the
  mail program dropped `In-Reply-To`; a forged one is held;
- every attachment goes through `phil/upload-scan`, those of a **forwarded message** too, each with the message it came
  from: an infected file rejects its message, a file that could not be scanned holds it;
- a message cut by a limit is held, and one nested **too deeply** is held for that reason of its own;
- a message sent by a program (`Auto-Submitted`) is ignored, which breaks loops of automatic replies.

The handler receives the message read — author, subject, thread, text, the **reply** without the quoted message or
the signature, in English or French, HTML, scanned attachments, verdict, the subject of its thread — and whether it is
**held**, to create a draft or an entry of the moderation queue rather than a published content. Every outcome is
dispatched as a PSR-14 event that carries the key alone. `HelpdeskReplies`, ready to use, files the mail of a help
desk's address into the requests of phil/helpdesk-bundle, a reply that lost its headers **probably by its subject**.

## Status

| Part | State |
|---|---|
| `PhilInboundMailBundle` and its configuration `phil_inbound_mail` | Implemented and tested |
| The port `InboundMailReceiver`: keep, read, route, screen, hand to a handler | Implemented and tested |
| Mail server pipe input, `phil:inbound-mail:receive`, with the exit codes of `sysexits.h` | Implemented and tested |
| Signed relay input on Symfony's Webhook component, the message kept before the answer and processed by its key | Implemented and tested |
| Routes by address, sub-address and domain | Implemented and tested |
| Trusted `Authentication-Results` (RFC 8601): SPF, DKIM, DMARC, alignment with the author's domain, fuzzed | Implemented and tested |
| Sender directory, signed reply addresses, `Auto-Submitted` | Implemented and tested |
| Attachments scanned by `phil/upload-scan` | Implemented and tested |
| Reply text without the quoted message or the signature, English and French, fuzzed | Implemented and tested |
| Raw messages kept by key, sealed by Symfony's KeyManagement component, incinerated after the retention | Implemented and tested |
| Webhooks of Postmark, Mailgun and Amazon SES through SNS, its signatures and subscriptions checked | Implemented and tested |
| An IMAP mailbox over TLS, `phil:inbound-mail:fetch`, without PHP's IMAP extension | Implemented and tested |
| Public suffix list for DMARC relaxed alignment | Implemented and tested |
| Messages noted processed, processed again when they come back, `phil:inbound-mail:replay` | Implemented and tested |
| "Too deeply nested" told apart; attachments of forwarded messages with their provenance | Implemented and tested |
| `HelpdeskReplies` for phil/helpdesk-bundle, a reply found by its headers, its signed address or probably its subject | Implemented and tested |
| SendGrid's webhook; a message SES stored in S3 | Not written: a relay posts the raw message, or the application adds its own parser |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the KMS key, the mail server or the relay. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Receiving mail](doc/receiving.md) | The inputs, the key and the store, routes, the screening, reply addresses, the message a handler receives, events. |
| [Extension points](doc/extension-points.md) | The services to write or replace, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and fuzz targets, and how to test a handler. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/inbound-mail-bundle
```

```php
// config/bundles.php
Phil\InboundMailBundle\PhilInboundMailBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    trusted_servers: ['mx.example.org']
    store:
        key: inbound-mail
    routes:
        - { name: support, address: 'support@example.org', handler: App\Mail\SupportHandler }
```

```php
use Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface;
use Phil\InboundMailBundle\Application\Delivery;

final class SupportHandler implements InboundMailHandlerInterface
{
    public function handle(Delivery $delivery): void
    {
        $message = $delivery->message;
        // create a ticket from $message->reply, once per $message->key;
        // held when $delivery->held, for a moderator
    }
}
```

```text
# Postfix master.cf
inbound unix - n n - - pipe
  flags=FR user=app argv=/srv/app/bin/console phil:inbound-mail:receive --recipient=${recipient}
```

## Requirements

PHP 8.5 or later with sodium and mbstring, Symfony 8.2.2 or later with its KeyManagement component, phil/mime-reader and
phil/upload-scan; symfony/webhook and phil/safe-http for the webhooks, an HTTP client and openssl for SES's;
phil/helpdesk-bundle for `HelpdeskReplies`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
