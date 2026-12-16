# Open Collective

Open Collective signs none of its webhooks, so the adapter does not read them: a webhook body anyone could forge is
no proof of payment. The adapter rereads the collective through Open Collective's GraphQL API v2; an application that
receives a webhook may reread then, rather than trusting its body.

## The contributors listing

`OpenCollectiveMembers` reads the incoming contributions of a collective that are active recurring ones,
`onlyActiveSubscriptions`, pages of 100.

| From a contribution | Read as |
|---|---|
| `fromAccount.id` | The member id |
| `tier.id` | A level; a contribution without a tier holds only the features of any paying supporter |
| `nextChargeDate` | The end of the paid period |
| `frequency` of `ONETIME` | Left out: a payment, not a membership |

An account may fund several tiers: its contributions are read whole first, and give one membership with every level,
paid through the latest next charge. Each membership is `Active`: once its next charge is past, its entitlements stay
open until the next rereading, as with Patreon.

```php
use Phil\ExternalEntitlements\OpenCollective\OpenCollectiveMembers;

$changes = $ledger->reconcile('open-collective', new OpenCollectiveMembers($httpClient, 'my-collective', $token)->members(), $now);
```

Contributions are public, so the personal token is optional; it raises the rate limit and is sent in
`Personal-Token`. The listing does not follow redirects, waits 10 seconds by default, stops after 1000 pages, and is
unavailable when Open Collective answers with errors.
