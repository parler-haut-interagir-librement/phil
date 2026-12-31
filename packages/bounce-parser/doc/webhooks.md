# Webhooks

A mail provider posts its failures to a webhook. The event Symfony's Mailer bridges make of it says that the message
was bounced or dropped, not whether the address is bad: that stays in the payload, in each provider's own words.
`Webhook\ProviderBounce` reads it.

```php
use Phil\BounceParser\Webhook\ProviderBounce;
use Phil\BounceParser\Webhook\ProviderVerdict;

// $event is a Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent, bounced or dropped
$verdict = ProviderBounce::of($event->getPayload(), $event->getReason());

if (ProviderVerdict::Permanent === $verdict) {
    // stop writing to the address
}
```

Call it for a bounced or dropped message only: a deferral, a complaint or an unsubscription has an event of its own.

| `ProviderVerdict` | Meaning |
|---|---|
| `Permanent` | The address will never accept the message, or the provider does not say why it failed |
| `Passing` | A failure that may pass, or that is about the message, its sender or the account |
| `Automatic` | No failure: an automatic reply, a request to subscribe, a test |
| `Complaint` | Not sent: the recipient reported an earlier message as unwanted |
| `Unsubscribe` | Not sent: the recipient unsubscribed; the address itself works |

A permanent failure may also be one of the past: some providers keep their own list of addresses that bounced, and no
longer write to them. `ProviderBounce::wasSuppressed($event->getPayload())` is then true: the message never left, so
the address is to be removed from the list of the provider, not only from yours, before it is written to again.
Postmark (`ManuallyDeactivated`), Mailgun (605), SendGrid (`Bounced Address`), Mailjet (`preblocked`, `blacklisted`),
Mailtrap, Azure, Resend, MailerSend, AhaSend and Scaleway (`email_blocklisted`) say so; for the others it is false.

## What each provider says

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

A permanent failure is read again: when its status code is one of a passing failure, `4.x.x`, or is
[about the message](status-codes.md) — a refusal by policy, `5.7.x`, or a full mailbox, `5.2.2` —, it may pass. Without
an enhanced code, the basic reply code decides, `4xx` against `5xx`. A payload that no provider of the table sends is
permanent, except for such a code.
