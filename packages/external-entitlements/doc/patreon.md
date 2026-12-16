# Patreon

The adapter reads Patreon's API v2 only: the API v1 is retired.

## A member

`PatreonMember` reads a member resource, as a webhook sends it and as the campaign members listing returns it. It needs
the fields named in `PatreonMember::FIELDS` and the `currently_entitled_tiers` relationship; any other field is
ignored, so the library never handles a supporter's name or email address.

| `patron_status` | `last_charge_status` | Status |
|---|---|---|
| `active_patron` | other than below | `Active` |
| `declined_patron` | other than below | `Lapsed` |
| `former_patron` | other than below | `Cancelled` |
| any | `Refunded`, `Refunded by Patreon`, `Fraud` | `Revoked` |
| null | any | `None`, a follower who never paid |

The levels are the ids of `currently_entitled_tiers`; a tier listed twice is refused.

## The paid period

| Status | End of the paid period |
|---|---|
| `Active` | `next_charge_date`, else the last paid charge plus its cadence |
| `Lapsed` | The last paid charge plus its cadence; after a declined charge, the day it failed |
| `Cancelled` | The last paid charge plus its cadence |

The last paid charge counts only when `last_charge_status` is `Paid`, and the cadence is `pledge_cadence`, from 1 to 12
months. A month added to the 31st ends on the last day of a shorter month. Every other case leaves the end unknown.

## Webhooks

Patreon signs each body with the webhook's secret, HMAC-MD5 in hexadecimal, in `X-Patreon-Signature`, and names the
event in `X-Patreon-Event`. MD5 is Patreon's choice; the comparison runs in constant time.

| Event | Read as |
|---|---|
| `members:create`, `members:update`, `members:pledge:create`, `members:pledge:update` | The membership as sent |
| `members:delete`, `members:pledge:delete` | The membership as sent, an active one as cancelled |
| Any other, such as `posts:publish` | Ignored once signed |

## The campaign members listing

`PatreonMembers` asks for pages of 500 members, follows `links.next` only while it stays on
`https://www.patreon.com/api/oauth2/v2/`, does not follow redirects, waits 10 seconds by default, and stops after
1000 pages. Patreon allows 100 requests per minute per token.
