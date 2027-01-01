# Transfers

A transfer hands one resource from one member to another. The resource is a `ResourceRef`: its type, such as `page`,
`course`, `group` or `order`, and its identifier within that type. The library never copies the resource and never
keeps who owns it: the application's owner registry does.

## Offering

Only the owner offers, to anyone but itself, with the role it keeps once the resource changed hands, or none:

```php
$offer = $transfers->offer(new ResourceRef('course', $courseId), $ownerId, $recipientId, 'editor');

$offer->expiresAt;     // seven days from now, unless the application chose another lifetime
```

Ask the owner to authenticate again before the offer, as Symfony's sudo mode does: giving a resource away cannot be
undone by the one who gave it.

An offer is refused when:

- the member does not own the resource (`NotOwner`), or the recipient is the owner (`InvalidTransfer`);
- the role is not one the policy allows (`InvalidTransfer`);
- the owner already offered the resource to someone (`TransferPending`): they cancel that offer first. An offer that
  expired makes way, and is recorded as expired; so does the offer of a former owner, recorded as cancelled;
- the policy refuses the recipient (`RecipientRefused`);
- the recipient already has fifty offers waiting for its answer (`OfferLimitReached`).

## Answering

```php
$transfers->offersTo($memberId);                // the offers waiting for the member, the oldest first
$transfers->accept($transferId, $memberId);     // the resource changes hands
$transfers->decline($transferId, $memberId);    // the resource stays with its owner
$transfers->cancel($transferId, $ownerId);      // the owner withdraws the offer
```

Only the recipient accepts or declines, only the one who made the offer cancels (`NotAllowed`). An offer answers once:
an accepted, declined, cancelled or expired offer throws `TransferNotPending`. On acceptance the library checks again
that:

- the one who made the offer still owns the resource; when it does not, the offer is cancelled and
  `TransferNotPending` is thrown;
- the policy still lets the recipient receive it; when it does not, `RecipientRefused` is thrown and the offer still
  waits, so the recipient may accept once it is allowed;
- the policy still lets the former owner keep the role offered; when it does not, `RoleRefused` is thrown and the offer
  still waits: its maker cancels it and makes another.

Then the library calls the owner registry once, which makes the recipient the owner and leaves the former owner the
role offered, and records the transfer as accepted. When the registry throws, nothing is recorded.

The registry's write and the store's belong in one database transaction, so that both happen or neither does. Pass a
`Contract\TransactionInterface` as the `transaction` argument of `OwnershipTransfers`: `accept()` and `force()` run
those writes in it, and send the events once it is committed. Do not wrap the whole call instead: an offer found
expired or stale is recorded as ended before `TransferNotPending` is thrown, and your transaction would undo it.

## Forcing

An administrator handling a request — an owner who left, an order bought for someone else — moves a resource without
an offer, and says why in 1 to 500 characters:

```php
$transfers->force($resource, $administratorId, $recipientId, 'The teacher left the school; request 1234.', 'viewer');
```

Only the members the policy allows force a transfer (`NotAllowed`); by default, nobody. The recipient must not already
own the resource (`InvalidTransfer`), and the policy may refuse it (`RecipientRefused`). A resource without an owner
may be given this way; the role is then ignored. An offer waiting on the resource is cancelled. The event says the
transfer was forced, so the application tells the former owner.

The transfer is on record, with the administrator and the reason, before any event is sent: `OwnershipTransferred`
first, then the event of the offer it ended. A listener that fails undoes neither record, and does not keep the second
event from being sent.

The new owner reads the reason, and `exportOf()` gives it to them; it stays once a member is forgotten. Ask the
administrator to name nobody in it.

## Statuses

| Status | Meaning |
|---|---|
| `Pending` | Offered, waiting for the recipient's answer until it expires. |
| `Accepted` | The recipient accepted: the resource changed hands. |
| `Declined` | The recipient declined. |
| `Cancelled` | Withdrawn by the one who made it, or by the library when the resource changed hands another way or a member was forgotten. |
| `Expired` | No answer came before it expired. |
| `Forced` | An administrator moved the resource without an offer: it changed hands. |

`Status::moved()` says whether the resource changed hands. An offer whose time ran out is never answered, whether or
not its status was updated: `pendingFor()`, `offersTo()` and `offersFrom()` leave it out, and answering it records it
as expired. A scheduled task calls `expire()` to record the expired offers, a thousand at a time, and send their
events.

## The policy

`Contract\TransferPolicyInterface` answers three questions, and its reasons stay its own:

- `mayReceive()`: may the member become the owner of the resource? An application refuses, for instance, a member who
  already holds an active order, or one who reached the number of groups it may own. It is asked when the offer is made,
  when it is accepted, and when a transfer is forced.
- `mayKeep()`: may the former owner keep that role on the resource? It is asked when the offer is made, when it is
  accepted, and when a transfer is forced.
- `mayForce()`: may the member move the resource without an offer?

`NamedAdministrators`, the default, lets anyone receive a resource, allows the roles named (`editor` and `viewer`
unless others are given) and lets only the administrators named force a transfer.

## History and reads

```php
$transfers->historyOf($resource);       // every transfer of the resource, in the order they were offered
$transfers->pendingFor($resource);      // the offer waiting on it, if any
$transfers->offersFrom($memberId);      // the offers the member made that still wait
$transfers->find($transferId);
```

Reads give 1 to 1 000 transfers, 100 by default; the history takes an offset.

## A member's data

`exportOf()` gives every transfer a member gave, received or settled, as plain values with dates in ISO 8601.
`forgetMember()` cancels the offers still waiting that the member made or received, records as expired those whose time
ran out, then takes its name off every transfer: the transfers stay, so the history of each resource keeps its dates and
statuses. `forgetResource()` removes every transfer of a resource the application deleted.

## Events

Each event carries the transfer's identifier and the resource's key (`type:id`), nothing more:

| Event | Dispatched after |
|---|---|
| `TransferOffered` | An offer was made: tell the recipient. |
| `TransferDeclined` | The recipient declined: tell the owner. |
| `TransferCancelled` | An offer was cancelled: tell the recipient. |
| `TransferExpired` | An offer expired without an answer. |
| `OwnershipTransferred` | The resource changed hands; `forced` says whether an administrator forced it. Tell the former owner, redirect the old addresses of the resource, write the audit trail. |

## Bounds

| Bound | Value |
|---|---|
| Lifetime of an offer | 7 days by default, from 1 hour to 30 days |
| Offers waiting for one recipient | 50 |
| Offers waiting on one resource | 1 |
| Transfers per read | 1 to 1 000, 100 by default |
| Reason of a forced transfer | 1 to 500 characters, without control characters other than line breaks, kept and counted as `\n`, and tabs |
| Member and resource identifiers | 1 to 191 bytes of printable UTF-8, never an email address |
| Resource types and roles | 1 to 32 lowercase letters, digits, `_` or `-`, starting with a letter |
