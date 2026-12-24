# Network

Several sites of a network can share one notification centre: a site takes the notifications another one sends into
its own centre, under the sender's origin. This bundle receives them; how they are sent — by each site, or by a
central platform — is the application's.

## Receiving

With phil/standard-webhooks-bundle configured with the senders' verification keys, and `remote.enabled`, each origin
taken with the keys its deliveries are signed with, `whpk_` or `whsec_`, the same as under
`phil_standard_webhooks.verification_keys`:

```yaml
phil_notifications:
    remote:
        enabled: true
        origins:
            events: ['%env(EVENTS_WEBHOOK_PUBLIC_KEY)%']
            shop: ['%env(SHOP_WEBHOOK_PUBLIC_KEY)%', '%env(SHOP_WEBHOOK_NEXT_PUBLIC_KEY)%']
```

The bundle accepts a delivery signed by the key of any sender; this one takes it only when a key of the origin it
names signed it, so that a site of the network cannot speak for another. Give each sender a key of its own: with one
secret shared by all, every one of them can sign as any other. The list of names of 0.6, `origins: [events, shop]`, is
refused at build time.

The endpoint takes a Standard Webhooks delivery of type `notification.created`, its signature verified before the
controller runs:

```json
{
    "type": "notification.created",
    "timestamp": "2026-11-08T12:00:00Z",
    "data": {
        "origin": "events",
        "notification": "comment.replied",
        "recipients": ["42"],
        "subject": {"type": "comment", "id": "981"},
        "data": {"event": 7},
        "actor": "17"
    }
}
```

| Delivery | Answer |
|---|---|
| Unsigned, stale, signed by no trusted key | `400` or `401`, by phil/standard-webhooks-bundle |
| A body that is no envelope | `400` |
| Another type, a payload of the wrong shape, an origin not in `origins` or that no key of its own signed, a type this site does not declare | `422`, which the sender does not retry |
| Already processed — with the bundle's processed ids | `204`, not delivered again |
| Taken | `204` |

The bundle's processed ids are those of phil/standard-webhooks-bundle, claimed for each origin apart. The id and what
the receiver writes on the same connection are one transaction: when this site fails to take a delivery in, or does not
declare its type yet, the id is given back and the sender's next attempt is delivered. With a
`ProcessedWebhookRepository` of the application's, the id is claimed first and stays claimed.

Route `SendNotification` to an asynchronous transport ([Sending](sending.md#messenger)). Delivered within the request, a
failure takes back the lines of the centre written on the same connection, but neither the emails already sent nor the
keys of `delivery.dedupe` kept in a cache: the next attempt takes those for duplicates.

The recipients are identifiers this site knows: the network shares its members' identifiers. The type must be declared
on this site too, with the channels this site gives it.

## The port

`RemoteNotificationReceiver::receive(RemoteNotification $notification)` takes in a verified notification.
`ForwardingRemoteReceiver` delivers it through `Notifications::send()` with its origin; an application names its own
under `remote.receiver` to map identifiers or types between sites.
