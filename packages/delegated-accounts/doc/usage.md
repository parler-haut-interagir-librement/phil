# Usage

## Granting a delegation

A delegation names its kind, the actor, the subject, the exact rights it hands over and its window. The window is
half-open: the delegation holds from its start and no longer holds at its end.

```php
$delegation = Delegation::until(
    id: 'd-42',
    kind: DelegationKind::Assistant,
    actorId: 'camille',
    subjectId: 'front-desk',
    rights: ['checkin.scan', 'tickets.sell'],
    startsAt: new DateTimeImmutable('2026-12-12 16:00'),
    endsAt: new DateTimeImmutable('2026-12-12 18:00'),
    grantedBy: 'manager',
    grantedAt: $now,
    context: 'festival-2026',
);

$accounts->grant($delegation, grantorRights: $rightsOfTheManagerOverTheDesk);
```

`grant()` refuses with `DelegationRefused` when the grantor lacks a right; `missingRights` lists them, to show before
an invitation is sent. It refuses a delegation that names no right too: a delegation, whatever its rights, is enough to
switch a session. It knows the grantor only by the rights given to it: the application checks itself who may grant over
which account, before it computes them.

`defaultRights()` gives what a grantor hands over when they choose nothing: their own rights, minus `payment`,
`account.erase` and `identity.sign-in`. Those three are granted only with `allowWithheldRights: true`; an application
changes the list with the `withheldRights` argument of the constructor.

`revoke()` ends a delegation at the moment given, now or later. Of two revocations, the earlier wins: access that was to
end on Friday is cut on Tuesday by a second `revoke()`.

Rights are lowercase names joined by dots, underscores or dashes. `may()` checks an exact right; `Rights::matching()`
reads a pattern with `*`, to list the actions a page shows, never to decide one.

A delegation that names a context holds only in that context: a volunteer of one festival does not act for the desk
of another. A delegation without a context holds in any.

When the source of a delegation gave no end, such as an incomplete answer from a provider, keep it with
`Delegation::withUnknownEnd()`: its status reads `EndUnknown`, a list shows it as such, and it never holds.

## Switching a session

```php
$accounts->switchTo($sessionId, $signedInAccountId, 'front-desk', $now);
$current = $accounts->actingAs($sessionId, $signedInAccountId, $now);
$accounts->switchBack($sessionId, $signedInAccountId);
```

`switchTo()` checks that the account the session acts as may act for the new one at that moment. `actingAs()` checks
each link of the chain again: when one no longer holds, the session goes back to the signed-in account. A session
acts through one account by default; the `chainLimit` argument raises it up to 5, the limit of the `act` claim of
phil/identity-provider-bundle. An account already in the chain is refused, so that a chain never loops.

Show both identities while the person acts for another account — "Camille, acting for the front desk" — with a link
back. A `SwitchListener` is told of each switch, so that the application forgets what it cached about the account
left: a right withdrawn while the person was elsewhere is gone when they come back.

## The `act` claim

A token names the account acted for in `sub` and who acts in `act`; it does not carry the exact rights of the
delegation, nor its context. The client that receives it opens an ordinary session of the account acted for, with all
that account may do there. So signing in elsewhere is a right of its own, `identity.sign-in`
(`DelegatedAccounts::SIGN_IN_RIGHT`), withheld by default, and a delegation that names a context never gives it.

phil/identity-provider-bundle asks its `Delegations` port two questions; `DelegatedAccounts` answers both.
`phil/delegated-accounts-bundle` wires this adapter; without the bundle, write it in the application:

```php
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;

final readonly class AccountDelegations implements Delegations
{
    public function __construct(private DelegatedAccounts $accounts)
    {
    }

    public function actingFor(string $accountId, ?string $sessionId): array
    {
        return $this->accounts->actingFor($accountId, $sessionId);
    }

    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool
    {
        return $this->accounts->may($actorId, $subjectId, DelegatedAccounts::SIGN_IN_RIGHT, $at);
    }
}
```

## Guardians

A `Guardian` delegation holds only while the application's `Contract\Minors` says the subject is a minor; an unknown
age counts as not a minor. Implement it over phil/guardian-consent, which keeps the day a member comes of age rather
than their date of birth. Call `handOver()` on that day: the guardians' delegations are revoked in the name of the
account's holder, and the account stays theirs, with its data.

## Shifts and history

```php
$ending = $accounts->endingDuring($shiftStart, $shiftEnd, context: 'festival-2026');
$history = $accounts->history('front-desk', $now);
```

`endingDuring()` lists the delegations that hold during the shift and stop before it ends, by their end or a
revocation, soonest first. Before a 16:00–20:00 shift, access ending at 18:00 is listed; one with no end, one until
21:00 and one ending at 20:00 are not. `history()` lists the delegations over an account that expired or were revoked
by that moment, latest first.
