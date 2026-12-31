# Bounces

A bounce changes the subscriber it is about:

| Bounce | Effect |
|---|---|
| Hard: no such mailbox, domain gone | The address is suppressed: `bounced`, never mailed again |
| Soft: mailbox full, server busy, message refused for its content or its sender's reputation | Counted, once for each message; at `bounces.soft_threshold`, three by default, the address is suppressed; a message the transport accepts resets the count |
| Complaint: an abuse report | The address is suppressed: `complained` |
| A request to leave | The subscriber is unsubscribed |
| An automatic reply, anything else | Nothing |

A message of the bounce mailbox changes a subscriber only when it names a delivery under a signed VERP tag (see below);
a provider's event, posted to a signed webhook, finds its delivery or its subscriber as the last section says.

A server that refuses a message for now is asked again, and each refusal may give a notice: the notices of one message
count once, and so does a report of the mailbox read twice. When a provider's event names no delivery, the provider's
own identifier of the message tells them apart. The notices counted are kept in `phil_newsletter_soft_bounce` until the
subscriber is forgotten.

The bundle knows that the transport accepted a message, not that it was delivered: most providers accept it, then report
its failure minutes or hours later. A mailbox that is full for months may therefore never reach the threshold.

A suppressed address is kept in `phil_newsletter_suppression` as an HMAC of the site and the address under the
bundle's key: it survives the erasure of the subscriber without keeping the address. Each change is announced by an
`AudienceChanged` event, `bounced` or `complained`.

It is kept with its first cause, a `SuppressionReason` that `SuppressionRepository::reason()` reads, to answer the
person who no longer gets anything:

| `SuppressionReason` | Cause |
|---|---|
| `bounced` | The address refused a message for good |
| `provider_bounced` | The provider kept the message: the address is on its own suppression list, from an earlier failure. Remove it there too before you write to it again |
| `soft_bounces` | The address reached `bounces.soft_threshold` |
| `complained` | The person reported a message as spam |

## The bounce mailbox

With `bounces.imap`, the schedule `newsletter` reads the mailbox every five minutes, and
`phil:newsletter:fetch-bounces` reads it at once. The bundle's IMAP client logs in over implicit TLS, the certificate
checked, reads each unread message without marking it, hands it to `phil/bounce-parser` — delivery status
notifications, abuse reports, bounces written as text, automatic replies —, then marks it read, or deleted with
`delete: true`. A message left for review is marked read and `\Flagged`, never deleted, for an operator to find in the
folder. Every line and every message read is bounded.

With `delete: true`, only the messages this reading handled are erased, by `UID EXPUNGE`, on a server that announces
`UIDPLUS` or `IMAP4rev2`, as nearly all do. Another server only knows how to erase every message marked deleted in the
folder, those another mail client marked included: **give the bounces a folder of their own**. A reading cut short
leaves the messages it handled marked `\Deleted`; they are read, so no later reading handles them again, nor erases
them.

The client speaks implicit TLS only, on port 993 by default, as RFC 8314 recommends: the connection is encrypted from
its first byte, and nothing is ever sent in clear. It does not speak STARTTLS on port 143, which an attacker on the path
can strip when a client does not demand it; every large mail provider offers port 993. A mailbox that offers only
STARTTLS is read by a `BounceMailbox` of the application's (see [Extension points](extension-points.md)).

With `bounces.verp`, each message's return path is `bounces+<delivery>.<signature>@example.com`: the bounce names its
delivery, signed under the bundle's key so that nobody can bounce another subscriber, and the subscriber is found even
when the report names another address. The tag is read from the address the report came to, else from the return path
of the message an abuse report returns.

Anyone can mail the bounce mailbox, and the address a report names is written by whoever sends it: a report that names
no delivery under a valid signed tag — without `bounces.verp`, every report — changes nothing. `BounceHandler` answers
`BounceOutcome::Review` and the message is set aside for an operator, as are the reports `phil/bounce-parser` leaves to
review, such as an abuse report its `ReportAuthenticator` does not vouch for. A message the parser does not recognise —
spam sent to the bounce address, a reply written by a person — is ignored: marked read, or deleted with `delete: true`,
like a handled report. Turn `bounces.verp` on with `bounces.imap`: the bundle accepts the mailbox without it, and
`phil:newsletter:fetch-bounces` then warns that its reports change no subscriber.

A server that delivers a message to one recipient and refuses it to another says both in one report. When the results
of a report differ, only what it says of the subscriber of the delivery counts, by its final or its original recipient:
delivered, nothing changes; delayed or refused, that result applies. A report that does not name the subscriber, names
them with two results, or was decided by a rule of `phil/bounce-parser`, which reads the whole message, is left for
review.

## Providers' webhooks

A provider that posts its events — through Symfony's Webhook component and the provider's Mailer bridge — reaches
`MailerEventConsumer` when `bounces.remote_event_consumers` names the provider's webhook route:

```yaml
framework:
    webhook:
        routing:
            mail_provider:
                service: mailer.webhook.request_parser.<provider>
                secret: '%env(MAIL_PROVIDER_WEBHOOK_SECRET)%'

phil_newsletter:
    bounces:
        remote_event_consumers: [mail_provider]
```

Each sender profile goes out through its own transport, often through its own provider account, which posts to its own
webhook route with its own secret. The list names each of them, and the one consumer receives the events of all:

```yaml
framework:
    webhook:
        routing:
            news_provider:
                service: mailer.webhook.request_parser.<provider>
                secret: '%env(NEWS_WEBHOOK_SECRET)%'
            alerts_provider:
                service: mailer.webhook.request_parser.<other_provider>
                secret: '%env(ALERTS_WEBHOOK_SECRET)%'

phil_newsletter:
    bounces:
        remote_event_consumers: [news_provider, alerts_provider]
```

One name alone is also accepted, as `remote_event_consumers: mail_provider` or `remote_event_consumer: mail_provider`.
The names of several configuration files add up.

| Event | Effect |
|---|---|
| `bounce`, `dropped` | By the type the provider gives, as below |
| `deferred` | Soft bounce |
| `spam` | Complaint |
| `unsubscribe` | A request to leave |

Symfony makes one event of a mailbox that does not exist and of a message refused for its content. The type is read in
the provider's payload, by `ProviderBounce` of `phil/bounce-parser`: what may pass is a soft bounce, a permanent
failure or **a type that is not known** is a hard one, and an automatic reply changes nothing. Whatever the provider
calls it, a status 4.x.x or 5.7.x may pass. Someone the provider holds as unsubscribed — code 606 of Mailgun — is
unsubscribed, and their address is not suppressed: they may subscribe again.

| Bridge | May pass | Permanent | Other |
|---|---|---|---|
| Postmark | `Transient`, `SoftBounce`, `DnsError`, `Blocked`, `SpamNotification`, `VirusNotification`, `DMARCPolicy`, `SMTPApiError`, `TemplateRenderingFailed` | `HardBounce`, `BadEmailAddress`, `ManuallyDeactivated`, `Unknown`, `Unconfirmed` | `Unsubscribe`: unsubscribed; `AutoResponder`, `AddressChange`, `ChallengeVerification`, `Subscribe`, `OpenRelayTest`, `InboundError`: nothing |
| Mailgun | code 625 (list of poor quality); `rejected` | the other codes, and 605 (bounced before) | 606: unsubscribed; 607: complaint |
| SendGrid | type `blocked`; classified `Technical`, `Content`, `Reputation`, `Frequency/Volume`, `Mailbox Unavailable`; dropped for its header, its template, its domain or `Expired` | `Invalid Address`, `Unclassified`; dropped as `Bounced Address` or `Invalid` | `Unsubscribed Address`, `Group Unsubscribe`: unsubscribed; `Spam Reporting Address`: complaint |
| Brevo | `soft_bounce`, `blocked`, `error` | `hard_bounce`, `invalid_email` | `blocked` for an unsubscribed user: unsubscribed |
| Mailjet | `hard_bounce` false; `content`, `spam`, `policy issue`, `system`; `quota exceeded`, `greylisted`, `relay/access denied`, `duplicate in campaign` | the other errors with `hard_bounce` true; `preblocked`, `blacklisted` | `spam reporter`: complaint |
| Resend | `Transient`; a full mailbox, a message too large, refused content; `email.failed` for the quota, the key or the domain of the account | `Permanent`, `Undetermined`, `email.suppressed`, another `email.failed` | |
| Mailchimp | `soft_bounce` | `hard_bounce`, `reject` | |
| MailerSend | `activity.soft_bounced`, `activity.deferred` | `activity.hard_bounced`; `activity.suppressed` for a bounced, blocked or held address, or a reason not known | `activity.suppressed` for an unsubscribed recipient: unsubscribed; for a complaining one: complaint |
| AhaSend | | `message.bounced`, `message.failed`, `message.suppressed` | |
| Azure | `Quarantined`, `FilteredSpam` | `Bounced`, `Suppressed`, `Failed` | |
| Mailomat | `not_accepted` when the account has no email left | `failure_perm`, another `not_accepted` | |
| Mailtrap | `soft bounce`, `suspension` (the account reached its limit); category `spam` or `greylisting` | `bounce`, `reject` | `reject` for an unsubscription: unsubscribed; for spam: complaint |
| Scaleway | | `email_mailbox_not_found`, `email_dropped`, `email_blocklisted` | |
| Sweego | `soft-bounce`, `soft_bounce` | `hard_bounce` | |
| TurboSMTP | | `bounced`, `dropped` | `dropped` for an unsubscribed recipient: unsubscribed; for a complaining one: complaint |

A bridge that Symfony ships without a converter of events, or one of the application's own, gives types that are not
known: its `bounce` and `dropped` events are hard bounces, unless their reason holds a status that may pass.

The delivery is found by the metadata the bundle set on each message, else the subscriber by the address.
