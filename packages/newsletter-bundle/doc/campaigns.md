# Campaigns

A `Campaign` is one message to a list, or to a segment of it: a subject, a preheader — the line mail clients show
after the subject —, a body in Markdown, the template that lays it out, the sender profile it goes out with, how its
clicks are counted, and its author. It is edited while it is a draft, approved, scheduled or sent now, and sent once.
Its body holds 262,144 bytes at most (`Campaign::MAX_BODY_BYTES`), since it is laid out again for each recipient; a longer
one is refused with `InvalidNewsletterValue`.

```php
use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Domain\Model\Campaign;

$campaign = new Campaign($id, $site, $list->id, 'November news', $markdown, preheader: 'Three new games', author: $user->getUserIdentifier());
$campaignRepository->save($campaign);

$campaigns->approve($campaign);       // by the signed-in user of the approving role
$campaigns->sendNow($campaign);
$campaigns->schedule($campaign, new DateTimeImmutable('2026-11-20 09:00'));
$campaigns->cancel($campaign);
$campaigns->results($campaign->id);   // deliveries by state, clicks by link
```

## Approval

With `approval.required`, on by default, a campaign is sent once approved: `sendNow()` refuses a campaign that awaits
its approval with `InvalidNewsletterValue`, and a scheduled campaign whose time has come waits, scheduled, until it is
approved, then starts at the next minute of the schedule.

`Campaigns::approve()` records who approved the campaign and when, as a `CampaignApproval`: the user identifier of the
signed-in user, as Symfony's security gives it, and the instant of the clock. It throws `ApprovalRefused` when the user
lacks the role of `approval.role`, `ROLE_NEWSLETTER_APPROVER` by default, or is not signed in. `CampaignApproved` is
dispatched once the approval is saved.

With `approval.four_eyes`, the approver must be someone who neither wrote nor edited the campaign: a campaign without an
author is then never approved. The bundle knows its editors only if the application names them, so give `edit()` the
signed-in user each time:

```php
$campaign->edit($subject, $markdown, $preheader, null, null, null, ClickTracking::Aggregate, editor: $user->getUserIdentifier());
$campaignRepository->save($campaign);
```

An edit without `editor` is not refused, and the rule then lets whoever made it approve it. Without the rule, an editor
may approve what they wrote.

The approval is of the campaign as it stands, laid out as it stands. `Campaign::edit()` withdraws it, so that what goes
out is what was approved; `Campaigns::withdrawApproval()` withdraws it on purpose. When the template the campaign names
was changed, added or removed since, `sendNow()` throws `InvalidNewsletterValue`, and a scheduled campaign waits, with
an error in the log: approve it again. A draft or a scheduled campaign is approved; a campaign being sent, sent or
cancelled is not.

The author, the editors and the approver are user identifiers of the application, at most 191 characters, kept in the
tables of the campaign; they name members of the team, never subscribers. Someone who asks for their data to be erased
from the application may be named there: the bundle does not erase them.

## The body and its layout

The body is Markdown, compiled and purified by `phil/markup` at its `all` level: no script, no event attribute, nothing
a message should not hold. It is then laid out:

- by the house layout, `@PhilNewsletter/email/layout.html.twig`: one column, readable without images, its styles
  inline, the links to the preference center and to unsubscribe at the bottom;
- or by a template the campaign names, written by an administrator or a member, rendered in the sandbox.

A layout reads `subject`, `preheader`, `content` — the body, already purified —, `list_name`, `site`,
`unsubscribe_url`, `preferences_url` and `sender` — its `name`, `mailing_address` and `contact`. See
[The identification of the sender](#the-identification-of-the-sender).

The text part of the message is drawn from its HTML by `TextPart`, which writes the address of every web link between
angle brackets after its words: a reader of the text part still finds the links to unsubscribe, to the preference center
and, in a confirmation, to confirm. The head, the styles and what is hidden, the preheader among them, are left out.
`ContentRenderer` takes another Mime `HtmlToTextConverterInterface` as its last argument; it returns decoded text.

## Templates of administrators and members

A `Template` is a subject and a Twig source, for one site or, without a site, shared by all. It lays out campaigns, is
sent on its own by an automation, or replaces the confirmation of a double opt-in under the key `confirmation`.

It is never rendered by the application's Twig. `SandboxedTemplates` renders it in a `Twig\Sandbox\Sandbox`, on an
environment of its own with nothing registered, under a strict `SecurityPolicy`:

| Allowed | |
|---|---|
| Tags | `apply`, `for`, `if`, `set`, `with` |
| Filters | `abs`, `capitalize`, `date`, `default`, `e`, `escape`, `first`, `join`, `last`, `length`, `lower`, `nl2br`, `number_format`, `replace`, `round`, `slice`, `striptags`, `title`, `trim`, `upper`, `url_encode` |
| Functions, methods, properties | none |

The context holds strings, numbers, lists and the purified body. The range operator `1..1000000` is refused when a
template compiles, so that no template loops more times than its data has items; a source holds at most 64 KiB.
`RenderBudget` bounds what one render spends while it runs, before the output is measured, so that a template exhausts
neither the memory nor the time of a worker — a string doubled twenty times by `set`, a `replace` or a `join` that
multiplies its input, loops nested over long lists:

| Budget of one render | Default | Option |
|---|---|---|
| Each string a concatenation, a filter or an output produces, captured blocks included | 1 MiB | `render_budget.max_value_bytes` |
| All those strings together | 16 MiB | `render_budget.max_total_bytes` |
| Items the loops walk, all loops together | 10,000 | `render_budget.max_loop_items` |
| The output | 1 MiB | — |

`replace` and `join` measure their result before building it, and `number_format` writes at most 100 decimals. A
template past its budget, or that breaks the policy, throws `InvalidNewsletterValue`; `check()` tells an editor before
the template is saved. The compiled templates are kept for the next message, up to 64, and forgotten on `reset()`.

The bundle requires Twig 3.32.1 or later: before 3.31.1, `join`, `first` and `last` could read the public properties of
an object of the context that is not iterable, and an assignment, a test or a spread argument could call `__toString()`
without asking the policy; before 3.32.1, the result of an operator, such as `[object] + []`, could too. A test renders
each of these against an object of the context and checks that nothing of it comes out.

## The Markdown editor

`@PhilNewsletter/editor/markdown.html.twig` is a text area with a toolbar — heading, bold, italic, link, list, quote
— and a preview, by the Stimulus controller `phil--newsletter-bundle--markdown-editor`:

```twig
{{ include('@PhilNewsletter/editor/markdown.html.twig', {name: 'body', value: campaign.body, preview_url: path('phil_newsletter_preview')}) }}
```

The preview posts the text to `phil_newsletter_preview`, which answers the configured role only, and shows the message
laid out in a frame sandboxed without scripts, behind a `Content-Security-Policy: sandbox`. Without JavaScript, the
text area is still the field the form sends.

## Sending

Sending a campaign starts a send run and sends a `SendCampaign` message that names the campaign and the run. Its
handler asks the `SegmentResolver` for the recipients — every subscriber of the list who may receive, read in pages of
500 — and creates one delivery per recipient, under the run, whose id is drawn from the campaign and the subscriber, so
that handling the message again queues nothing twice and no later run of the campaign sends twice to one recipient;
each new delivery gets a `SendDelivery` message. The messages leave by batches of 500 through Messenger's
`BatchDispatcher`: a transport that sends several messages at once — Doctrine, Redis, AMQP, Amazon SQS — makes one
request per batch rather than one per recipient. Once they are all queued, the run keeps how many it holds. The
schedule `newsletter` starts the scheduled campaigns every minute.

Every message of a run takes the template as it was when the run started: changed or removed while the messages leave,
it changes those of the next campaign only.

When the queue refuses or loses the `SendCampaign` message itself, the campaign would stay `sending` with nobody to
send it. The schedule asks for it again after a quarter of an hour, then every quarter of an hour, as long as its
messages are not all queued and its run started less than 24 hours ago. An older one is left alone, since its news may
have grown old: pause its run and resume it to send it, or cancel it.

When the transport refuses a batch, the handler fails and Messenger retries `SendCampaign`. The new attempt finds the
run still queuing and first queues again, through `SendRuns::queuePending()`, every delivery of the run still to send —
those of the refused batch, whose messages never left —, then creates and queues the rest. A delivery queued twice is
sent once: the worker that claims it first sends it. Once Messenger gives up, the schedule asks for the campaign again,
as above. A delivery whose own message was lost stays `queued`, and its run is never completed: pause it, then resume
it, and `SendRuns::resume()` queues again every delivery it holds that is still to send.

Each `SendDelivery` checks the subscriber again: one who left the list, paused, bounced or complained since is
skipped, and so is everyone when the campaign was cancelled. Outside the profile's send window, the message is sent
again with a delay up to the next opening; past the profile's pace for the recipient's domain, or its daily ceiling,
after the wait the rate limiter gives. A transport past the limit of its own rate limiter — see
[The provider's ceiling](configuration.md#the-providers-ceiling) — sends the message again once that limiter allows
it, with no failure counted and the delivery unchanged. A transport failure leaves the delivery to retry, and
`MailNotSent` is thrown for Messenger's retries: it names the message, the class of the failure and its code, never the
words of the server, which often quote the address and would be logged. A paused subscriber whose pause is over receives
again.

Before any of these checks, the worker claims the delivery: it becomes `sending` only while it is still queued or
failed, and only the worker whose claim lands goes on. When two workers are handed the same `SendDelivery` — a message
Messenger delivers again, a duplicate on the transport —, the other leaves it, so that no subscriber gets the message
twice and the run counts it once. Every outcome saves the delivery, which ends the claim: sent, skipped, failed, or
queued again for a later attempt; an exception gives it back as it was. A worker stopped between the claim and the save
leaves the delivery `sending`. After an hour, the schedule closes it as `interrupted`, which counts as skipped, so that
the run ends, and logs a warning with the run and how many: nobody knows whether the message left.
`SendRuns::sendInterrupted($runId)` sends those of a run again, with the same `Message-ID`, when you decide so. Without
the Scheduler, call `Campaigns::closeInterrupted()` yourself.

## Send runs and the circuit breaker

A `SendRun` is one attempt at sending a campaign: its number, from 1, and an id drawn from the campaign and that
number; its state, `running`, `paused`, `completed` or `cancelled`; how many messages it queued; what became of them —
`sent`, `failed` (each attempt the transport refused; a message sent after a retry counts in both), `skipped`,
`bounced` and `complained` —; and when it started, finished queuing, was paused and ended. Each worker adds to these
counts in the store, in one statement, and a state changes only from the state it was read in, so that the workers of
one run lose nothing to each other. Messages carry identifiers only: the delivery, the campaign, the run.

```php
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;

foreach ($sendRuns->ofCampaign($campaign->id) as $run) {
    $run->status;                           // SendRunStatus
    $run->queued;
    $run->count(SendRunCounter::Sent);
    $run->pauseReason;                      // PauseReason, while it is paused
}

$sendRuns->pause($runId);                   // an operator holds it
$sendRuns->resume($runId);                  // an operator sends again what it holds
$sendRuns->cancel($runId);                  // what it had not sent is skipped
```

A run is completed once every message it queued was sent or skipped; `SendRunCompleted` is dispatched.

**The circuit breaker.** After each message counted, the run is read back: once at least `circuit_breaker.minimum`
messages were tried since it started or was last resumed, it is paused when the share of messages sent reported as spam
passes `complaint_rate`, the share that bounced passes `bounce_rate`, or the share of attempts the transport refused
passes `transport_failure_rate` — read in that order, in percent; a transport past the limit of its rate limiter has
refused nothing, and counts in none of them. `SendRunPaused` is dispatched with the
`PauseReason` and the counts it was decided on, `sent`, `failed`, `bounced` and `complained`, for the application to
warn an operator. The bounces and complaints of a delivery come from the bounce
mailbox or the provider's webhook, and each is counted once.

A paused run sends nothing: each of its messages a worker receives is left queued. Nothing resumes it but an operator:
`SendRuns::resume()` queues again what the run holds, queued or failed, by batches of 500, dispatches `SendRunResumed`,
and the breaker counts from there. There is no automatic resumption, no ramp of the pace after it, and no test of a
part of the audience before the rest: an application that wants them builds them on these services. `SendRuns::pause()`
holds a running run for an operator, with the reason `operator`; `cancel()` ends a running or paused run and skips
what it had not sent.

`circuit_breaker: false` turns the breaker off; the runs still count, complete and answer an operator.

A run paused holds its messages while the queue looks empty and well. With `phil/monitoring-bundle` installed, the
health check `newsletter` is `degraded` as long as a run is paused by the breaker or the check before sending, until an
operator resumes or cancels it; a run an operator paused is not reported.

## The check before sending

A receiver that does not trust a sender puts its mail in the spam folder, and each campaign sent so lowers the
reputation of the domain. Before a campaign queues its messages, `SendingCheck` reads:

- **the SPF, DKIM and DMARC** of the domain of `from`, in the DNS, with `phil/mail-auth-check`: an SPF record under its
  ten lookups with the expected includes, a usable key at each DKIM selector, a DMARC record, and a return path that
  aligns with the domain or a DKIM signature to rest on. A profile that names no DKIM selector fails, since large
  mailbox providers require a DKIM signature of bulk mail;
- **the complaints**: of the messages sent by the runs its profile started in the last `complaint_days` days, once
  there are `complaint_minimum`, the share reported as spam, which stays at or under `complaint_rate`, in percent.

A profile that fails is blocked: the run is paused before its first message, its messages are queued and held, and
`SendRunPaused` is dispatched with the reason `authentication` or `complaints`. A DNS lookup that fails blocks it as a
missing record does.

```php
use Phil\MailAuthCheck\Status;
use Phil\NewsletterBundle\Application\Exception\SendingBlocked;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;

$verdict = $sendingCheck->profile('news');  // or campaign($campaign->id)
$verdict->canSend();
$verdict->blockedBy;                        // PauseReason, or null
$verdict->sent;                             // of late, and $verdict->complained

foreach ($verdict->findings as $finding) {
    if (Status::Fail === $finding->status) {
        $finding->message;                  // what to publish, and where
    }
}

try {
    $sendRuns->resume($runId);
} catch (SendingBlocked $blocked) {
    $blocked->verdict;                      // the DNS is not fixed yet
}
```

`SendRuns::resume()` reads the SPF, DKIM and DMARC again and refuses to resume while one fails. It does not read the
complaints again: the operator who resumes the run has judged them, and the circuit breaker watches the rest of the
run. The next campaign of the profile is held in its turn while the share stays over the limit.

A run keeps the profile it starts under, and sends, is checked and is resumed under it to its last message. A list or a
campaign that names another profile changes the runs to come: its past messages and their complaints stay with the
profile that sent them. A paused run is therefore not freed by another profile: fix the one it keeps, in the
configuration or the DNS, then resume it. A profile taken out of the configuration fails the runs that keep it.

The check reads the DNS each time, in the worker that starts the campaign or the request that resumes a run, and keeps
nothing. It holds campaigns only, and a run already sending is not checked again. The DKIM signature itself is not read:
name the selectors the transport really signs with. An application that reads the DNS another way defines its own
`Phil\MailAuthCheck\Contract\TxtResolver`, or its own `Phil\MailAuthCheck\MailAuthCheck` to add checks.

A confirmation of a double opt-in and a template sent on its own always leave. When the SPF, DKIM or DMARC of their
profile fails, the log gets a `warning` with the profile, the codes and what to publish, never the address. The DNS is
read for that once a day at most for each profile, counted in the pool of `rate_limiter_storage`.

`before_sending.authentication: false` leaves the DNS out, for campaigns and for that warning, for a development machine
or a domain checked elsewhere; `before_sending: false` leaves only the [identification of the
sender](#the-identification-of-the-sender), which no option turns off.

## Sender profiles

A profile is who a message comes from and how it goes out: the sender, the reply address, the one Mailer transport it
uses — chosen with the `X-Transport` header; there is no rotation between transports —, its send window, its daily
ceiling and its pace per recipient domain, counted for each domain on its own on Symfony's rate limiter, in a cache
pool the workers share. A list names its profile; a campaign may name another; a template sent on its own goes out
with the default profile.

Each message carries the profile's sender, `List-Unsubscribe` and `List-Unsubscribe-Post`, `List-Id`, `Precedence: bulk`
for a campaign, the delivery's id as Mailer metadata, which a provider's webhook sends back, and, with `bounces.verp`, a
return path that names the delivery. Its `Message-ID` is drawn from the delivery and stays the same when it is sent
again. Some providers write their own instead.

## The identification of the sender

Canada's anti-spam law (CASL, s. 6) asks every commercial message to say who sends it. The `identity` of a profile holds
the three elements: the name, the mailing address and a way to reach the sender, all valid for at least 60 days after
the message. It comes from the configuration, out of the reach of those who write the campaigns.

```yaml
phil_newsletter:
    profiles:
        news:
            from: 'news@example.com'
            identity:
                name: 'Example Inc.'
                mailing_address: '1 Main Street, Montréal QC H2X 1Y4'
                contact: 'hello@example.com'
```

The house layout and the confirmation show it at the bottom of the message. A template of an administrator writes it
where it likes, with `{{ sender.name }}`, `{{ sender.mailing_address }}` and `{{ sender.contact }}`; one that does not
show the three in full gets it at the end of the message.

A profile without `identity` sends nothing:

- the run of a campaign is paused before its first message, with the reason `identification`, and is not resumed while
  the identity is missing;
- the confirmation of a double opt-in and a template sent on its own throw `SenderNotIdentified` in the worker:
  Messenger does not retry them and keeps them in its failure transport, from where they leave once the identity is
  configured;
- the subscription page fails, since a request for consent says who makes it too.

The preview of the editor refuses nothing.

## Upgrading to 0.9

- **The table `phil_newsletter_campaign_editor` and four columns are added too**: `pending_external_id` of
  `phil_newsletter_membership`, `approved_layout` of `phil_newsletter_campaign`, `layout` and `asked_at` of
  `phil_newsletter_send_run`. Run the migration before you deploy: subscriptions and campaigns read and write them.
- **A campaign approved before the upgrade that names a template is approved again**: its approval says nothing of the
  template. One that uses the house layout stays approved.
- **`Subscriptions::subscribe()` links `$externalId` only once the address is confirmed.** An application that knows the
  address to be the person's passes `addressVerified: true`; a list without a double opt-in ignores the identifier
  otherwise. See [The identifier of the application](subscriptions.md#the-identifier-of-the-application).
- **Under `approval.four_eyes`, pass the editor to `Campaign::edit()`**, its last argument: the bundle otherwise ignores
  who changed the campaign. See [Approval](#approval).
- **Code that catches `TransportExceptionInterface` around the handlers catches `MailNotSent`.**
- A repository of the application's own implements the new methods of `SubscriberRepository`, `SendRunRepository` and
  `SuppressionRepository`; `DeliveryRepository::save()` changes a delivery `create()` kept and never inserts one, and
  `Subscriber::delivered()` is gone, `messageAccepted()` replacing it. `suppress()` takes a `SuppressionReason`.
- `SendRuns::current()` returns `null` rather than start a run; `Campaign::start()` and `approve()` take the `Layout`.
- **Every sender profile says who sends.** Give each an `identity`, with its `name`, `mailing_address` and `contact`,
  before you deploy: without it, no campaign, confirmation or template leaves, and the subscription page fails. No
  option turns this rule off.
- **The tables `phil_newsletter_consent` and `phil_newsletter_soft_bounce` are added**, and the column `sender_profile`
  of `phil_newsletter_send_run`. Run the migration before you deploy: subscriptions, departures, bounces and campaigns
  write in them. See [Upgrading from 0.8](storage.md#upgrading-from-08) for the profile of the runs already there. Schedule `phil:newsletter:purge-consents` each day. The subscribers already there have no
  proof: the bundle invents none. See [The proof of consent](subscriptions.md#the-proof-of-consent).
- **`Subscriptions::subscribe()` and `join()` require the proof of the consent**, a `ConsentEvidence` that holds the text
  the person agreed to or the reason their consent is implied; without it, they throw `InvalidNewsletterValue`. It is
  the third argument of both, and `$externalId` becomes the fourth of `subscribe()`: name it, or move it. See
  [The proof of consent](subscriptions.md#the-proof-of-consent).
- A `subscribe.html.twig` the application overrides shows `consent`, the text kept as proof, near the button.
- `Subscriptions` takes the `ConsentRepository` after the `EngagementRepository`; `SubscriptionController`, the
  `SenderProfiles`, the translator and the version of the form before the limiter; `NewsletterPrivacy`, the `Consents`;
  `ContentRenderer::template()`, the `SenderIdentity`. The bundle wires them all; only an application that builds them
  itself changes its calls.

- **The check before sending is on by default.** Name the selectors the provider signs with in
  `profiles.<name>.authentication.dkim_selectors` of each profile, publish SPF and DMARC for its domain, then read
  `SendingCheck::profile()` before the first campaign. Set `before_sending: false` in the environments that send no
  real mail, `dev` and `test`, and to send as before.
- **Each site needs its `base_url`.** A list, a subscription or a campaign of a site that `sites` leaves out is refused
  with `SiteWithoutBaseUrl`; the links of its messages took the host of the router before. Set
  `sites.<key>.base_url` for every site that has a list. See [Sites](subscriptions.md#sites).
- **An active subscriber confirms a list with a double opt-in too.** `Subscriptions::subscribe()` added them at once.
  An application that already has their consent calls `join()`. See
  [Lists and subscribers](subscriptions.md#lists-and-subscribers).
- **The type of a provider's bounce is read.** Only a permanent or unknown failure of a `bounce` or `dropped` event
  suppresses the address. See [Providers' webhooks](bounces.md#providers-webhooks).
- A repository of the application's own implements `SubscriberRepository::countSoftBounce()`, and forgets the notices
  counted in `remove()`; `Subscriber::softBounce()` is gone, the count being the store's.
- `SendRunRepository` declares `totalOfProfile()` and keeps `SendRun::$senderProfile`, `SendRuns` takes the
  `SendingCheck`, the `MailingListRepository` and the `SenderProfiles` as its last, optional arguments, and `SenderProfile` the DKIM selectors, the SPF includes, the return path and the identity as its
  last, optional ones.
- `DbalMailingListRepository`, `Subscriptions` and `Campaigns` take the `NewsletterUrls` as an optional argument, and
  `Campaigns` a logger after it: code that builds them itself passes it to have the refusal.

## Upgrading to 0.3

- **Approval is required by default.** A draft or scheduled campaign of 0.2 is no longer sent, nor started at its
  time, until a user of `approval.role` approves it. Give that role to the people who approve, or set
  `approval.required: false` to send as before.
- **The tables gain a table, columns and an index.** Run the migration [Upgrading from 0.2](storage.md#upgrading-from-02)
  describes before the workers of 0.3 start.
- `Campaigns` takes the `SendRuns` as its sixth argument, then an optional `ApprovalPolicy`, the authorization checker,
  the token storage and the event dispatcher. `SendCampaignHandler` takes the `SendRuns` and whether approval is
  required; `SendDeliveryHandler` and `BounceHandler` take the `SendRuns` as their last, optional argument. The bundle
  wires them all; only an application that builds them itself changes its calls.
- `Campaign::start()` takes whether approval is required, `true` by default; `Campaign::restore()` takes the
  approval as its last, optional argument; the constructors of `Campaign` and `Delivery` take the author and the send
  run as their last, optional arguments.
- `SendCampaign` names the send run as its second, optional argument. A message queued by 0.2, without one, is handled
  under the campaign's run still queuing, or a new one.
- `DeliveryRepository` declares `countOfRun()`, `pendingOfRun()` and `skipPendingOfRun()`, and `SendRunRepository` is
  a new port: a repository of the application's own implements them.
