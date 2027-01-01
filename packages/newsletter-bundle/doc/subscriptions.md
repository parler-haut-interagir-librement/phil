# Subscriptions

## Lists and subscribers

A `MailingList` belongs to a site and has a key, used in the subscription form's address, a name, whether it asks for
a double opt-in, and its sender profile. A `Subscriber` is a person on one site: their address, the identifier the
application knows them by when it gives one — the external id —, and where they stand. Their place on each list is a
`Membership`.

| `SubscriberStatus` | Means |
|---|---|
| `pending` | Waits for the confirmation of a double opt-in |
| `active` | Receives what their lists send |
| `paused` | Receives nothing until the pause ends, then receives again without asking |
| `unsubscribed` | Left every list |
| `bounced` | The address no longer receives mail: never mailed again |
| `complained` | Reported a message as spam: never mailed again |

```php
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;

$consent = new ConsentEvidence(ConsentSource::Application, $textShown);

$outcome = $subscriptions->subscribe($list, 'ada@example.com', $consent, externalId: $user->getId(), addressVerified: true);
$subscriptions->confirm($subscriberId, $list->id);
$subscriptions->join($subscriberId, $otherList, $consent);
$subscriptions->leave($subscriberId, $list->id, UnsubscribeReason::TooFrequent);
$subscriptions->pause($subscriberId, new DateTimeImmutable('+4 weeks'));
$subscriptions->resume($subscriberId);
```

`subscribe()` and `join()` ask for [the proof of the consent](#the-proof-of-consent) first. `subscribe()` then validates
the address with `phil/email-address` — its syntax, its top-level domain and disposable domains — and throws
`SubscriptionRefused` with the problems and a suggestion for a typo. It never asks the DNS: the request that subscribes
does not wait on a resolver. An address that bounced or complained is subscribed to nothing and sent nothing. A list
with a double opt-in keeps the subscription pending and sends the confirmation through Messenger; its signed link
works seven days, `confirmation.link_lifetime`. That holds for an active or paused subscriber too, since anyone can type their address on the form:
they keep their other lists while the new one waits, and a list never confirmed does not keep subscribed someone who
leaves the others. `join()` sends no confirmation: call it for a subscriber the application knows and whose consent it
has, as the preference center does. The subscription keeps when the confirmation left: a message Messenger delivers
again sends nothing more, and subscribing again starts a new confirmation. Each change is saved, then announced by an
`AudienceChanged` event.

**A subscription nobody confirms expires.** Still waiting 30 days after it was asked for, or refused because its domain
receives no mail, it is deleted, with the address when the person confirmed no other list. The proof keeps the request
and its end, under a keyed hash. `confirmation.expire_after` sets the delay, never shorter
than the link works, and `null` keeps them all. The schedule
`newsletter` does it every hour; without the Scheduler, run `phil:newsletter:purge` each day.

**A subscription the person left is kept until you say for how long.** With `retention.ended`, `'30 days'` for instance,
the same schedule and command delete it that long after they left the list, and forget the person once they have no
other subscription: their address, the messages sent to them and their clicks. What must outlive it is kept apart,
under a keyed hash: [the proof of the consent](#the-proof-of-consent) with its withdrawal, and the suppression of an
address that bounced or complained. An automation undone later than that no longer finds the person.

## Subscribers who go silent

An address nobody reads any more ends up as a spam trap. The bundle can ask, once, whoever has done nothing for a long
time, then stop:

```yaml
phil_newsletter:
    inactivity:
        ask_after: '18 months'
        stop_after: '30 days'
```

It is off by default. Turned on, the schedule `newsletter`, or the command `phil:newsletter:purge`, queues the message
"Do you want to stay?" for each subscriber who may receive and has an active list. The message names their lists, holds
a link to a page with a button, and says when everything stops without an answer. That delay runs from the moment the
message left: nobody is unsubscribed without it. Each list then ends with a proof whose provenance is `inactivity`, an
`AudienceChanged` event, and `retention.ended` if you set it.

What counts as an action is what the person does themselves: confirming, joining or leaving a list, pausing, coming
back, saving their preferences or answering the message. Saying they stay is an express consent, kept as proof for each
list under the provenance `renewal`.

What does not count: **a click**, since most people read without leaving a trace and the clicks would measure the
tracking of your campaigns; opening a page without using its button, since mail scanners do it; what an automation does;
a subscription asked for and not confirmed, since anyone can type an address. When the application sees something the
bundle does not, such as a reply, it says so:

```php
$subscriptions->recordAction($subscriberId);
```

The message goes out with the sender profile of the person's first list, in its window and at its pace, so that turning
it on with an old list spreads the messages over days. One that could not leave within 30 days is queued again. For the
subscribers kept before version 0.11, whose last action is not known, the date of their latest subscription stands for
it.

A site writes its own message in a template with the key `stay_subscribed`, rendered in the sandbox with `list_name`,
the lists separated by commas, `stay_url`, `stop_on`, a date such as `2027-02-01`, `preferences_url`, `unsubscribe_url`,
`site` and `sender`.

## The identifier of the application

`externalId` ties a subscriber to a person of the application: their access and erasure requests, the triggers of the
automations and the webhooks go by it. Anyone can type someone else's address, so it is tied only once the address is
known to be that person's:

- with `addressVerified: true`, at once, even when the subscriber is already there without an identifier: pass it only
  for an address the application confirmed itself, such as the one of the account signed in;
- without it, on a list with a double opt-in, when the link of the confirmation is used; until then, the events carry no
  external id. When two requests wait for the same list with different identifiers, or one
  without any, nothing tells which one the person answers: none is tied. Leaving forgets the one that waits;
- without it, on a list without a double opt-in, never.

An identifier already tied is never replaced. One limit remains: a person who confirms a request they did not make, for
a list they do want, ties their address to whoever made it. An application that has verified addresses avoids it by
subscribing with those only.

## The limits of the form

The public subscription form is limited by default: each post may send a confirmation to an address whose owner never
asked for it, and spends the quota and the reputation of the sender. `subscription.rate_limit` counts, with Symfony's
Rate Limiter, in the pool of `rate_limiter_storage`, under `lock.factory` when the application defines one:

| Count | Default | Refused |
|---|---|---|
| Per client address, or IPv6 /64 network | 10 an hour, sliding window | `429`, `Too many attempts: please try again later.` |
| Per address typed, on each site, subscribed or not | 5 an hour, sliding window | `429`, the same page |
| The confirmation of a double opt-in, per subscriber and list | one every 5 minutes, token bucket | No confirmation is sent; the page thanks as it always does |

The address typed is trimmed and lowercased, so that its spellings share their count, and it is counted whether it is
subscribed or not: the answers tell nobody who is on a list. A refusal by the client's count spends nothing of the
address's. The keys of the counts are keyed hashes, under a key derived from the secret by HKDF-SHA256 under
`phil_newsletter.subscription_limiter`: the store holds no address, IP address or email
address. A subscription refused by the delay keeps its place, pending, and announces nothing; `subscribe()` answers
`SubscribeOutcome::ConfirmationDelayed`. A person who subscribes again after the delay gets a new confirmation.

```yaml
phil_newsletter:
    subscription:
        rate_limit:
            per_ip: { limit: 20, interval: '30 minutes' }
            per_address: { limit: 3, interval: '1 day' }
            resend_delay: '15 minutes'
```

`rate_limit: false` turns the three off, for an application that limits the form before the bundle, such as at its
reverse proxy. The client address is read by `Request::getClientIp()`: behind a proxy, set `framework.trusted_proxies`,
or every client counts as the proxy. Point `rate_limiter_storage` at a pool every web server shares, such as Redis: a
pool of each server's own counts each server apart. Intervals and the delay take the format of the Rate Limiter
component, such as `15 minutes`; one that is not a positive duration is refused when the container is built.

## The domain check in the worker

With `check_mail_domain: true`, the default, the worker that handles `SendConfirmation` asks the DNS whether the
address's domain receives mail before it sends the confirmation:

| What the DNS says | What happens |
|---|---|
| MX records, or an A or AAAA record | The confirmation is sent. |
| No MX, A nor AAAA record, or a null MX (RFC 7505) | No confirmation; the subscription to the list becomes `refused`, and a notice is logged. |
| The lookup fails or times out | The confirmation is sent: a failure says nothing of the domain. |

The notice names the subscriber and the list by their identifiers and the answer of the DNS (`no_record` or
`null_mx`), never the address, as every message and log line of the bundle does. A refused subscription is not
announced. Subscribing again starts a new confirmation, and a new check: a domain whose mail servers were missing for a
while is accepted once they answer. An address at an IP literal is not checked. Someone who confirms, or leaves, while
the DNS is asked keeps what they chose.

A transport that refuses the confirmation throws `MailNotSent`, for Messenger to retry: it names neither the address nor
what the server answered.

The message itself carries the identifiers of the subscriber and the list only; what the worker needs is read from the
store when it handles it.

## The pages

| Page | What it does |
|---|---|
| Subscription | A form with the address, a CSRF token and a hidden field robots fill in, under [the limits of the form](#the-limits-of-the-form). It gives the same answer whatever became of the address, so that nobody learns from it who is subscribed. Above the button, the text of the consent says who asks for it, for what, and how to withdraw it. |
| Confirmation | A button that confirms; following the link alone confirms nothing, since mail scanners follow links. |
| Unsubscription | A choice between the list of the message and every list, and an optional reason. |
| Staying | The lists an inactive subscriber has, and a button that says they stay; opening the page alone answers nothing. See [Subscribers who go silent](#subscribers-who-go-silent). |
| Preference center | The site's lists to tick, a pause of one, four or twelve weeks, coming back, leaving everything. |

The pages are Twig templates under `@PhilNewsletter/pages/`, extending `@PhilNewsletter/pages/layout.html.twig`;
override that layout in `templates/bundles/PhilNewsletterBundle/pages/layout.html.twig` to wear the site's. Their
texts are in the translation domain `phil_newsletter`, in English and French. A link that is not the newsletter's, or
expired, gets a `404`. The pages are never cached, never indexed and send no referrer.

## The proof of consent

CASL (s. 13) puts the proof of consent on the sender. Each change leaves a row of it, which nothing changes afterwards,
in the table `phil_newsletter_consent`:

| Element | What is kept |
|---|---|
| What | `requested` while a double opt-in waits, `given` or `withdrawn` |
| List | Its name at that time, since version 0.11 |
| Provenance | `form`, `confirmation`, `preferences`, `unsubscribe`, `automation`, `application`, `erasure`, `expiry` for a request nobody confirmed, `renewal` when an inactive subscriber stays, or `inactivity` when they did not answer |
| Text | What the page showed, in the visitor's language, with the identity of the sender |
| Reason | Why the consent is implied, where no text was shown |
| Version | The `consent.form_version` of the time |
| Date | The instant of the change |

Each page sends back the fingerprint of the text it showed, in the hidden field `consent`. When a list was renamed, or
the sender, the language or the form version changed, while the page was open, it answers `422`, keeps nothing and shows
the new text. **A template of your own must keep that field**, `fingerprint` in its context: without it, the subscription
form is refused, and so are the lists added from the preferences. Leaving a list never depends on it. A confirmation
page without it still confirms, with its title as the only text of the proof.

The address is kept there as a keyed hash, never in clear: the history of an address one knows is found, the addresses
are not.

```php
use Phil\NewsletterBundle\Application\Consents;

foreach ($consents->history($site, 'ada@example.com') as $record) {
    $record->act;                       // ConsentAct::Given
    $record->evidence->source;          // ConsentSource::Form
    $record->evidence->wording;         // "By subscribing, you agree…"
    $record->evidence->formVersion;     // 2026-12
    $record->evidence->implied;         // ImpliedConsent, or null
    $record->at;
    $record->listName;                  // the name of the list at that time, or null
}
```

An application that subscribes from a form of its own says what the person agreed to:

```php
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;

$subscriptions->subscribe($list, $email, new ConsentEvidence(ConsentSource::Application, $textShown, 'signup-3'));
```

A person who was shown no text may have consented implicitly. The application then names the reason, one of those of
CASL (s. 10(9)):

```php
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;

$subscriptions->subscribe($list, $email, new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::BusinessRelationship));
```

| `ImpliedConsent` | When |
|---|---|
| `BusinessRelationship` | A purchase or a contract in the last two years, an inquiry in the last six months |
| `NonBusinessRelationship` | A donation, volunteer work or a membership in the last two years |
| `PublishedAddress` | The person published the address conspicuously, without refusing messages, and these concern their role |
| `DisclosedAddress` | The person gave the address to the sender, without refusing messages, and these concern their role |

Neither a text nor a reason: `subscribe()` and `join()` throw `InvalidNewsletterValue` and keep nothing. Both at once are
refused too. Only an automation, whose source is `ConsentSource::Automation`, joins a list with its provenance alone.

**An implied consent expires**: two years after the purchase, the donation or the end of the membership, six months
after the inquiry. The bundle does not know these dates and withdraws nothing by itself: the application calls `leave()`
in time, or asks for an express consent before.

The proof outlives the erasure of the subscriber, which adds a withdrawal to it, for as long as a claim may be made. The
command `phil:newsletter:purge-consents`, to schedule each day, deletes the histories whose consent was withdrawn more
than `consent.proof_years` years ago; that of a consent in force stays. A new `secret` finds the histories
written before it through `previous_secrets` only: see
[Changing the secret](configuration.md#changing-the-secret).

## One-click unsubscription

Every message of a campaign carries `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, as RFC
8058 asks: a mail client's unsubscribe button sends a `POST` with `List-Unsubscribe=One-Click` to the signed link,
which removes the subscriber from the list of the message and answers `200` with an empty body. The link does not
expire. A subscriber left with no list is unsubscribed.

## Reasons to leave

A subscriber who leaves may say why: too many messages, not relevant, never signed up, another reason. The reason is
counted per site, list and day, with nothing that names who gave it.

```php
$engagement->unsubscribeReasons($site, new DateTimeImmutable('-30 days'));   // ['too_frequent' => 12, ...]
```

## Sites

A standalone site has one site, `default`, or the one `site` names. An application that serves several replaces the
`CurrentSite` service with one that reads the request's site; lists, subscribers and campaigns are then kept apart by
site, and a template without a site is shared by all of them. The same address on two sites is two subscribers.

Each site needs its base address, `sites.<key>.base_url`, `default` included: the links of its messages carry signed
tokens, and a worker has no request to take a host from. Rather than write the host of the router, which may be
another site's, the bundle throws `SiteWithoutBaseUrl`, which names the option to set, when the address is missing or
blank:

| When | What is refused |
|---|---|
| A list is saved by the bundle's `MailingListRepository` | The list |
| Someone subscribes to a list saved before | The subscription; nothing is kept of it |
| A campaign is sent or scheduled | The campaign, which stays as it was |
| A campaign scheduled before comes due | It stays scheduled, with an error in the log every minute; the others start |
| A worker handles a message queued before | The message, which Messenger does not retry; its delivery stays queued |

Once the address is set, restart the workers. The messages refused are in Messenger's failure transport, when the
application has one: `messenger:failed:retry` sends them. Without one, pause then resume the send run of the campaign,
which queues again what it still holds.
