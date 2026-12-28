# Usage

## Mapping levels to features

A `FeatureMap` says, for one source, which features each level grants, and which ones any paying supporter holds
whatever the level. Levels are the platform's ids: Patreon's tier ids, read from the creator's campaign, GitHub's tier
node ids, Open Collective's tier ids, and the level `KofiPayment::level()` makes of a Ko-fi tier name. Sources and
features are keys of lowercase letters, digits, dots, colons, dashes and underscores, starting with a letter.

```php
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\Ledger;

$ledger = new Ledger(
    $store,
    FeatureMap::of('patreon', [
        '10223' => ['early-access'],
        '10224' => ['early-access', 'name-in-credits'],
    ], anyPaid: ['supporters-chat']),
);
```

A ledger takes one map per source. A membership of a source without a map is refused.

## Receiving a webhook

`PatreonWebhook` checks the signature of the raw body before reading it, then returns the membership the event
reports, or null for an event about something else, such as a post. The ledger brings the member's entitlements in
line with it and returns what changed.

```php
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Patreon\PatreonWebhook;

$webhook = new PatreonWebhook($webhookSecret);

try {
    $membership = $webhook->receive(
        $request->getContent(),
        $request->headers->get(PatreonWebhook::EVENT_HEADER),
        $request->headers->get(PatreonWebhook::SIGNATURE_HEADER),
    );
} catch (RejectedWebhook) {
    return new Response('', 403);
}

foreach (null === $membership ? [] : $ledger->apply($membership, $clock->now()) as $change) {
    // $change->kind is Granted, Extended, Shortened or Ended; $change->after is the entitlement saved.
}
```

A body whose signature matches but whose member resource breaks Patreon's API throws `InvalidPayload`, with the place.

`GitHubSponsorsWebhook` is used the same way, and `KofiWebhook` takes the `data` field of the form Ko-fi posts. Open
Collective signs no webhook: reread it instead. Each platform's page says how its documents are read.

## How a membership becomes entitlements

| Status | Features of its levels | Features already held |
|---|---|---|
| `Active` | Held until the next charge, or with no end when it is unknown or already past | Those no longer granted end now |
| `Lapsed`, `Cancelled` | Held until the end of the paid period | Kept until the end of the paid period; those no longer granted keep the end they had |
| `Revoked` | None | End now |
| `None` | None | End now |

When a lapsed or cancelled membership does not say when its paid period ends, an entitlement with an end keeps it, and
one without an end ends now. An end already held is never brought forward by one that says an earlier end: a payment
delivered late, or twice, takes nothing from the period paid since. Only `Revoked`, a refund, ends it. A feature
granted again after it ended starts anew, from now. A level changed at a payment, as on Ko-fi, takes effect with that
payment: the features of the former level keep the end they were paid until, never pushed back by the new period.

Applying the same membership twice changes nothing the second time.

## Rereading a campaign

`Ledger::reconcile()` takes every member of a source. It reads them all before applying any, so a listing that fails
halfway ends nobody's entitlement. A member held in the store and missing from the listing is treated as cancelled with
no known end of payment.

```php
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Patreon\PatreonMembers;

$members = new PatreonMembers($httpClient, $creatorAccessToken, $campaignId);

try {
    $changes = $ledger->reconcile('patreon', $members->members(), $clock->now());
} catch (SourceUnavailable) {
    // Patreon did not answer, answered other than 200, or the pages did not end: try again later.
}
```

The creator's access token needs the `campaigns.members` scope. `GitHubSponsors` and `OpenCollectiveMembers` reread
GitHub Sponsors and Open Collective the same way; Ko-fi has nothing to reread, and its entitlements end with the month
paid. Run the rereading from a scheduled task, for instance
each night and an hour after a webhook could not be processed.

## Checking access

```php
$ledger->has('patreon', $patreonMemberId, 'early-access', $now);
$ledger->features('patreon', $patreonMemberId, $now); // ['early-access', 'supporters-chat']
```

The application links its users to their member ids on each platform, for instance when a user signs in with Patreon
or GitHub; for Ko-fi, the member id is `KofiPayment::memberId()` of the user's email address.
