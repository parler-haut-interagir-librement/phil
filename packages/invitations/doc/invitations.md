# Invitations

An invitation lets one person, or several, into a **scope** the application names — `organization:42`,
`course:intro-php`, `group/7` —: 1 to 100 letters, digits, `.`, `_`, `:`, `/` or `-`. The **inviter** and the people who
accept are stable identifiers of the application, 1 to 191 bytes, never email addresses.

## Inviting one address

```php
$issued = $invitations->invite('course:intro-php', 'member-1842', 'ada@example.org', new Grant('learner', ['cohort-2027']));

$mailer->send($address, $issued->url);   // the application sends it
$issued->invitation->id;                 // keep it to resend or revoke
```

The address is read strictly: one `@`, a local part of 1 to 64 bytes, a public domain name, 254 bytes at the most;
quoted local parts, comments and IP literals are refused. It is compared in one form — the local part in lowercase, the
domain in lowercase ASCII, an internationalized domain in Punycode — and kept only as its keyed hash.

An address holds one pending invitation per scope: inviting it again throws `AlreadyInvited`, whose `invitationId` is
the pending one, to resend instead. An address that accepted is not invited again to the same scope. Once an
invitation ends — expired, declined or revoked — the address can be invited again.

`IssuedInvitation` holds the token in clear for that one call: it hides it from dumps and is never serialized, so that
it never reaches a log or a queue. The store keeps only its hash.

## Sharing a link

```php
$issued = $invitations->share('organization:42', 'member-1842', new Grant('member'), maxUses: 30, allowedDomains: ['school.example']);
```

A shared link is accepted by up to `maxUses` people, 1 to 10 000, the policy's default when none is given. With allowed
domains — 16 at the most —, only a person whose verified address is on one of them accepts; with none, anyone holding the
link does. Each person counts once: `acceptances()` lists who joined through it, in the order they did.

## Opening

```php
$opened = $invitations->open($token);   // null for a malformed or unknown link
$opened->status;                        // InvitationStatus::Pending, Accepted, Full, Declined, Revoked or Expired
$opened->invitation->grant;
```

Opening changes nothing: the preview of a mail client, or a scanner following links, spends no use. The status is the
first that holds of revoked, declined, accepted (a personal invitation once used), full (a shared link used as often as
it allows), expired, pending. An invitation expires at its expiry, to the second.

## Accepting

```php
$connection->transactional(function () use ($invitations, $memberships, $token, $user): void {
    $accepted = $invitations->accept($token, new Acceptor('member-2077', verifiedAddress: $user->verifiedEmail()));

    if ($accepted->isNew) {
        $memberships->add('member-2077', $accepted->invitation->scope, $accepted->grant());
    }
});
```

The acceptor is the account created for the invitation, or an existing one, and the address the application **verified**
for it: the library takes it as proof. A personal invitation is accepted only by a person whose verified address hashes
like the invited one; a shared link with allowed domains only by a person whose verified domain is one of them.
Accepting twice is no error: the second call returns the first acceptance with `isNew` false, so that the grant is
applied once.

Both steps run in one transaction of the store's connection: were the membership to fail after an acceptance already
committed, the person would click again, find `isNew` false and be given nothing. When the memberships are kept
elsewhere, compare them now and then with `acceptances()` and add those missing, by an addition that does nothing when
the membership is there; by hand, revoke the invitation, then invite again. Do not ignore `isNew` instead: an acceptance
is confirmed again even after its invitation is revoked, and a member removed since would come back by the same link.

A refusal throws `AcceptanceRefused`, whose `reason` is a `Refusal` the page may show:

| Refusal | When |
|---|---|
| `Ended` | The link is unknown, or the invitation is revoked, declined, expired, or accepted by another person. |
| `Full` | The shared link was used as often as it allows. |
| `AddressRequired` | The invitation asks for a verified address and none was given. |
| `AddressMismatch` | The personal invitation went to another address. |
| `DomainNotAllowed` | The verified address is on a domain the shared link does not allow. |
| `OwnInvitation` | The inviter tried to accept their own invitation. |

`Ended` covers every case where the link no longer opens, so that a link tells nothing more about an invitation it does
not open.

## Declining

```php
$invitations->decline($token);
```

A pending personal invitation is declined by whoever holds its link; it then reads `Declined` and no longer opens for
acceptance. A shared link is not declined: whoever does not want it ignores it.

## Resending and revoking

```php
$issued = $invitations->resend($invitationId, 'ada@example.org');   // a personal invitation: its own address again
$issued = $invitations->resend($invitationId);                      // a shared link
$invitations->revoke($invitationId);
```

Resending draws a fresh link and a fresh validity — expired or not —, and the former link no longer opens, nor accepts
or declines, even in a request that found it just before. A personal
invitation is resent only to the address it went to, which the caller gives again since the store does not keep it; an
invitation used up, revoked or declined is not resent, nor one resent as often as the policy allows.

A personal invitation is not resent while its address holds another one to the same scope, pending or accepted: that
throws `AlreadyInvited`, whose `invitationId` is the other one. An invitation that expired counts again among the
pending ones of its inviter, and is not resent past `maxPending`. Resending is bounded by `maxResends`, not by the
window. As the counts below, the search by address is read before the write. Revoking ends an invitation for good; it
returns false when the invitation was revoked already.

`sentBy()` lists the invitations of an inviter, newest first, 100 at the most: what an "invitations sent" page shows.

## The policy

```php
new InvitationPolicy(
    validity: 'P7D',          // ISO 8601, ninety days at the most; each call may ask its own
    maxPending: 20,           // invitations of an inviter still pending
    maxPerWindow: 50,         // invitations an inviter creates per window
    windowDuration: 'P1D',
    maxResends: 3,            // 0 to 16
    defaultSharedUses: 50,
);
```

Inviting or sharing past a limit throws `QuotaExceeded`; `remainingFor($inviter)` says how many invitations an inviter
may still send now, for the page to show before they try. An invitation counts in the window from its creation, revoked
or not, so that revoking does not buy more sends. The counts are read before the write: two requests of the same inviter
at the same instant may pass one over the limit, which a rate limiter on the route closes when that matters.
