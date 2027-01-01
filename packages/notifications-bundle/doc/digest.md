# Digest and retention

## The digests

A recipient who chose a daily or weekly digest gets, instead of an email for each notification of a type that allows it,
one email holding their unread notifications the last digest did not hold, changed within the day or the week, oldest
first, up to `digest.limit`. Past that limit, it says how many more wait in the centre; the next digest holds those
still in its window. A notification collapsed into after its digest comes back in the next one. A digest holds only what
the centre keeps: a type without the `site` channel is emailed at once.

It leaves out what the recipient gets no email for: the types without the `email` channel, and those the recipient
turned email off for, `type:email` or `*:email` in their opt-outs. It leaves out the types with `digest: false` as well,
emailed at once. The centre still shows them all.

`Digests::sweep()` finds the recipients with such notifications a page at a time, and sends each who chose that
frequency their digest — through one `SendDigest` message each when a bus carries them, the messages of a page sent to
the transport in one batch through Messenger's `BatchDispatcher`. `MailerDigestSender` writes it with
`@PhilNotifications/email/digest.html.twig`, renders it with Twig's body renderer and sends it at once through the
transports of Symfony Mailer — never through `MailerInterface`, which would put a `SendEmailMessage` holding the address
and every line of the digest on the bus when one is routed; a refusal of the transport goes up, for the worker to try
the `SendDigest` message again. A transport past the limit of its own rate limiter, the `rate_limiter` of a Mailer
transport, makes `DigestHandler` throw a `RecoverableMessageHandlingException` whose delay is the limiter's: Messenger
tries the `SendDigest` or `SendDigests` message again once the limiter allows it, and a digest already sent is not sent
twice. The template's context is `frequency`, `notifications`, each with its `id`, `type`, `title`, `body`, `url` and
`count`, and `left`, how many more the digest could not hold; its subject is the translation of `digest.subject.daily`
or `digest.subject.weekly`, in the catalogue `phil_notifications+intl-icu`, where `{count}` is the number of
notifications. The text part is `@PhilNotifications/email/digest.txt.twig`, which writes the address of each
notification after its title. An application that sends otherwise implements `DigestSender`.

### A notification in one digest, however many runs

A digest marks its notifications before the email goes, each by a write that lands only while no digest holds it, and
gives them back to the next digest when the sender throws or says that nothing left, as for a recipient without an email
address. When two digests of the same recipient are built at once —
two workers without a shared lock, a `SendDigest` Messenger delivers again —, each notification goes in the one whose
mark lands: the other holds the rest, or is not sent. One read, archived or collapsed into while the digest is built is
left out; the last comes back in the next one. A worker stopped between the mark and the email loses those
notifications for the digest; the centre still shows them.

### A digest tried again

`SendDigests` and `SendDigest` carry in `since` how far back they look. A message Messenger tries again hours later
still holds the notifications its first try would have, except those read meanwhile, and the recipient's choice is read
again: one who turned the digest off gets none. The schedule counts `since` from the planned run, so that a run the
worker reaches late leaves no gap after the one before it. A message without `since` — dispatched by the application, or
queued by a version before 0.8.0 — looks back from the moment it is handled.

### After an outage

With `store: dbal`, the bundle keeps up to when it swept each frequency in `phil_notification_digest_run`, without
personal data. The first sweep after an outage — a scheduler stopped for days, a sweep that failed — looks back to the
last one instead of a day or a week, and its digests hold the days missed. A sweep counts once every page is sent or
dispatched, from the moment it started; one that throws is not counted. The first sweep of a frequency looks back its
usual window, and the retention bounds the longest outage. An application with a store of its own names its `DigestRuns`
under that alias; `store: memory` keeps nothing.

## The links of a digest

The footer of a digest links to the application's page of notification preferences when `digest.preferences_route`
names its route, and to a signed link that stops the digest when a `DigestUnsubscriber` records it — the `dbal`
preferences, or the service of `digest.unsubscriber`. The templates read them as `preferences_url` and
`unsubscribe_url`, each null when there is none, and the text part writes both addresses in full.

The signed link is also the one-click unsubscription of RFC 8058: each digest carries `List-Unsubscribe: <link>` and
`List-Unsubscribe-Post: List-Unsubscribe=One-Click`, which the large mail providers ask of a recurring email. The link
is signed by Symfony's `uri_signer`, with the application's secret, names the recipient by their identifier, and
expires after a year; each digest carries a new one.

- A `POST` to it — what a mail client sends from its own unsubscribe button, or the button of the page — sets the
  recipient's digest to `never` at once, without a CSRF token or a confirmation, and keeps the rest of their settings.
  The recipient then gets an email for each notification of a type that allows one, as before they chose a digest. With
  the `dbal` preferences, the link of an erased member — no settings kept, no contact in the directory — answers the
  same and writes nothing.
- A `GET` changes nothing, since a link scanner or a preview may follow it: it shows
  `@PhilNotifications/digest/unsubscribe.html.twig`, with a button that posts to the same link; without Twig, the same
  form in plain HTML.
- A link not signed, altered or expired gets a `403`.

The route comes from `digest_routes.php`, imported outside the login firewall
([Installation](installation.md#the-routes)). The links are written in a worker, where the router knows no request:
`framework.router.default_uri` gives their scheme and host. Without the route, a digest leaves without its signed link
and an error is logged. With an address in HTTP, the digest keeps its link and `List-Unsubscribe`, but not
`List-Unsubscribe-Post`, and a warning is logged: RFC 8058 asks for HTTPS, and a site that redirects to HTTPS refuses a
link signed for HTTP. `digest.unsubscribe: false` turns the link off. With the `config` preferences and a digest
other than `never` by default, the container refuses to build unless `digest.unsubscriber` names a service or the link
is turned off: nobody could stop a digest sent to everyone.

## Open and click tracking

Some mail providers count the opens of an email with an invisible image and follow its clicks through redirected
links. Each digest carries Symfony Mailer's `TrackingHeader` (`X-Track`), which the providers' transports map to their
own settings; a message's own header wins over the application-wide default of `framework.mailer.tracking` (the
`tracking` option of MailerBundle, `mailer.tracking`). The digest turns both off, whatever that default.

An application that asked its members' consent implements `EmailTrackingConsent` and names it in
`digest.tracking_consent`: each digest then follows the opens and the clicks the recipient agreed to.

```php
final readonly class MemberTracking implements EmailTrackingConsent
{
    public function __construct(private Members $members) {}

    public function opens(string $recipient): bool
    {
        return $this->members->consents($recipient, 'email.opens');
    }

    public function clicks(string $recipient): bool
    {
        return $this->members->consents($recipient, 'email.clicks');
    }
}
```

A transport that knows no such setting — plain SMTP, among others — sends the header as it is, without effect.

## The schedule

With Symfony Scheduler, the schedule `phil_notifications` dispatches `SendDigests` every day at `digest.at` and every
week on `digest.weekday` at that time, and `PurgeNotifications` every day at `retention.purge_at`, in
`schedule.timezone`. A worker runs it:

```sh
bin/console messenger:consume scheduler_phil_notifications
```

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to
`scheduler.schedules.phil_notifications`. The schedule keeps its last run in the pool `cache.scheduler`, built on
`cache.app`, so that a worker that restarts resumes where the last one stopped, and, when the service `lock.factory`
exists, it runs under the lock `scheduler_phil_notifications`, in one worker at a time. After a stop, each message
missed meanwhile is sent once: each run reads the notifications as they stand when it runs, so replaying every missed
run would only repeat the same work.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_notifications:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## The retention

`Retention::purge()` deletes the read and archived notifications dated more than `retention.read_days` ago, and the
unread ones more than `retention.unread_days` ago, a thousand at a time, up to a hundred thousand a run.
`bin/console phil:notifications:purge` runs it at once.

The date that counts is that of the notification, or of the last one collapsed into it: reading or archiving it does not
start it again. One read on its 100th day is deleted at the next run, with `read_days: 90`.
