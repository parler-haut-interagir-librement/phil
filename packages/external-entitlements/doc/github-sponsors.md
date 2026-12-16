# GitHub Sponsors

The adapter reads the `sponsorship` webhook and GitHub's GraphQL API. The member is the sponsor's numeric id, a user's
or an organization's, and the level the node id of the tier.

## A sponsorship webhook

`GitHubSponsorship` reads the payload of a `sponsorship` event.

| `action` | Read as |
|---|---|
| `created`, `edited`, `tier_changed` | `Active`, with the tier as level and no known end |
| `pending_cancellation` | `Cancelled`, the paid period ending at `effective_date` |
| `cancelled` | `Cancelled`, with no known end |
| `pending_tier_change`, any other | No change: null |

GitHub renews a monthly sponsorship until it is cancelled, so an active one holds with no end. A cancellation is
announced for the next billing date: the features hold until then, and the cancellation itself, when it comes, changes
nothing more. A downgrade announced for the next billing date changes nothing until GitHub sends `tier_changed`; an
upgrade comes as `tier_changed` at once. A sponsorship of a one-time tier, `is_one_time`, is a payment, not a
membership: null.

## The webhook

GitHub signs the raw body with the webhook's secret, HMAC-SHA256 in hexadecimal after `sha256=`, in
`x-hub-signature-256`, and names the event in `X-GitHub-Event`. `GitHubSponsorsWebhook` compares the signature in
constant time before reading the body; an event other than `sponsorship`, such as `ping`, is ignored once signed.

```php
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsorsWebhook;

$membership = new GitHubSponsorsWebhook($webhookSecret)->receive(
    $request->getContent(),
    $request->headers->get(GitHubSponsorsWebhook::EVENT_HEADER),
    $request->headers->get(GitHubSponsorsWebhook::SIGNATURE_HEADER),
);
```

Add the webhook from the sponsors dashboard of the account sponsored, with a secret and the content type
`application/json`.

## The sponsors listing

`GitHubSponsors` reads every active sponsorship of a user or an organization through
`sponsorshipsAsMaintainer`, private ones included, pages of 100, and leaves the one-time sponsorships out. Each
sponsor is active with no known end; a sponsor who is no longer listed is ended by `Ledger::reconcile()`.

```php
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsors;

$changes = $ledger->reconcile('github-sponsors', new GitHubSponsors($httpClient, $token, 'ph-il')->members(), $now);
```

The token is the maintainer's, or an organization owner's, so that private sponsorships are listed. The listing does
not follow redirects, waits 10 seconds by default, stops after 1000 pages, and is unavailable when GitHub answers with
errors or knows no such login.

A rereading lists a sponsor whose cancellation is announced as active, which removes the end the announcement gave:
the entitlements then end when the cancellation comes, or at the rereading that no longer lists them.
