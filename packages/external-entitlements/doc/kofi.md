# Ko-fi

Ko-fi has no API to list supporters, and its webhook tells only of payments: never of a cancellation, nor of the next
payment. The adapter therefore reads each subscription payment as one month paid, and promises nothing after it.

## A payment

`KofiPayment` reads the JSON document Ko-fi posts in the `data` field of its webhook.

| `type` | Read as |
|---|---|
| `Subscription` | A `Cancelled` membership whose paid period runs one month from `timestamp` |
| `Donation`, `Commission`, `Shop Order`, any other | No membership: null |

A month added to the 31st ends on the last day of a shorter month. The next monthly payment extends the entitlements
by another month; without it, they end on their own. A payment received after its month grants nothing, so an old
body replayed never opens an entitlement without end.

The status is `Cancelled` rather than `Active` on purpose: an active membership whose end is past keeps its
entitlements open, as Patreon does while it retries a charge, which Ko-fi never announces.

## The member

Ko-fi names a supporter only by their email address. The member id is `sha256:` followed by the SHA-256 of the
address, trimmed and in lowercase, so that the store holds no address. The application computes the same id from the
address of its user:

```php
use Phil\ExternalEntitlements\Kofi\KofiPayment;

$memberId = KofiPayment::memberId($user->getEmail());
```

A supporter who pays with another address is another member.

## The level

A Ko-fi tier has only a name. Its level is the name in lowercase, each run of characters other than ASCII letters and
digits turned into a dash, without a dash at either end, 191 characters at most: `Gold Tier` is `gold-tier`.
`KofiPayment::level()` gives the level of a name, to key the feature map. A subscription without a tier, or whose
name holds no letter or digit, has no level and holds only the features of any paying supporter.

## The webhook

Ko-fi signs nothing. It posts a form whose `data` field is the document, with the verification token shown beside the
webhook in its `verification_token` field. `KofiWebhook` compares the token in constant time before reading the
payment, and rejects a missing field, a field that is not a JSON object and a token that does not match.

```php
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Kofi\KofiWebhook;

try {
    $membership = new KofiWebhook($verificationToken)->receive($request->request->get(KofiWebhook::FIELD));
} catch (RejectedWebhook) {
    return new Response('', 403);
}
```

Anyone who saw one body could replay it: receive the webhook over HTTPS only. Ko-fi expects an answer of 200.
