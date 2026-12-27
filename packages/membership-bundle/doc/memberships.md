# Memberships

## Levels and terms

A level is a kind of membership the organization offers, configured under `phil_membership.levels`. Its term says
where each period ends:

| Term | A period from 10 June 2026, of 12 months, ends |
|---|---|
| `anniversary` | 10 June 2027, at the same hour. A month from 31 January ends on 28 or 29 February, never in March. |
| `fixed`, anchor `01-01` | 1 January 2027 at midnight, in the organization's time zone. |
| `fixed`, anchor `09-01` | 1 September 2026 at midnight. |
| `lifetime` | Never. |

What a level opens — its quotas, its products — is read from the configuration when asked, never copied into the
memberships: a product added to a level opens to its current members too.

## Statuses

`Membership::statusAt()` computes the status at any instant from the membership's dates:

| Status | When | In good standing |
|---|---|---|
| `pending` | Before the membership starts. | No |
| `new` | In the first period the member ever held. | Yes |
| `current` | In a later period. | Yes |
| `grace` | Past its end, within the level's grace period. | Yes |
| `expired` | Past its grace period. | No |
| `cancelled` | From its cancellation on. | No |

A member who holds several memberships stands by the best of them, and an attached member stands as the membership
they are attached to: `Standing::statusOf()` and `Standing::isMember()` read both.

The statuses before the current run are not kept: a date before a membership's last new start reads as `expired`.

## Seniority

Each membership keeps two dates, as a register of members needs them:

- `memberSince`: the day the member first joined, through this membership or an earlier one of any source;
- `continuousSince()`: the start of the run never interrupted beyond a grace period.

`Memberships::renew()` adds a period of the level's term to a membership granted by hand, bought or imported. Within
the grace period — or before the end — the new period starts where the last one ended, and the run goes on. After the
grace period, a new run starts on the day of the renewal; `memberSince` never moves.

## Sources

A membership comes from one source, `Source`: a subscription, a purchase, a manual grant or an import, with the
reference of the subscription, order or record. A member may hold several side by side.

- `Memberships::extendFromSource()` grants the source's membership, or moves its end: what each paid period of a
  subscription does. A period already counted changes nothing, so that a fact received twice counts once.
- `Memberships::endFromSource()` cancels the memberships of that source only. When a subscription ends, the honorary
  membership its member also holds stays.

A membership paid by a subscription follows it, and `renew()` refuses it.

### Dues paid by a subscription

With phil/commerce-subscription-bundle, the bundle listens to its events:

- `SubscriptionRenewed`, for an offer a level names in `offers`: the subscriber's membership from that subscription
  is granted or extended to the end of the paid period, at the level the offer pays. A change of tier takes effect
  with the next paid period, as the subscription's does.
- `SubscriptionEnded`: that subscription's membership is cancelled.

The events are dispatched before the application flushes; the application flushes the memberships with them.

## Attached members

A level with `attached_members` lets its holder attach that many members: `Memberships::attach()` and `detach()`. An
attached member stands as the membership, in the roster, for the products and the quotas of the level, and may use
it.

With `organizations: true`, phil/commerce-subscription-bundle reads its organizations from the memberships: a member
attached to a membership in good standing belongs to its holder, and the features of the holder's subscriptions open
to them.

## Uses

`Memberships::recordUse()` records one use of a membership — a ticket, a booking, an order line, as the application
names it — for a beneficiary, with an optional time span. It refuses:

- a membership out of good standing;
- a use past the level's `uses`;
- a beneficiary other than the holder and attached members, unless the level is `transferable`;
- a use whose span overlaps another use's, unless the level allows `parallel_use`;
- a use already recorded under the same name.

`Memberships::releaseUse()` gives a use back, once, after a refund or a cancellation.

## Quotas

`Standing::quota()` gives the member's quota of a key at a date, and where it comes from: the largest a level in good
standing grants, with that level and membership, else the application's `default_quotas`, else zero. The application
tells the member, for instance: "2 guest tickets, granted by your family membership".

## Products for members

`Standing::mayBuy()` tells whether a member may buy a product: anyone, when no level opens it; else a member in good
standing at one of the levels that open it. The application asks it before adding the product to a cart.

## Member cards

Each membership carries a card code: 128 random bits in hexadecimal, which tell nothing about the member. The QR code
of the card holds the address of the route `phil_membership_card`, which answers in JSON:

```json
{"status": "current", "in_good_standing": true, "level": "family", "valid_until": "2027-01-01T00:00:00-05:00"}
```

An unknown code answers 404 with `{"status": "unknown"}`, the same as a malformed one. Both are sent with
`Cache-Control: no-store`, `X-Robots-Tag: noindex` and `Referrer-Policy: no-referrer`: the address is a bearer
token.

## Renewal reminders

`RenewalReminders::send()` dispatches `MembershipExpiring` for each membership that ends within
`reminders.days_before` days, once per end: a membership renewed and ending again is reminded again. Memberships paid
by a subscription are left out, since the subscription renews itself. The command runs it, once a day, by cron or
Symfony Scheduler:

```sh
bin/console phil:membership:remind-renewals
```

The command writes who was reminded, up to the one a listener fails on, whom the next run tells. An application that calls
`send()` itself flushes after it, or the same members are told again.

The application's listener sends the message, through phil/notifications-bundle or its own mailer.

## The roster

`Standing::roster()` lists the members in good standing at a date, holders and attached members, each once, a page at
a time; `Standing::countMembers()` counts them. An assembly reads them for its electorate and its quorum.

## Events

| Event | When |
|---|---|
| `MembershipGranted` | A membership is granted. |
| `MembershipExtended` | A membership is renewed or extended; it carries the new end. |
| `MembershipCancelled` | A membership is cancelled, by hand or with its subscription. |
| `MembershipExpiring` | A membership ends soon; it carries the end. |

Each carries identifiers only: the membership, the member, the level.
