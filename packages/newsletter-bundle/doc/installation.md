# Installation

```sh
composer require phil/newsletter-bundle
```

The bundle needs PHP 8.5 or later, Symfony 8.2.2 or later with FrameworkBundle, TwigBundle, the mailer, Messenger, the
scheduler, the rate limiter, CSRF protection and SecurityBundle, Twig 3.32.1 or later and a Doctrine DBAL 4.5
connection.

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_newsletter.yaml` with the site's base
address and one sender profile, imports the routes under `/newsletter` in `config/routes/phil_newsletter.yaml`, and
adds `NEWSLETTER_SECRET` to `.env`, empty: give it a random value of 32 bytes or more, out of the repository — a
Symfony secret, `.env.local`, or the environment of the server:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php bin/console secrets:set NEWSLETTER_SECRET
```

The bundle refuses a key shorter than 16 bytes — an empty one among them — and one that begins with `change-me` or
`changeme`, the placeholders examples use: the first service that signs a link, tags a VERP address or hashes a
suppressed address fails with `LinkRefused`. Without Flex, register the bundle:

```php
// config/bundles.php
Phil\NewsletterBundle\PhilNewsletterBundle::class => ['all' => true],
```

then write its configuration (see [Configuration](configuration.md)) and import its routes.

## The routes

```yaml
# config/routes/phil_newsletter.yaml
phil_newsletter:
    resource: '@PhilNewsletterBundle/config/routes.php'
    prefix: /newsletter
```

| Route | Path | What it is |
|---|---|---|
| `phil_newsletter_subscribe` | `/subscribe/{list}` | The subscription form of a list, by its key |
| `phil_newsletter_confirm` | `/confirm/{token}` | The confirmation of a double opt-in |
| `phil_newsletter_unsubscribe` | `/unsubscribe/{token}` | The unsubscription, and the mail client's one-click `POST` |
| `phil_newsletter_preferences` | `/preferences/{token}` | The preference center |
| `phil_newsletter_click` | `/c/{token}` | A tracked link |
| `phil_newsletter_preview` | `/preview` | The preview of the Markdown editor, for the configured role |

## The tables

`NewsletterSchema::configure()` adds the tables to a schema. With the ORM, `NewsletterSchemaListener`, registered on
its `postGenerateSchema` event when DoctrineBundle is there, adds them to the schema it generates, and
`doctrine:migrations:diff` writes the migration, and the one of each later version. See [Storage](storage.md).

## The approvers

A campaign is sent once a user of `ROLE_NEWSLETTER_APPROVER` approved it. Give the role to the people who approve, in
the application's security:

```yaml
# config/packages/security.yaml
security:
    role_hierarchy:
        ROLE_EDITOR_IN_CHIEF: [ROLE_NEWSLETTER_APPROVER]
```

`approval.role` names another role, `approval.four_eyes` asks for an approver other than the author, and
`approval.required: false` sends without approval. See [Campaigns](campaigns.md#approval).

## The workers

Route the newsletter's messages to an asynchronous transport, and consume it with the schedule `newsletter`:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            newsletter: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            'Phil\NewsletterBundle\Application\Message\SendCampaign': newsletter
            'Phil\NewsletterBundle\Application\Message\SendDelivery': newsletter
            'Phil\NewsletterBundle\Application\Message\SendConfirmation': newsletter
            'Phil\NewsletterBundle\Application\Message\FetchBounces': newsletter
            'Phil\NewsletterBundle\Application\Message\DeliverAudienceWebhook': newsletter
```

```sh
php bin/console messenger:consume newsletter scheduler_newsletter
```

A transport whose delays are short — a message waiting for the next opening of a send window may wait days — is
fine: the delivery stays queued, and a later message picks it up.

The handlers of `SendDelivery` and `SendConfirmation` send through Symfony Mailer's transports
(`mailer.transports`), never through `MailerInterface`: they already run in a worker, and with `SendEmailMessage`
routed to a transport, each email would wait in a second queue with the subscriber's address and its signed
confirmation or unsubscription link. Through the transports, those messages carry identifiers only, and a refusal of
the transport fails the handler: Messenger sees it and retries the message, a delivery marked failed in the meantime.
The sender profile's `X-Transport`, the pace of `SendThrottle`, `List-Unsubscribe` and `List-Unsubscribe-Post` are
applied as before, and so is the mailer's configuration — `envelope`, `headers`.

Routing `SendEmailMessage` stays the application's choice for its own emails. An application that does keeps
personal information in its Messenger transport and in its failure transport: it needs a retention rule for the
failure transport — `messenger:failed:show` to look, `messenger:failed:remove` to purge — and a word in its privacy
policy.

### Running the workers

A campaign queues one `SendDelivery` per recipient, and a subscriber who has signed up waits for `SendConfirmation`.
Give the confirmations a transport of their own, so that a campaign of fifty thousand deliveries never holds back the
email a subscriber is waiting for:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            newsletter: '%env(MESSENGER_TRANSPORT_DSN)%'
            newsletter_confirmation: '%env(NEWSLETTER_CONFIRMATION_TRANSPORT_DSN)%'
        routing:
            'Phil\NewsletterBundle\Application\Message\SendConfirmation': newsletter_confirmation
            # the other messages stay on newsletter
```

```sh
php bin/console messenger:consume newsletter_confirmation --time-limit=3600
php bin/console messenger:consume newsletter scheduler_newsletter --time-limit=3600
```

`NEWSLETTER_CONFIRMATION_TRANSPORT_DSN` names another queue of the same server, such as
`doctrine://default?queue_name=newsletter_confirmation`, or a server of its own.

A campaign queues its messages by batches of 500 (`BatchDispatcher`), in one request per batch on the transports that
send several messages at once: Doctrine, Redis, AMQP and Amazon SQS. On Doctrine and SQLite, 2,500 messages take about
50 ms by batches against about 1 s one by one (`QueueingBench`). Another transport receives them one by one, as before.

To send a campaign faster, run several workers on `newsletter` rather than `messenger:consume --concurrency`: a
delivery is short work, one email handed to the mailer's transport, and with messages that short, the parent process
of `--concurrency`, which takes each message from the transport and hands it to a child, becomes the slowest step. The
pace of `SendThrottle` holds across workers, since it counts in the pool of `rate_limiter_storage`, which every worker
shares.
The added workers consume `newsletter` alone; one worker keeps `scheduler_newsletter`, so that each tick of the
schedule is handled once.

A worker checks `--time-limit` between messages and never stops one under way: set it longer than the slowest handler,
so that a worker does not restart after nearly every message.

### A message handled twice

Messenger delivers a message at least once: a worker stopped before it acknowledges a message hands it to another, on
Doctrine and Redis once `redeliver_timeout` has passed, at once on RabbitMQ, where both may run together. Each handler
of the bundle stands it:

| Message | Handled twice |
|---|---|
| `SendCampaign` | Each delivery is created once, under an identifier drawn from the campaign and the subscriber: a second pass over a sent campaign queues nothing; over a run still queuing, it queues again the deliveries still to send, which `SendDelivery` sends once |
| `SendDelivery` | The delivery is claimed before it is sent: only one worker sends it |
| `DeliverAudienceWebhook` | Every attempt of an event carries the same `webhook-id`, by which the receiver drops a duplicate |
| `FetchBounces` | Read under the lock `phil_newsletter.bounce_mailbox`: a second reader handles nothing, rather than counting each soft bounce twice |
| `SendConfirmation` | Sent under a lock of its subscription: of two workers at once, one sends nothing; the subscription keeps when the email left, and a message delivered again afterwards sends nothing until the person subscribes again |
| `DispatchDueCampaigns` | A campaign nobody queues is asked for again once a quarter of an hour, whoever asks. A message whose worker stopped is closed once. A started campaign is no longer due; of two workers at once, the second cannot create the same send run, fails, and finds the campaign started when it retries |

The two locks are taken from `lock.factory` when the application defines it, without waiting: install `symfony/lock`,
and give it a store every worker shares, such as Redis or the database, when the workers run on several hosts. Set the
`redeliver_timeout` of the `newsletter` transport above the longest `SendCampaign`, which resolves the whole segment
before its last batch.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.newsletter`. The
schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts resumes
where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock `scheduler_newsletter`,
in one worker at a time. After a stop, the ticks missed meanwhile make one of each message: a tick starts every campaign
due and reads the whole bounce mailbox when it runs.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        newsletter:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## The Markdown editor

With AssetMapper, the bundle adds its Stimulus controller under `@phil/newsletter-bundle`; enable it in
`assets/controllers.json`, then include the editor in a form. See [Campaigns](campaigns.md#the-markdown-editor).
