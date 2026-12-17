# Installation

```sh
composer require phil/inbound-mail-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_inbound_mail.yaml`, with the key
`inbound-mail` and its trusted servers and routes commented. Without Flex, register the bundle in
`config/bundles.php`:

```php
Phil\InboundMailBundle\PhilInboundMailBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with sodium, Symfony 8.2.2 or later with its KeyManagement component,
phil/mime-reader and phil/upload-scan. The relay input needs symfony/webhook and phil/safe-http as well:

```sh
composer require symfony/webhook phil/safe-http
```

## The key that seals the raw messages

Raw messages are kept sealed by default, under a master key of the KeyManagement component. Register the component's
bundle, give it a client that holds the key, and name the key:

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    store:
        key: inbound-mail
```

Without `store.key`, the container stops and says so; `store.encrypt: false` keeps the messages in clear, which only a
test should do.

## The trusted servers

Set `trusted_servers` to the authentication service identifiers your receiving servers write at the start of
`Authentication-Results` — `mx.example.org` in `Authentication-Results: mx.example.org; dkim=pass …`. Those servers
must remove, from the messages they accept, every `Authentication-Results` field that claims their identifier: anyone
can write such a field, and RFC 8601 asks the receiving server to drop the forged ones. Postfix with OpenDKIM and
OpenDMARC, and Rspamd, do. Without a trusted server, no message is authenticated and every message is held.

## A mail server's pipe

The mail server hands each message to the console, with its envelope recipient. With Postfix, in `master.cf`:

```text
inbound unix - n n - - pipe
  flags=FR user=app argv=/srv/app/bin/console phil:inbound-mail:receive --recipient=${recipient}
```

then, in `main.cf`, send the domain to it: `transport_maps = hash:/etc/postfix/transport` with
`example.org inbound:`. The command answers in the codes of `sysexits.h`: Postfix bounces an unrouted message (67) and
tries again later after a failure of the store or a handler (75).

## A relay that posts

A relay — a mail server of your own, a function behind a provider — posts each message to the route of Symfony's
Webhook component, signed. Declare the parser in the component's routing:

```yaml
# config/packages/webhook.yaml
framework:
    webhook:
        routing:
            phil_inbound_mail:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser
                secret: '%env(INBOUND_MAIL_WEBHOOK_SECRET)%'
```

and import the component's routes (`/webhook/{type}`). The request the relay sends is described in
[Receiving mail](receiving.md#a-relay-that-posts).

## A provider's webhook

Declare the provider's parser under its webhook name, its secret as [Receiving mail](receiving.md#providers-webhooks)
says, and point the provider at `/webhook/<name>`:

```yaml
framework:
    webhook:
        routing:
            phil_inbound_mail_postmark:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\PostmarkRequestParser
                secret: '%env(POSTMARK_INBOUND_CREDENTIALS)%' # the user:password of the URL
            phil_inbound_mail_mailgun_mime:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\MailgunRequestParser
                secret: '%env(MAILGUN_WEBHOOK_SIGNING_KEY)%'
            phil_inbound_mail_ses:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser
                secret: 'arn:aws:sns:us-east-1:123456789012:inbound-mail'
```

SES's parser needs `webhook.ses.enabled`, an HTTP client and openssl.

## An IMAP mailbox

With `imap`, run `phil:inbound-mail:fetch` every minute from cron or a schedule of Symfony's Scheduler. A message
whose handler failed stays unprocessed: `phil:inbound-mail:replay --unprocessed` takes those older than 15 minutes.

## Every day

`phil:inbound-mail:incinerate` removes the raw messages older than the retention: run it once a day, from cron or a
schedule of Symfony's Scheduler.
