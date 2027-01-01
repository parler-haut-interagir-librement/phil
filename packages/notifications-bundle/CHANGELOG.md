# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/notifications-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.10.0-alpha.

### Added

- `DeliveryGuard`: a service of the application or of a bundle says whether a queued notification still holds when it is
  delivered. A refused one ends as `DeliveryStatus::Withdrawn`, with nothing kept nor sent; a `match` over the statuses
  needs that case.
- `NotificationRepository::delete()` removes one notification of a recipient for good and returns whether it was there:
  for an application whose centre lets its members throw a notification away. A store of the application's adds it.

### Security

- Refuses `phil/standard-webhooks-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- Each button of the centre is described by the title of its notification: a screen reader that goes from button to
  button now says which one it archives or marks as read.
- The development requirements accept `phil/sms-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

### Fixed

- A push whose address is too long keeps its title and its body and leaves the address out: both texts were emptied, and
  the browser showed a notification without a word.
- A digest whose link to unsubscribe is in HTTP no longer announces the one-click unsubscription of RFC 8058, which asks
  for HTTPS: behind a redirection to HTTPS, the button of the mail client got a `403`. A warning names the setting to
  correct, `framework.router.default_uri`.
- A notification collapsed late, by a worker slower than another, no longer takes the date, the actor and the data of
  the group back in time: the group could miss the next digest. It still counts one more.
- The notification centre names the time zone beside each time: on the night the clocks go back, two notifications an
  hour apart read the same. A copy of `_list.html.twig` takes `date('Y-m-d H:i T')`.

## 0.9.0-alpha - 2026-12-29

See [Upgrading from 0.8](doc/installation.md#upgrading-from-08).

### Added

- `ChannelConsent`, asked before each text whether the recipient still accepts them, and `delivery.consent`, which names
  the application's own.

### Fixed

- The answer to a change, JSON or a redirect according to `Accept`, carries `Vary: Accept`, so that a cache keeps the
  two forms apart.
- A push service that refuses a message for good — `400`, `401`, `403`, `413` — is reported as `rejected`, and Messenger no
  longer tries it again. A refused VAPID signature is logged as an error.
- A digest that cannot leave for want of an email address no longer marks its notifications as sent.
- A notification whose body is "0" shows it, in the centre, the toast and the digest.

### Changed

- **Break**: `DigestSender::send()` returns whether the digest left.
- **Break**: `ChannelOutcome` and `SkipReason` gain `Rejected`.
- The development requirements name `phil/phone`, which the tests use.

### Security

- A person who answered STOP to `phil/sms-bundle` no longer gets the texts of the `sms` channel, in both delivery modes:
  the notifications went on being texted to them. The channel is skipped as `opted_out`. A number that does not read, such
  as one without its country code when `phil_sms.default_region` is not set, gets no text, and the log says so without the
  number. See [Consent to the texts](doc/channels.md#consent-to-the-texts).
- [Mercure](doc/installation.md#mercure) asks for a Mercure hub 1.1.10 or later, or FrankenPHP 1.14.3 or later for its
  built-in hub: on Mercure 1.1.7 to 1.1.9, one subscriber can stall publishing for the whole hub (GHSA-rfxm-m5vr-5j49,
  high), which no release of the bundle or of its dependencies closes.

## 0.8.0-alpha - 2026-12-26

### Added

- A template reads `%actor_known%`, `yes` or `no`: whether the actor has a name to show.
- `NotificationsPrivacy`: with `phil/privacy-bundle` 0.6.4 or later, a member's notifications, preferences and push
  subscriptions are part of their access and erasure requests, which left them out until the application wrote its own
  exporter and eraser. The erasure also deletes the notifications the others received about the member, and removes the
  member from those they caused. Remove your own exporter and eraser: see
  [Upgrading from 0.7](doc/installation.md#upgrading-from-07) and [Privacy](doc/privacy.md).
- `phil_notifications.member_subject_type`: the type of a subject that names a member, `member` by default.
- `MemberNotifications`, which both stores of the bundle implement, and `DbalPreferences::chosenBy()`, null for a
  recipient who never chose.
- `SendDigests` and `SendDigest` take `since`, how far back the digest looks, as do `Digests::sweep()` and
  `Digests::send()`; `DigestFrequency::since()` counts it.
- The first digest after an outage holds the days missed: with `store: dbal`, the port `DigestRuns` keeps up to when each
  frequency was swept. See [After an outage](doc/digest.md#after-an-outage).

### Changed

- **Break**: a chat message is plain text. On Slack, bold, a link or a mention written in a translation is shown as it
  is written; on Discord, no mention calls anyone; elsewhere, mentions and tags are broken up by a zero-width space. New
  option `chat_services` for the chatter transports not named `discord` or `slack`.
- **Break.** With `store: dbal`, a migration creates the table `phil_notification_digest_run`; the digests fail without
  it. See [Upgrading from 0.7](doc/installation.md#upgrading-from-07).
- **Break.** A digest leaves out the types without the `email` channel, and those the recipient turned email off for:
  it held them, so that who refused the emails of a type still got it by email. They take no place in `digest.limit`.
- **Break.** `Digests` takes the `NotificationTypes`, and `NotificationRepository::undigested()` the types to keep.
- **Break.** `NotificationRepository::markDigested()` takes the notifications, no longer their identifiers, and
  `undigestedCount()` joins the interface.
- **Break.** A `fan_out` notification that no channel took ends `failed`, where it ended `sent`: see Fixed.
- **Break.** `DigestSender::send()` takes `int $left`: a digest past `digest.limit` says how many more notifications
  wait in the centre, where the rest could enter no digest without a word.
- The footer of a digest no longer says the recipient chose it, which is false of the digest a site sends by default.
- `Digests::sweep()`, without a bus, counts the digests sent, no longer the recipients without a contact.
- The notifications of two sites about the same subject no longer collapse into one, nor replace each other in the
  browser: the one kept had the name of the first site and the data of the second.
- The development requirements name `symfony/dom-crawler`, which the functional tests use.
- Accepts `phil/rate-limit` 0.2, the minor version its main branch opens, as well as 0.1.3.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.4.
- The development requirements accept `phil/standard-webhooks-bundle` 0.8, the minor version its main branch opens, as
  well as 0.7.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The centre says so when marking a notification read or archiving it fails: a refusal, a lost connection or an ended
  session changed nothing, without a word.
- Marking a notification read removes its “(unread)” mark, marking them all read removes their buttons as well, and the
  count the bell gives screen readers follows the number shown. The focus is no longer lost with the button pressed.
- A `fan_out` notification that no channel took — no address, no sender, a push refused — is no longer counted as sent,
  nor held as delivered by the window of duplicates; a refusal is tried again by Messenger.
- A recipient the directory gives an address for one channel only is served on it: the missing address of the other,
  email or SMS, made the whole delivery throw. It is skipped as `no_contact`.
- A notification of a type with `digest: false` is emailed at once and no longer comes back in the digest.
- A notification that arrives while the one it collapses into is read, or archived, stays unread instead of joining it
  unseen. Two that collapse at once both count.
- A notification read, archived or collapsed into while a digest is built is no longer sent as it was, nor held as sent.
- Without Twig, the signed link of a digest shows the button that stops it, where it showed the question alone.
- [Preferences](doc/preferences.md) says to read the settings again right before `save()`, which replaces them all.

### Security

- A browser that another member used no longer goes on showing them the notifications of the one before: the Web Push
  button asks the site whether the subscription is the member's, with the new route `phil_notifications_push_status`,
  and drops it otherwise. An application that declares the push routes by hand adds that one, or the button cannot be
  shown. New controller `web-push-logout`, to drop the subscription at sign-out: put it on your form.
- A member's name or a title they chose, such as `@everyone` or `<!channel>`, no longer calls a whole Discord or Slack
  channel when a notification is posted there.
- A delivery of a network this site failed to take in is no longer held as processed, which lost it at the sender's next
  attempt: with the store of phil/standard-webhooks-bundle, its id and the notification are one transaction.
- That store keeps the ids of each origin apart, so that one site cannot have the notification of another ignored by
  sending its id first. A delivery processed before the upgrade may be delivered once more if it is sent again after.
- A push subscription whose public key is no point of the P-256 curve is refused with a `422`, and one kept before is
  left out. A member who sent such a key made every delivery to them throw, and, without a bus, stopped the notification
  for the recipients after them.
- A browser no message can be encrypted for no longer stops the member's other browsers, and, without a bus, an error on
  one recipient no longer stops the others: the first one is thrown once each was served.
- The signed link of a digest, followed after the member was erased, no longer writes a row with their identifier:
  `KnownRecipientUnsubscriber` stands before the `dbal` preferences.
- A digest Messenger tries again no longer loses the notifications that left its window meanwhile: the message carries
  how far back it looks. The schedule counts it from the planned run, so that a run handled late leaves no gap after the
  one before it. The messages already queued are still read. See
  [Digest and retention](doc/digest.md#a-digest-tried-again).

## 0.7.2-alpha - 2026-12-22

### Changed

- The development requirements take `phil/standard-webhooks-bundle` 0.7, the minor version published on 2026-12-18, and
  no earlier one.
- A test holds the bell and the list to their number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- [Mercure](doc/installation.md#mercure) in the installation asks for FrankenPHP 1.14.2 or later for its built-in hub:
  that release embeds Mercure 1.1.9 and fixes thirteen flaws of FrankenPHP, one of them high, which no release of the
  bundle or of its dependencies closes.
- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.7.1-alpha - 2026-12-18

### Changed

- The development requirements accept `phil/standard-webhooks-bundle` 0.6, the minor version its main branch opens, as
  well as 0.5.
- Requires `phil/standard-webhooks` 0.2, for the `isSignedByAnyOf()` that `RemoteNotificationController` calls; 0.1 is
  no longer accepted.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/http-client`, `symfony/mime` and `symfony/routing` before 8.2.2 when installed: the package runs them
  when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-client` `CVE-2026-151740` (high),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` and `CVE-2026-149626`; `symfony/mime` `CVE-2026-149604` (high), `CVE-2026-149605` (high),
  `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.7.0-alpha - 2026-12-16

### Changed

- `remote.origins` names each origin with the `whpk_` or `whsec_` keys its deliveries are signed with, such as
  `{events: ['whpk_...']}`; the list of names of 0.6 is refused at build time. `RemoteNotificationController` takes
  this map as its third argument, and needs `phil/standard-webhooks` 0.2, for `VerifiedWebhook::isSignedByAnyOf()`.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/standard-webhooks-bundle` 0.5, the minor version published on 2026-12-11, and
  no earlier one.

### Security

- A site of a network can no longer send notifications under the origin of another. phil/standard-webhooks-bundle
  accepts a delivery signed by the key of any sender, and `RemoteNotificationController` then took the origin its
  payload named on trust: a site whose key verified could deliver as any origin in `remote.origins`. The delivery is
  now refused with a `422` unless a key of the origin it names signed it.
- The Web Push endpoints no longer read a body longer than a subscription whole. They refused a body by its declared
  `Content-Length` only, then read it all: a chunked body, which declares none, or a false length, went into memory
  whole before the 4096-byte limit applied. The body is now read to one byte past the limit, and answered `413`
  beyond it, whatever its declared length.
- Requires `symfony/http-foundation` 8.2.2; refuses `symfony/mailer` before 8.2.2 when installed: the security releases
  of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories
  fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/mailer`
  `CVE-2026-149610` and `CVE-2026-151733`.

## 0.6.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-turbo`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

### Added

- `RenderedNotification` takes an `unsubscribeUrl`, the absolute HTTPS link that unsubscribes the recipient at once;
  the `email` channel of the `first_success` mode puts it in `List-Unsubscribe`, with
  `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, the one-click unsubscription of RFC 8058 that the large mail
  providers ask of a commercial email. A link that is not one HTTPS URI, or that holds a comma, a space or a control
  character, is refused with `InvalidNotification`; the toast never carries it. The DKIM signature of the transport
  must cover both headers.
- `NotificationRepository::unmarkDigested()` gives back to the next digest the notifications of one that was not sent.
  An implementation of the application's own adds it.
- `DeliveryDedupe::beginBroadcast()` and `NotificationDedupe::BROADCAST_SCOPE`: with `delivery.dedupe` enabled, the
  broadcast channels of a type are posted to once per window, under a key of their own, drawn from the type and what
  makes the notification, in the scope `phil_notifications.broadcast`, which names no recipient. A `SendNotification`
  delivered again after its broadcast no longer posts it twice; a post that throws frees the key for the retry. An
  implementation of the application's own adds the method.

### Changed

- `SendNotificationHandler` queues the messages per recipient by batches of 500, and `Digests::sweep()` the
  `SendDigest` messages of a page in one batch, through Messenger's `BatchDispatcher`: a transport that sends several
  messages at once (Doctrine, Redis, AMQP, Amazon SQS) makes one request per batch rather than one per recipient.
  `symfony/messenger` 8.2 or later, which brings it, is required when installed.
- `doc/delivery.md` asks for `delivery.dedupe` as soon as a worker handles the notifications, since Messenger may
  deliver a `SendNotification` twice.
- `NotificationRepository::markDigested()` marks only the notifications no digest holds yet, and returns their
  identifiers; it returned nothing. A digest marks its notifications before the email goes, holds only those it marked,
  and gives them back when the sender throws: when two digests of the same recipient are built at once — two workers
  without a shared lock, a `SendDigest` Messenger delivers again —, no notification goes in both. The DBAL store marks
  each notification by its own conditional update.
- The alias of the `main` branch is `0.6.x-dev`, the minor version these changes open, so that the packages that
  require 0.6 install beside the main branch.

## 0.5.2-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- The Web Push sender asks for `minishlink/web-push` 11.0.1 or later: it builds its VAPID keys with the `JWKFactory`
  instance of `web-token/jwt-library` 4.3, whose static methods 11.0.0 called are deprecated since 4.3.0 and go away in
  5.0.

### Fixed

- A `fan_out` notification that no channel took — no address, no sender, a push refused — is no longer counted as sent,
  nor held as delivered by the window of duplicates; a refusal is tried again by Messenger.
- A recipient the directory gives an address for one channel only is served on it: the missing address of the other,
  email or SMS, made the whole delivery throw. It is skipped as `no_contact`.
- `DbalPreferences::save()` no longer fails when two first saves of the same recipient meet, say a double submit of the
  settings form: the second insert hits the primary key, its transaction is rolled back, and the save is made once more,
  which finds the row the first one wrote and writes over it, instead of throwing `UniqueConstraintViolationException`.
  The recipient is checked before the row is read, as it was before the insert.

### Security

- [Mercure](doc/installation.md#mercure) in the installation asks for a Mercure hub 1.1.7 or later, or FrankenPHP 1.14.1
  or later for its built-in hub: that release fixes thirteen flaws of the hub, five of them high, which no release of
  the bundle or of its dependencies closes.

## 0.5.1-alpha - 2026-12-02

### Fixed

- A `fan_out` notification that no channel took — no address, no sender, a push refused — is no longer counted as sent,
  nor held as delivered by the window of duplicates; a refusal is tried again by Messenger.
- A recipient the directory gives an address for one channel only is served on it: the missing address of the other,
  email or SMS, made the whole delivery throw. It is skipped as `no_contact`.
- Each plural of the catalogue `phil_notifications+intl-icu` (`centre.unread`, `digest.subject.daily`,
  `digest.subject.weekly`) names the category `one` beside its exact `=1`, as the plural rules of English and French ask
  for whole numbers and as a translation tool looks for; the text of `=1` stays, and `one` takes the singular.

## 0.5.0-alpha - 2026-12-01

### Added

- A Mailer transport past the limit of its own `rate_limiter`, the ceiling of the provider account shared by every
  package that sends through it, is handled: `MailerChannelSender` reports it as `Refused`, so that the `first_success`
  mode moves on to the next channel, and `DigestHandler` throws a `RecoverableMessageHandlingException` whose delay is
  the limiter's, for Messenger to send the digest again once the limiter allows it. See
  [Delivery](doc/delivery.md#what-moves-on-to-the-next-channel).

### Changed

- The development requirements accept `phil/standard-webhooks-bundle` 0.4, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The schedule `phil_notifications` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_notifications` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_notifications` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_notifications` passes over these options; the doc says how to share the pool and the lock
  between hosts.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- A `fan_out` notification that no channel took — no address, no sender, a push refused — is no longer counted as sent,
  nor held as delivered by the window of duplicates; a refusal is tried again by Messenger.
- A recipient the directory gives an address for one channel only is served on it: the missing address of the other,
  email or SMS, made the whole delivery throw. It is skipped as `no_contact`.
- The labels that follow a count (`centre.unread`, `digest.subject.daily`, `digest.subject.weekly`) are ICU messages of
  the catalogue `phil_notifications+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw an
  `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural rules
  ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides one of
  these keys moves it to its own `phil_notifications+intl-icu` catalogue, in ICU MessageFormat.

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.4.1-alpha - 2026-11-25

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Fixed

- A `fan_out` notification that no channel took — no address, no sender, a push refused — is no longer counted as sent,
  nor held as delivered by the window of duplicates; a refusal is tried again by Messenger.
- A recipient the directory gives an address for one channel only is served on it: the missing address of the other,
  email or SMS, made the whole delivery throw. It is skipped as `no_contact`.
- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

## 0.4.0-alpha - 2026-11-24

Each digest carries a signed link that stops it, whose route the application imports,
and the `config` preferences with a digest for everyone need a way to record it. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03).

### Added

- The text part of the digest, `@PhilNotifications/email/digest.txt.twig` (`digest.text_template`), each notification
  with the address of its subject.
- The links of a digest, `DigestLinks`: the application's page of notification preferences (`digest.preferences_route`)
  and a signed link that stops the digest, valid for a year, in the footer, in the text part and in `List-Unsubscribe`
  with `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058); the templates read `preferences_url` and
  `unsubscribe_url`.
- `DigestUnsubscriber` (`digest.unsubscriber`), implemented by `DbalPreferences`, which sets a recipient's digest to
  `never` and keeps the rest of their settings; `digest.unsubscribe`, on by default.
- `DigestUnsubscribeController` and `config/digest_routes.php`, imported outside the login firewall: a signed `POST`
  stops the digest without a CSRF token or a confirmation, a `GET` changes nothing and shows
  `@PhilNotifications/digest/unsubscribe.html.twig` with a button, a link not signed, altered or expired gets a `403`.

### Changed

- The development requirements accept `phil/standard-webhooks-bundle` 0.2, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- `NotifierChannelSender` sends `sms`, `push` and `chat` through the transports of Notifier's texter and chatter, the
  services `texter.transports` and `chatter.transports`, instead of the texter and the chatter.
- `MailerDigestSender` takes a `DigestLinks` and the text template as its last two, optional, arguments, and gives the
  digest a text part.
- With the `config` preferences and `defaults.digest` other than `never`, the container refuses to build unless
  `digest.unsubscriber` names a service or `digest.unsubscribe` is false.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8,
  `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).

### Security

- The channels of the `first_success` mode never go through `MailerInterface`, the texter or the chatter, which put a
  message holding the address or phone number and the text on the bus when `framework.notifier.message_bus` is set or
  the message is routed: they send through the Mailer and Notifier transports, and a provider's refusal is known at once.
- The digest had no text part, so that Mime drew one from the HTML without the addresses of its links, no link to the
  preferences its footer named, and no way to stop it from the email: a recurring email without `List-Unsubscribe`
  nor one-click unsubscription, which the large mail providers ask of their senders.

## 0.3.0-alpha - 2026-11-20

A type can try its channels one after the other until a provider accepts the notification, and every delivery can
hold back duplicates and count against a limit per recipient. `WebPushSender::send()`, `NotificationDispatcher::deliver()`
and the constructor of `MailerDigestSender` change. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- The `delivery` option of a type, `fan_out` by default or `first_success`, and `DeliveryMode`. In `first_success`,
  the channels outside the centre are tried in the order of the type, at once, inside the recipient's
  `SendNotification` message, until one is accepted by its provider; the centre, its toast and the broadcast channels
  stay outside the fallback.
- `ChannelSender`, the port of a channel sent at once, autoconfigured and asked before the bundle's senders:
  `NotifierChannelSender` for `sms`, `push` and `chat` through Notifier's texter and chatter, and `MailerChannelSender`
  for `email`, a plain text email through the transports of Symfony Mailer, from `delivery.from`. Only a
  `TransportExceptionInterface` of Notifier or Mailer, or a refusal of the push services, moves on to the next channel;
  any other exception goes up.
- `ChannelOutcome`: `Accepted`, `Unreachable` or `Refused`, the answer of one attempt.
- `SkipReason`: a channel skipped as `opted_out`, `quiet_hours`, `no_contact` — checked channel by channel against the
  directory's `EmailRecipientInterface` and `SmsRecipientInterface`, and the Web Push subscriptions —, `circuit_open`,
  `unavailable` or `refused`. An email left to the digest counts as accepted.
- `ChannelCircuits` and its adapter `ChannelBreakers`: with phil/circuit-breaker-bundle, the circuit `notifications.<channel>.<transport>` or
  `notifications.<channel>` guards its channel, skipped while open, a refusal recorded as a failure and an acceptance as
  a success.
- `DeliveryDedupe`, `DedupeTicket` and the adapter `NotificationDedupe`, with `delivery.dedupe`: the same notification is delivered to a recipient once per window, 300
  seconds by default or the type's `dedupe_ttl`, reserved atomically with phil/idempotency before the rate limit,
  freed after a refusal of the limit, a total failure or an exception; the centre keeps it once per window. The key is
  the message's `dedupeKey`, or its subject, data, actor and origin, with the type and the recipient.
- `SendNotification::$dedupeKey`, and the `dedupeKey` argument of `Notifications::send()` and `sendToAudience()`.
- `RecipientRateLimit` and `delivery.rate_limiter`: a limiter of symfony/rate-limiter, named in the configuration,
  spent once per recipient and delivery with a channel outside the centre; an `urgent` type passes, and a refusal
  leaves the notification in the centre.
- `delivery.single_server`. In the prod environment, a cache pool of the window or a limiter storage local to each
  server is refused, with `StoreLocality` and `RateLimitGuard` of phil/rate-limit, unless it is `true`.
- `DeliveryResult` — `sent`, `duplicate`, `rate_limited` or `failed`, the channels that took the notification, the
  channel `first_success` chose and the reason of each channel skipped —, dispatched as `NotificationDelivered` and
  logged without the recipient.
- `DeliveryFailed`, thrown last when no channel took the notification and one was refused or held back by its circuit,
  for Messenger to try again. Without a bus, a message for several recipients delivers to each of them first, and the
  broadcast waits for the retry.
- `Channels::reaches()` and `Channels::base()`.
- `DeliveryPolicy`, holding the channel senders, the window, the limit and the breakers of `NotificationDispatcher`.
- The documentation of the delivery: the modes, why `framework.notifier.message_bus` stays disabled, accepted meaning
  accepted by the provider, the window, the limit, the breakers and the result.

### Changed

- `WebPushSender::send()` returns a `ChannelOutcome`. `MinishlinkWebPushSender` answers `Accepted` when a push service
  took the message, `Unreachable` without a subscription or when every one was forgotten after a `404` or a `410`, and
  `Refused` otherwise.
- `NotificationDispatcher::deliver()` returns a `DeliveryResult`. The lines it logged for a channel without an address,
  without Notifier or without a Web Push sender are replaced by the one line of the result.
- `MailerDigestSender` sends through a Mailer `TransportInterface`, the service `mailer.transports`, rendered first by
  the optional `BodyRendererInterface`, instead of `MailerInterface`. The digest is removed without
  `mailer.transports`, as it was without `mailer`.
- The WebPush test ignores the notice the library logs when neither GMP nor BCMath is loaded, which depends on the PHP
  build.

### Security

- A digest no longer goes through `MailerInterface`, which put a `SendEmailMessage` holding the address and every line
  of the digest on the bus when the application routed it. The documentation says not to route `SendEmailMessage`,
  `SmsMessage` and `ChatMessage`, which hold addresses and text, and a test shows what they carry.
- `InvalidNotification` names a refused identifier, key or value by its length, never by its first characters, which
  could be an address in the logs or in a failed message.
- The log line of a delivery leaves the recipient out.

## 0.2.0-alpha - 2026-11-18

Recipients, identifiers and keys of the three tables compare byte by byte on MySQL
and MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- `NotificationTables::configure()` takes the platform of the connection as its fourth argument, and the schema
  listener gives it: on MySQL and MariaDB, `id`, `recipient`, `type`, `actor`, `subject_type`, `subject_id` and
  `group_key` of `phil_notifications`, `recipient` of `phil_notification_preferences` and `id` and `recipient` of
  `phil_notification_push_subscriptions` take the `utf8mb4` character set and the `utf8mb4_bin` collation. PostgreSQL
  and SQLite keep their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the recipient `member:ann` read, marked as read
  and deleted the notifications of `member:Ann`, shared their preferences and was sent to their push subscriptions:
  the store selects by recipient in SQL.

## 0.1.0-alpha - 2026-11-14

### Added

- `Notification`, made of references only — a type, a recipient, an actor, a `SubjectReference` and up to sixteen
  identifiers in `NotificationData` —, unread, read or archived, collapsing a later similar one into its count;
  `Identifiers` checks every key and identifier, and refuses spaces and `@`.
- `NotificationType` and `NotificationTypes`, declared under `phil_notifications.types`: each recipient's channels,
  the broadcast channels posted to once, collapsing, digest, toast, importance and translation keys; `Channels`.
- `Notifications::send()` and `sendToAudience()`, checking everything at the call; `SendNotification`, a Messenger
  message of identifiers split into one message per recipient by `SendNotificationHandler`; `AudienceProvider`.
- `NotificationDispatcher`: the centre with toasts, email left to the digest, quiet hours holding back what
  interrupts, channels turned off per type, Web Push through `WebPushSender`, the other channels through Symfony
  Notifier at the address of `RecipientDirectory`, and the broadcast channels; `OutgoingNotification`, whose chat
  message carries the title and the body.
- `WebPushMessage`, what a `WebPushSender` sends: the payload, kept within one encrypted record, the urgency from the
  type's importance, the topic of a collapsing type and the time to live.
- Web Push under `phil_notifications.web_push`: `PushSubscription`, an endpoint on a public HTTPS host and two keys;
  `PushSubscriber`, checking the push service against `push_services`; `PushSubscriptions`, with
  `DbalPushSubscriptions` and `InMemoryPushSubscriptions`, a bounded number of browsers per recipient;
  `MinishlinkWebPushSender` on minishlink/web-push, through Symfony HttpClient with private networks refused, forgetting
  the subscriptions a push service no longer knows; `VapidKeys` and `phil:notifications:vapid-keys`;
  `PushSubscriptionController` and `config/push_routes.php`; the `PhilNotifications:WebPush` component, the `web-push`
  Stimulus controller and the service worker `push-worker.js`.
- `NotificationRenderer`, writing a notification out when it is shown from its type's templates in the
  `phil_notifications` domain, with the subject resolved by `SubjectResolver` services.
- `NotificationPreferences` and `RecipientSettings` — digest, `QuietHours`, opt-outs, locale —, with
  `ConfiguredPreferences` and `DbalPreferences`.
- `NotificationRepository`, with `DbalNotificationRepository` — one indexed count for the bell, one update to
  collapse — and `InMemoryNotificationRepository`; `NotificationTables`, its instants in `datetime_utc_immutable`
  columns, and `NotificationSchemaListener`.
- `Digests`, `SendDigests`, `SendDigest` and `MailerDigestSender`, for the daily and weekly digests, whose
  `TrackingHeader` follows no opens nor clicks unless the recipient agreed to it through `EmailTrackingConsent`;
  `Retention`, `PurgeNotifications` and `phil:notifications:purge`; `NotificationSchedule` for Symfony Scheduler.
- `CurrentRecipient`, with no default: the application names its members by a stable identifier, and
  `CheckedCurrentRecipient` refuses one that looks like an email address; `NoCurrentRecipient` without one, and the
  container stops when Symfony Security is installed and the centre has none.
- The centre: `CentreController` and its routes, `CentreRequest` and its stateless CSRF token, `CentreView` and the
  `PhilNotifications:Bell`, `PhilNotifications:List` and `PhilNotifications:Toasts` components, with their templates,
  translations in English and French and a stylesheet on PHIL UX's tokens.
- `MercureToasts`, which logs a hub that cannot publish and does not fail the delivery, and `FlashToasts`, and the
  `notifications` Stimulus controller, which respects `prefers-reduced-motion`.
- `RemoteNotificationReceiver`, `ForwardingRemoteReceiver`, `RemoteNotification` and `RemoteNotificationController`,
  receiving the notifications of a network signed as Standard Webhooks.
- `PhilNotificationsBundle`, its configuration and `NotificationsPass`; with AssetMapperBundle, the controllers, the
  stylesheet and the service worker mapped in its `asset_mapper` extension.
- The benchmarks of the unread count and of the delivery.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
