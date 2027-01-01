# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/newsletter-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.11.0-alpha.

### Security

- The proof of a consent quotes the text the page showed. It was written again when the form was sent: a list renamed in
  between left the proof of a text nobody had read. The pages now send the fingerprint of their text; when it differs,
  they answer `422`, keep nothing and show the new text. The confirmation names its list, and so does its proof.
- A subscription that nobody confirms is deleted after 30 days, `confirmation.expire_after`, and so is one refused
  because its domain receives no mail: the address was kept for ever, and may have been typed by someone else. The
  schedule `newsletter` does it every hour; without the Scheduler, run `phil:newsletter:purge` each day. The table of the
  memberships gains an index: see [Upgrading from 0.10](doc/storage.md#upgrading-from-010).
- The messages sent to each person and their clicks are deleted after 13 months, `retention.recipients`; they were kept
  until the person was erased. The totals of links and the counts of send runs stay: read those counts rather than
  `Campaigns::results()` for a campaign older than that. The same schedule and command delete them; their two tables gain
  an index. See [How long it is kept](doc/tracking.md#how-long-it-is-kept).
- `previous_secrets` lets the secret change without loss: the links and return paths signed under a former secret still
  work, the suppressed addresses stay suppressed and the proofs of consent are still found. A new secret broke every
  unsubscription link, and let the bundle write again to an erased address that had complained. With
  `previous_links: false`, for a secret that leaked, the former links and return paths are refused and the rest is kept.
  See [Changing the secret](doc/configuration.md#changing-the-secret).
- Refuses `phil/standard-webhooks-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Added

- `confirmation.link_lifetime`, seven days by default, sets how long the link of a confirmation works, which may be
  less than its subscription is kept: three days and seven days, for instance. `confirmation.expire_after` now accepts
  less than seven days, down to that lifetime.
- `retention.ended` deletes a subscription that long after the person left the list, and forgets their address when they
  have no other; off by default. The proof of the consent and the suppressed addresses stay. See
  [Lists and subscribers](doc/subscriptions.md#lists-and-subscribers).
- `inactivity` asks whoever has done nothing for long, twelve months by default, whether they want to stay, once, then
  ends the subscriptions of those who have not answered 30 days after the message left; off by default. A click is not
  an action. `Subscriptions::recordAction()` keeps one the bundle does not see. The table of the subscribers gains two
  columns and an index: see [Subscribers who go silent](doc/subscriptions.md#subscribers-who-go-silent) and
  [Upgrading from 0.10](doc/storage.md#upgrading-from-010).

### Changed

- **Breaking** for a repository of your own: `SubscriberRepository` declares `unconfirmed()`, `removeUnconfirmed()`, `ended()`,
  `removeEnded()`, `recordAction()`, `inactive()`, `markAskedToStay()`, `unanswered()` and `claimUnanswered()`. The enum
  `ConsentSource` gains the cases `Expiry`, `Renewal` and `Inactivity`, and `LinkPurpose` the case `Stay`.
- **Breaking** for a repository of your own: `DeliveryRepository` declares `purge()`, and `EngagementRepository`
  `purgeRecipientClicks()`.
- **Breaking:** a copy of `subscribe.html.twig` or `preferences.html.twig` of the application must hold the hidden field
  `consent`, with `fingerprint` as its value: see [The proof of consent](doc/subscriptions.md#the-proof-of-consent).
- **Breaking** for a throttle of your own: `ConfirmationThrottle::allowsConfirmation()` takes the list as its second
  argument.
- **Breaking** for a repository of your own: `DeliveryRepository::claim()` takes the moment as its second argument, and
  `interrupt()` and `requeueInterrupted()` are new. A `match` over `DeliveryStatus` needs the case `Interrupted`.
- Each proof of consent keeps the name its list had at that time, which the export gives as `list`; `list_name_now` is
  the present one. Proofs written before have none. The table of the proofs gains the column `list_name`: see
  [Upgrading from 0.10](doc/storage.md#upgrading-from-010).
- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

### Fixed

- Someone who asks for two lists in a row gets the confirmation of each: the delay between two confirmations counted the
  person, not the list, and the second request waited without a message.
- A message sent a second time, after a worker stopped before it could note the first, carries the same `Message-ID`, so
  that a mailbox can tell the copy. The documentation promised it for confirmations, and nothing did it.
- A profile at its daily ceiling no longer spends the pace of the recipient's domain, and its messages wait for the next
  day at once, instead of asking again every minute.
- A message whose worker was stopped while sending it is closed as `interrupted` after an hour, with a warning, and its
  send run completes; it stayed `sending` for ever. It is not sent again by itself, since it may have left:
  `SendRuns::sendInterrupted()` does it when you decide so. The table of the deliveries gains a column and an index: see
  [Upgrading from 0.10](doc/storage.md#upgrading-from-010).
- The tables of the bundle are in the schema Doctrine compares: the listener that adds them was never registered, so
  `doctrine:migrations:diff` wrote nothing for them, or their removal once they existed. An application that registered
  `NewsletterSchemaListener` itself removes that service.

## 0.10.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; someone whose address was taken for another's has to subscribe
again, and the migration stops if two editors of a campaign differ by final spaces only. See [Upgrading from
0.9](doc/storage.md#upgrading-from-09). On PostgreSQL, there is nothing to run. If a migration that dropped the unique
indexes ran on MySQL, remove the duplicates written since, then the next diff adds them back. On SQLite, the next diff
writes one migration that rebuilds the tables with their rows; until it runs, the former constraints still refuse the
duplicates.

### Security

- On MySQL and MariaDB, `muller@example.com` subscribes after `müller@example.com`: the schema listener did not give its
  platform to `NewsletterSchema::configure()`, so that the tables created by `doctrine:migrations:diff` folded case and
  accents. The second address was taken for the first, nothing was written for it and no error was raised. The keys now
  take the `utf8mb4_bin` collation that the documentation promised.
- An account reads, links and erases the subscriptions of its own external id only, no longer those of an identifier
  that differs by case, accents or a final space.
- Under `approval.four_eyes`, the second of two editors whose identifiers differ by case or accents only is kept, and no
  longer approves the campaign they edited. Two identifiers that differ by final spaces only count as one.

### Changed

- The development requirements accept `phil/automations` 0.2, the minor version its main branch opens, as well as 0.1.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep a list, a subscriber,
  a link and a send run from being written twice, `phil_newsletter_*_u0`: every diff after the first did, and that
  migration removed them on MySQL and failed on PostgreSQL. The tables now declare them as unique indexes, which is how
  Doctrine reads them back.

## 0.9.0-alpha - 2026-12-26

**To do when upgrading**: give each sender profile an `identity`, without which nothing is sent; run the migration that
adds the tables `phil_newsletter_consent`, `phil_newsletter_soft_bounce` and `phil_newsletter_campaign_editor`, the
columns `sender_profile`, `layout` and `asked_at` of `phil_newsletter_send_run`, `approved_layout` of
`phil_newsletter_campaign` and `pending_external_id` of `phil_newsletter_membership`, and schedule
`phil:newsletter:purge-consents` each day; approve again the campaigns that name a template; pass
`addressVerified: true` to `Subscriptions::subscribe()` with an `externalId` whose address the application confirmed,
and the editor to `Campaign::edit()` under `approval.four_eyes`; with `bounces.imap.delete`, give the bounces a folder
of their own; name the DKIM selectors of each profile, or turn the new check off, or the send run of every campaign is
paused before its first message; set `sites.<key>.base_url` for every site that has a list: without it, its lists and
campaigns are refused. See [Upgrading to 0.9](doc/campaigns.md#upgrading-to-09).

### Added

- The identification of the sender: `profiles.<name>.identity` holds its name, mailing address and contact, which every
  message shows, as Canada's anti-spam law asks. A template that does not show them gets them at the end of the message.
  See [The identification of the sender](doc/campaigns.md#the-identification-of-the-sender).
- The proof of consent: the provenance, the text shown, the version of the form and the date of each subscription,
  confirmation and departure, in the table `phil_newsletter_consent`, the address as a keyed hash; `Consents` reads it,
  `consent.form_version` and `consent.proof_years` set it, `phil:newsletter:purge-consents` deletes what is no longer
  needed. See [The proof of consent](doc/subscriptions.md#the-proof-of-consent).
- The subscription page shows who asks for the consent, for what, and how to withdraw it.
- The check before sending: before a campaign queues its messages, the SPF, DKIM and DMARC of its sender profile are
  read in the DNS by `phil/mail-auth-check`, and the share of its recent messages reported as spam is read in its send
  runs. A profile that fails has its run paused, with the reason `authentication` or `complaints`, until an operator
  resumes it. `before_sending` sets it, `before_sending: false` turns it off, and `profiles.<name>.authentication`
  names the DKIM selectors, the SPF includes and the return path. See
  [The check before sending](doc/campaigns.md#the-check-before-sending).
- A warning in the log, once a day at most for each sender profile, when a confirmation or a template sent on its own
  leaves while the SPF, DKIM or DMARC of its profile fails: the message is sent all the same. `before_sending` and
  `before_sending.authentication` turn it off. See
  [The check before sending](doc/campaigns.md#the-check-before-sending).
- `SendingCheck` and its `SendingVerdict`, for a page of the application that shows what a profile lacks; the exception
  `SendingBlocked`; `ComplaintLimit`; `PauseReason::Authentication`.
- The Flex recipe 0.9 names a DKIM selector, and turns the check off in the environments `dev` and `test`.
- The health check `newsletter`, with `phil/monitoring-bundle`: `degraded` as long as a send run is paused by the
  circuit breaker or the check before sending. The queue is empty meanwhile, and looks well. See [Send runs and the
  circuit breaker](doc/campaigns.md#send-runs-and-the-circuit-breaker).
- `SendRunPaused` carries the messages sent, failed, bounced and complained that the pause was decided on.
- `SuppressionReason` tells an address that bounced from one the provider keeps on its own list, one that reached the
  limit of soft bounces, and a complaint; `SuppressionRepository::reason()` reads it. The first three were kept as
  `bounced`. See [Bounces](doc/bounces.md).
- `Subscriptions::undoLeave()`, which gives back a list an automation took away.

### Changed

- **Break.** A sender profile without `identity` sends nothing: its campaigns are paused with the reason
  `identification`, its confirmations and single templates throw `SenderNotIdentified`, and the subscription page of its
  lists fails.
- **Break.** `Subscriptions`, `SubscriptionController` and `NewsletterPrivacy` take new arguments, and
  `ContentRenderer::template()` the identity of the sender: an application that builds or calls them itself follows
  [Upgrading to 0.9](doc/campaigns.md#upgrading-to-09).
- **Break.** `Subscriptions::subscribe()` and `join()` require a `ConsentEvidence`, their third argument, that holds the
  text the person agreed to or the reason their consent is implied, the new enum `ImpliedConsent`: without either, they
  throw `InvalidNewsletterValue` and keep nothing. `$externalId` becomes the fourth argument of `subscribe()`. An
  automation joins a list with its provenance alone. See [The proof of consent](doc/subscriptions.md#the-proof-of-consent).
- **Break.** `Subscriptions::subscribe()` asks an active or paused subscriber to confirm a list with a double opt-in: an
  application that already has their consent calls `join()`.
- **Break.** `SubscriberRepository` declares `countSoftBounce()`, and `Subscriber::softBounce()` is removed: the count is
  the store's.
- **Break.** `Subscriptions::subscribe()` ties `$externalId` to the subscriber once the address is confirmed, or at once
  with the new argument `addressVerified: true`; a list without a double opt-in ignores it otherwise.
- **Break.** The approval holds for the template of the campaign too: a campaign that names one is approved again when
  it changed, and once after the upgrade. `Campaign::approve()` and `start()`, `CampaignApproval` and
  `SendRuns::start()` take the new `Layout`; `SendRuns::current()` returns `null` when no run is queuing, rather than
  start one.
- **Break.** The handlers throw `MailNotSent` in place of the exception of the transport.
- **Break.** `SubscriberRepository` declares `linkExternalId()`, `forgetPendingExternalId()`, `messageAccepted()`,
  `saveSuppressed()` and `saveRefused()`; `SendRunRepository`, `layout()`, `stalled()`, `askAgain()` and
  `countPausedAutomatically()`, and its `create()` takes the layout; `SuppressionRepository`, `reason()`, and its
  `suppress()` takes a `SuppressionReason`. `DeliveryRepository::save()` changes a delivery that is there and never
  inserts one. `Subscriber::delivered()` is removed.
- `BounceHandler::handleEvent()` takes the provider's identifier of the message, then whether the provider kept the
  message for an earlier failure, as optional last arguments.
- `SendRuns::resume()` also asks a worker to queue the rest of a campaign whose messages were not all queued.
- Requires `phil/bounce-parser` 0.2, which reads the type of a provider's bounce.
- The erasure of a subscriber keeps the proof of their consents, under a keyed hash, for the time of the prescription.
- Requires `phil/mail-auth-check` and `symfony/translation-contracts`.
- `SendRuns::resume()` checks the SPF, DKIM and DMARC of the profile again, and throws `SendingBlocked` when one fails.
- `SendRunRepository` declares `totalOfProfile()`: a repository of the application's own implements it.
- Requires `phil/mail-auth-check` 0.2, the minor version its main branch opens, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements accept `phil/standard-webhooks-bundle` 0.8, the minor version its main branch opens, as
  well as 0.7.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A campaign whose `SendCampaign` message the queue refused or lost stayed `sending` for ever, with nobody to send it:
  the schedule asks for it again after a quarter of an hour, during the day it started. An automation step tried again
  after such a refusal queues its message too. See [Sending](doc/campaigns.md#sending).
- Changing or removing a template while a campaign leaves no longer changes the messages still to send: the run keeps
  the layout it started with.
- `delete: true` erased every message marked deleted in the folder of the bounces, those another mail client marked
  included: `UID EXPUNGE` now erases the messages handled only, where the server knows it. See
  [The bounce mailbox](doc/bounces.md#the-bounce-mailbox).
- A subscriber who left, paused, was erased or bounced while a worker waited for the mail server or the DNS had their
  former state written back: each write now changes only what it is about.
- Undoing an automation that removed a subscriber from a list no longer puts back someone who left by themselves since,
  and no longer invents a consent for someone who was not on the list.
- The documentation says that a message *accepted by the transport*, not delivered, resets the count of soft bounces.
- A list that takes another sender profile no longer takes along the messages it sent and their complaints: a send run
  keeps its profile, in the new column `sender_profile`, and sends, is checked and is resumed under it. A profile was
  blocked for the complaints of another, or freed of its own. See
  [The check before sending](doc/campaigns.md#the-check-before-sending).
- A message delayed several times counts as one soft bounce: each notice counted, and one message was enough to suppress
  an address. See [Bounces](doc/bounces.md).
- A `bounce` or `dropped` event of a provider suppresses the address only when the failure is permanent or its type
  unknown: a full mailbox, a message refused for its content or its sender's reputation are soft bounces, and an
  automatic reply changes nothing. Someone the provider holds as unsubscribed, code 606 of Mailgun, is unsubscribed and
  their address is no longer suppressed. The fifteen Mailer bridges that report bounces are tested through their
  converters. See [Providers' webhooks](doc/bounces.md#providers-webhooks).
- A bounce report that says a message was delivered to one recipient and refused to another no longer suppresses the
  subscriber it was delivered to: only what the report says of the subscriber of the delivery counts, and a report that
  does not tell is left for review. See [Bounces](doc/bounces.md#the-bounce-mailbox).

### Security

- Whoever subscribed someone else's address with their own `externalId` tied it to their account: they then read its
  subscriptions, clicks and consents through an access request, and erased them. The identifier now awaits the
  confirmation. See [The identifier of the application](doc/subscriptions.md#the-identifier-of-the-application).
- The four-eyes rule let whoever rewrote the draft of someone else approve their own words: it now refuses everyone who
  wrote or edited the campaign. See [Approval](doc/campaigns.md#approval).
- The template of an approved campaign could be changed before it left, and the new text was sent without approval. See
  [Approval](doc/campaigns.md#approval).
- `number_format` took any number of decimals: one short template exhausted the memory of a worker, or ended the
  preview, outside `RenderBudget`. It writes at most 100. See [Templates of administrators and
  members](doc/campaigns.md#templates-of-administrators-and-members).
- The address of a subscriber no longer reaches the logs of Messenger when a mail server refuses it: `MailNotSent` names
  the message, the class of the failure and its code.
- **Break.** The body of a campaign holds 262,144 bytes at most, `Campaign::MAX_BODY_BYTES`, the bound its preview already
  had: it is laid out again for each recipient. A longer one is refused with `InvalidNewsletterValue`, and one already
  kept can no longer be read: shorten it before the upgrade.
- The names of the columns the DBAL stores insert are checked before any query. None came from a request.
- Whoever typed the address of an active subscriber on the form of a list with a double opt-in subscribed them at once,
  even to a list they had left, and the proof said that they had consented: the confirmation is now sent to them first.
  See [Lists and subscribers](doc/subscriptions.md#lists-and-subscribers).
- A site without a `base_url`, or with a blank one, is refused with the new exception `SiteWithoutBaseUrl`: its lists
  are not saved, nobody subscribes to them, its campaigns are neither sent nor scheduled, and a message already queued
  is not sent. The links of its messages, signed tokens included, took the host of the router, which may be another
  site's. See [Sites](doc/subscriptions.md#sites).
- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.8.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/standard-webhooks-bundle` 0.7, the minor version published on 2026-12-18, and
  no earlier one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`. `CVE-2026-156288` touched the templates this package renders in a sandbox: the result of an
  operator, such as `[object] + []`, printed an object whose `__toString()` the policy does not allow.

## 0.8.0-alpha - 2026-12-18

### Added

- `render_budget.max_value_bytes`, `render_budget.max_total_bytes` and `render_budget.max_loop_items` set what one
  render of a sandboxed template may spend; the defaults stay 1 MiB per string, 16 MiB in all and 10,000 loop items.
  `RenderBudget` takes them in its constructor, and `SandboxedTemplates` takes its `RenderBudget`. See
  [Campaigns](doc/campaigns.md).
- `phil:newsletter:fetch-bounces` warns when `bounces.imap` is on without `bounces.verp`: the configuration is
  accepted, but the reports of the mailbox name no signed delivery and change no subscriber. See
  [Bounces](doc/bounces.md).

### Changed

- The development requirements accept `phil/standard-webhooks-bundle` 0.6, the minor version its main branch opens, as
  well as 0.5.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Fixed

- A message of the bounce mailbox that `phil/bounce-parser` does not recognise — spam sent to the bounce address, a
  reply written by a person — is ignored again, as before 0.7.0-alpha: `BounceHandler` answers `BounceOutcome::Ignored`
  and the message is marked read, or deleted with `delete: true`, instead of being set aside and `\Flagged`. Only the
  reports the parser recognises but that name no signed delivery, or that it leaves to review, are set aside for an
  operator. See [Bounces](doc/bounces.md).

### Security

- Requires `phil/markup` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.7.0-alpha - 2026-12-16

A report of the bounce mailbox that names no signed delivery no longer changes a
subscriber, and `BounceMailbox` gains a method.

### Changed

- Requires `phil/markup` 0.4 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- Accepts `phil/standard-webhooks` 0.2, the minor version published on 2026-12-16, as well as 0.1.
- The development requirements take `phil/privacy-bundle` 0.6 and `phil/standard-webhooks-bundle` 0.5, the minor
  versions published on 2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/mailer`, `symfony/mime`, `symfony/routing` and `symfony/security-core`
  8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`; `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`; `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` and `CVE-2026-149627`.
- A message of the bounce mailbox changes a subscriber only when it names, by a VERP tag signed under the bundle's key,
  a delivery the bundle sent. Anyone can mail that mailbox: a delivery status notification or an abuse report naming a
  subscriber's address suppressed it, stopped every message to it and announced it `bounced` or `complained`. A report
  that names no such delivery — without `bounces.verp`, every report — now changes nothing: `BounceHandler` answers
  the new `BounceOutcome::Review`, also for the messages `phil/bounce-parser` leaves to review, and
  `FetchBouncesHandler` sets the message aside through the new `BounceMailbox::setAside()`, which an implementation of
  the application's own adds; `ImapBounceMailbox` flags it read and `\Flagged`, never deleted, even with
  `delete: true`. The tag is read from the address the report came to, else from the return path of the message an
  abuse report returns. A provider's event, posted to a signed webhook, is handled as before. Turn `bounces.verp` on
  with `bounces.imap`. See [Bounces](doc/bounces.md).
- A sandboxed template can no longer exhaust the memory or the time of a worker before its output is measured: a
  string doubled by `set` a few dozen times, a `replace` or a `join` that multiplies its input, or loops nested over
  long lists ran unbounded until the output was cut at a megabyte. `RenderBudget`, an extension of the sandbox's own
  environment, checks while the template renders each string a concatenation, a filter or an output produces, captured
  blocks included (1 MiB), all of them together (16 MiB) and the items the loops walk (10,000); `replace` and `join`
  measure their result before building it. A template past its budget throws `InvalidNewsletterValue`. See
  [Templates of administrators and members](doc/campaigns.md#templates-of-administrators-and-members).
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.6.0-alpha - 2026-12-11

### Added

- `DeliveryStatus::Sending` and `DeliveryRepository::claim()`: a delivery still to send, queued or failed, is marked as
  being sent by a conditional update, which says whether it landed. An implementation of the application's own adds
  the method.
- `Membership::$confirmationSentAt` and `SubscriberRepository::markConfirmationSent()`: the membership keeps when the
  confirmation of a double opt-in left, in the new nullable column `confirmation_sent_at` of
  `phil_newsletter_membership`, which the schema listener adds. An implementation of the application's own adds the
  method.
- `SendRuns::queuePending()` queues again, by batches of 500, the deliveries of a run still to send; `resume()` calls
  it.

### Changed

- `FetchBouncesHandler` reads the bounce mailbox under the lock `phil_newsletter.bounce_mailbox`, and
  `SendConfirmationHandler` sends the confirmation of a subscription under a lock of its own, both from `lock.factory`
  when the application defines it: a second worker handed the same message at once, or the command
  `phil:newsletter:fetch-bounces` next to the schedule, handles nothing, rather than counting each soft bounce twice
  or sending the confirmation twice. `symfony/lock` is suggested. `doc/installation.md` tells what each handler does
  with a message handled twice.
- `SendDeliveryHandler` claims the delivery before anything else: when two workers are handed the same `SendDelivery`,
  only the one whose claim lands checks, sends and counts it. Every outcome saves the delivery, a message held by the
  send window or the pace included, and an exception gives it back as it was. A worker stopped between the claim and
  the save leaves the delivery `sending`, which no retry sends.
- `SendCampaignHandler` and `SendRuns::resume()` queue the `SendDelivery` messages by batches of 500 through
  Messenger's `BatchDispatcher`: a transport that sends several messages at once (Doctrine, Redis, AMQP, Amazon SQS)
  makes one request per batch. On Doctrine and SQLite, 2,500 messages go from about 1 s to about 50 ms
  (`QueueingBench`). A batch the transport refuses fails the handler; Messenger's next attempt at `SendCampaign`
  queues again the deliveries of the run still to send before it creates the rest, so that a refused batch no longer
  leaves up to 500 deliveries without a message until the run is paused and resumed.
- `SendConfirmationHandler` marks the membership once the confirmation left, and sends nothing for a membership
  already marked: a message Messenger delivers again after the email left no longer sends it a second time.
  Subscribing again saves a new membership, unmarked, and so asks for a new confirmation.

## 0.5.2-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.5.1-alpha - 2026-12-02

### Fixed

- The plural `preferences.weeks` of the catalogue `phil_newsletter+intl-icu` names the category `one` beside its exact
  `=1`, as the plural rules of English and French ask for whole numbers and as a translation tool looks for; the text of
  `=1` stays, and `one` takes the singular.

## 0.5.0-alpha - 2026-12-01

### Added

- `bounces.remote_event_consumers`, a list of webhook routes whose mailer events `MailerEventConsumer` consumes, one
  `remote_event.consumer` tag per route, so that each sender profile can post its events through its own provider
  account and route. One name alone stays valid, as `remote_event_consumers: <name>` or under the former key
  `remote_event_consumer`; an empty name is refused.
- A Mailer transport past the limit of its own `rate_limiter`, the ceiling of the provider account shared by every
  package that sends through it, is handled: `SendDeliveryHandler` sends the message again once the limiter allows it,
  through a delayed `SendDelivery`, with no failure counted in the send run or its circuit breaker and the delivery
  unchanged; `SendConfirmationHandler` throws a `RecoverableMessageHandlingException` whose delay is the limiter's.
  [The provider's ceiling](doc/configuration.md#the-providers-ceiling) sets it beside the pace of each profile.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4 and `phil/standard-webhooks-bundle` 0.4, the minor
  versions of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- The schedule `newsletter` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.newsletter` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_newsletter`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.newsletter` passes over these
  options; the doc says how to share the pool and the lock between hosts. `NewsletterSchedule::NAME` holds the name of
  the schedule.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`preferences.weeks`) are ICU messages of the catalogue `phil_newsletter+intl-icu`,
  given `{count}`: a count of 0 no longer makes the translator throw an `InvalidArgumentException`, which answered 500,
  and French puts 0 and a fraction in the singular, as its plural rules ask. A number is printed in the format of the
  locale (`1,000,000`, `1 000 000`). An application that overrides one of these keys moves it to its own
  `phil_newsletter+intl-icu` catalogue, in ICU MessageFormat.

## 0.4.1-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later. Before it, the sandbox in which `SandboxedTemplates` renders the templates of
  administrators and members let `join`, `first` and `last` read the public properties of an object of the context, and
  an assignment, a test or a spread argument call `__toString()` without asking the policy (advisories of 2026-11-24).
  The allowlist is unchanged; a test renders each of these against an object of the context and checks that nothing of
  it comes out.

## 0.4.0-alpha - 2026-11-24

A campaign is sent once approved, by default, and the tables gain a table, columns and
an index. See [Upgrading to 0.3](doc/campaigns.md#upgrading-to-03).

### Added

- Approval before sending: `approval.required`, on by default, `approval.role` (`ROLE_NEWSLETTER_APPROVER`) and
  `approval.four_eyes`; `Campaigns::approve()` and `withdrawApproval()`, `Campaign::approve()`, `withdrawApproval()`
  and `isApproved()`, the author of a campaign, `CampaignApproval` with who approved it and when, `ApprovalPolicy`,
  `ApprovalRefused` and the event `CampaignApproved`. An edit of a campaign withdraws its approval; a scheduled
  campaign whose time has come waits for its approval.
- Send runs: `SendRun`, one per attempt at sending a campaign, its number, state, counts — queued, sent, failed,
  skipped, bounced, complained — and dates, `SendRunStatus`, `SendRunCounter`, the port `SendRunRepository` and
  `DbalSendRunRepository` on the table `phil_newsletter_send_run`, and `SendRuns`, whose counts each worker adds to in
  one statement; each delivery of a campaign names its run, and no run sends twice to one recipient.
- The circuit breaker of a send run, `circuit_breaker`, on by default: `BreakerPolicy` pauses a run once, of at least
  `minimum` messages tried since it started or was resumed, the share of complaints, bounces or transport failures
  passes its threshold, and dispatches `SendRunPaused` with its `PauseReason`; `SendRuns::resume()` by an operator
  queues again what the run holds and dispatches `SendRunResumed`; `pause()` and `cancel()` for an operator, and
  `SendRunCompleted` once every message of a run was sent or skipped. A paused run holds its messages, queued.
- `DeliveryRepository::countOfRun()`, `pendingOfRun()` and `skipPendingOfRun()`.
- The migration from the tables of 0.2, tested on MySQL 8.4 and PostgreSQL 17 from tables holding rows.
- `TextPart`, the Mime `HtmlToTextConverterInterface` that writes the text part of a message from its HTML, the
  address of every web link between angle brackets after its words, the head, the styles and what is hidden left out,
  with a fuzz target.

### Changed

- `NewsletterSchema::configure()` adds the columns and the regular indexes the tables of the newsletter lack, besides
  the tables a schema lacks: the comparison of the schema introspected with the schema configured is the migration.
- `Campaign::start()` refuses a campaign that awaits its approval, unless it is told approval is not required;
  `Campaigns::sendNow()` starts a send run and names it in `SendCampaign`.
- `Campaigns` takes the `SendRuns`, then an optional `ApprovalPolicy`, authorization checker, token storage and event
  dispatcher; `SendCampaignHandler` takes the `SendRuns` and whether approval is required; `SendDeliveryHandler` and
  `BounceHandler` take the `SendRuns` as their last, optional argument.
- The development requirements accept `phil/privacy-bundle` 0.3 and `phil/standard-webhooks-bundle` 0.2, the minor
  versions of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- `SendDeliveryHandler` and `SendConfirmationHandler` take a Mailer `TransportInterface`, the service
  `mailer.transports`, instead of `MailerInterface`.
- `ContentRenderer` draws the text part with `TextPart` instead of Mime's `DefaultHtmlToTextConverter`, and no longer
  decodes the entities of what its converter returns.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `phil/markup` 0.3,
  `symfony/event-dispatcher-contracts` 3.8, …), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4).

### Security

- A campaign message or a confirmation no longer goes through `MailerInterface`, which put a second message on the bus
  when the application routed `SendEmailMessage`: the subscriber's address and the signed confirmation or
  unsubscription link waited in the Messenger transport and its failure transport. The handlers send through the
  Mailer transports, and a refusal of the transport fails the handler, for Messenger to retry its message, which
  carries identifiers only.
- The text part of a campaign, a confirmation or a message of a template keeps the address of each link: the
  unsubscription, the preference center and the confirmation of a double opt-in were only in the `href` of the HTML,
  so that a reader of the text part had no way to unsubscribe or confirm.
- Every message carries a `TrackingHeader` that turns off the mail provider's open and click tracking: a provider that
  tracks by default no longer adds a pixel per recipient nor rewrites the links, the signed ones included, through its
  own domain; `ClickTracker` alone counts the clicks of a campaign.
- The keys of the VERP tags and of the suppression hashes were derived from `secret` when the container was built,
  before an environment variable or `%kernel.secret%` had its value: they were an HMAC of the placeholder the
  configuration held, a value anyone could compute, which changed with the parameters of the application. A forged
  bounce could pass the VERP check, and the hashes of the forgotten addresses stopped matching after a change of
  parameters. `NewsletterKey::derive()` builds them from the value of `secret` at run time. Bounces of messages sent
  before the update no longer pass the VERP check, and a forgotten address that bounced or complained before it may
  subscribe again; a site whose `secret` was a literal value keeps its keys.
- The Flex recipe wrote into `.env` an example value of `NEWSLETTER_SECRET`: a site that kept it signed its links, its
  VERP tags and its suppression hashes with a key known to everyone. The recipe writes the variable empty, with a
  comment on how to fill it, and `NewsletterKey::check()`, which `SignedLinks` calls, refuses a key that begins with
  `change-me` or `changeme`, as it refuses one shorter than 16 bytes.
- The limiter of the subscriptions keyed its counts by the HMAC of the address, of the client and of the subscriber
  under the secret itself, `%kernel.secret%` by default, the same hash other bundles kept for the same address.
  `SubscriptionRateLimiter` derives its key by HKDF-SHA256 under `phil_newsletter.subscription_limiter`
  (`SubscriptionRateLimiter::USAGE`). The counts start again at the update.

## 0.3.0-alpha - 2026-11-20

The public subscription form is limited by default, so that a post accepted before may
be answered `429`, and a confirmation of a double opt-in goes to the same subscriber once in five minutes at most;
`subscription.rate_limit: false` turns the limits off.

### Added

- `subscription.rate_limit`, on by default: `per_ip` (`limit` 10, `interval` 1 hour), `per_address` (`limit` 5,
  `interval` 1 hour, on each site) and `resend_delay` (5 minutes), counted by Symfony's Rate Limiter in the pool of
  `rate_limiter_storage`, under `lock.factory` when it is defined, with `Infrastructure\RateLimiter\SubscriptionRateLimiter`
  and the service `phil_newsletter.subscription_limiter`. A subscription refused by a count answers `429` with the form
  and `subscribe.error.too_many`, in English and in French. An interval or a delay that is not a positive duration is
  refused when the container is built.
- `Application\Contract\ConfirmationThrottle`, the delay before another confirmation goes to the same subscriber, which
  `Subscriptions` takes as its last argument, and `SubscribeOutcome::ConfirmationDelayed`: a double opt-in whose
  confirmation was sent within the delay keeps its place, pending, and sends and announces nothing.

### Changed

- `SubscriptionController` takes the `SubscriptionRateLimiter` as its last argument.
- `phil/standard-webhooks-bundle` 0.2 is accepted beside 0.1 in `require-dev`.

### Security

- The public subscription form had neither a limit nor a delay per address: each post of a double opt-in sent a new
  confirmation to the same address, so that anyone could flood an address that never asked for it and spend the
  sender's quota. The counts and the answers are the same whether the address is subscribed or not.

## 0.2.0-alpha - 2026-11-18

Identifiers, sites, keys, address keys and hashes compare byte by byte on MySQL and
MariaDB. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01).

### Added

- `NewsletterSchema::BINARY_COLUMNS`, the columns that compare byte by byte on MySQL and MariaDB.

### Changed

- `NewsletterSchema::configure()` takes the platform of the connection as its second argument, and the schema listener
  gives it: on MySQL and MariaDB, the columns of `NewsletterSchema::BINARY_COLUMNS` — identifiers, sites, list and
  template keys, `email_key`, `external_id` and the hashes — take the `utf8mb4` character set and the `utf8mb4_bin`
  collation. PostgreSQL and SQLite keep their default, which compares bytes already.
- It accepts `phil/markup` 0.3 beside 0.2.

### Fixed

- Under the default collation of MySQL and MariaDB, which folds accents, the address `müller@example.com` was refused
  as already subscribed once `muller@example.com` was, and read as that subscriber; the lists, templates and
  subscribers of the site `Acme` were those of `acme`.

## 0.1.0-alpha - 2026-11-15

### Added

- `PhilNewsletterBundle` and its configuration `phil_newsletter`: the key of the signed links, the connection, the
  site and each site's base address, the sender profiles, the clicks, the bounces, the audience webhooks, the role of
  the preview.
- The domain: `MailingList`, `Subscriber`, `Membership`, `Campaign`, `Delivery`, `Template`, `Site`, `SendWindow`, their
  enums, and the repository ports under `Domain\Contract`.
- `Subscriptions`: subscribing with addresses validated by `phil/email-address`, the double opt-in, confirming,
  joining, leaving one list or all with an anonymous reason, pausing, resuming, forgetting, each announced by
  `AudienceChanged`; the request that subscribes never waits on the DNS.
- `SignedLinks`: the confirm, unsubscribe, preferences and click links, signed with HMAC-SHA256, checked in constant
  time, bounded and with an expiry.
- `ContentRenderer`, `SandboxedTemplates`, `RangeRefusal` and `LinkRewriter`: Markdown through `phil/markup`, the house
  layout, templates of administrators and members rendered in `Twig\Sandbox\Sandbox` with a strict policy, the range
  operator refused and the output bounded.
- `Campaigns`, `SendCampaignHandler`, `SendDeliveryHandler`, `SendConfirmationHandler`, `DispatchDueCampaignsHandler`
  and `NewsletterSchedule`: campaigns sent now or at their time, one delivery per recipient, the checks at sending,
  send windows and pace through Messenger delays; with `check_mail_domain`, the confirmation handler asks the DNS
  whether the address's domain receives mail, and a domain without MX, A nor AAAA record, or with a null MX, gets no
  confirmation, its subscription `refused` and a notice logged with identifiers only.
- `SenderProfile`, `SenderProfiles`, `MessageComposer` and `RateLimiterSendThrottle`: one transport per profile through
  `X-Transport`, RFC 8058 one-click unsubscription, `List-Id`, VERP return paths, Mailer metadata, pace per recipient
  domain and daily ceilings on Symfony's rate limiter.
- `ClickTracker`: links redirected only to the addresses their campaign holds, clicks in a total or per recipient,
  machines left out by method, prefetch headers and time.
- `BounceHandler`, `FetchBouncesHandler`, `ImapClient`, `ImapBounceMailbox` and `MailerEventConsumer`: bounces from an
  IMAP mailbox read by `phil/bounce-parser` over implicit TLS on port 993 only, as RFC 8314 recommends, and from
  providers' webhooks, soft bounces to a threshold, suppression.
- `SubscriptionController`, `ClickController`, `PreviewController`, the routes, the pages and their English and French
  texts, and the Stimulus controller of the Markdown editor.
- The triggers `newsletter.subscribed`, `newsletter.confirmed`, `newsletter.unsubscribed`, `newsletter.paused`,
  `newsletter.resumed` and `newsletter.link_clicked`, and the actions `newsletter.send`, `newsletter.subscribe` and
  `newsletter.unsubscribe`, for `phil/automations`.
- `NewsletterPrivacy` for `phil/privacy-bundle`, and the audience webhooks through `phil/standard-webhooks-bundle`.
- The Doctrine DBAL repositories, `NewsletterSchema` and `NewsletterSchemaListener`, tested on MySQL 8.4 and
  PostgreSQL 17; a fuzz target for the signed links; `lint:container` run on an application with the bundle.
- The Flex recipe in `recipe/0.1`: the bundle registered, its configuration with one site and one sender profile, its
  routes under `/newsletter`, and `NEWSLETTER_SECRET` in `.env`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
