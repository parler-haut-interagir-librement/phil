# Extension points

## `PollPolicy`

The port of who may do what, in `Phil\PollBundle\Application\Contract`. The application implements it with its own
roles, memberships or invitations and names the service under `phil_poll.policy`.

```php
interface PollPolicy
{
    public function mayCreate(ResourceReference $actor, ?ResourceReference $subject): bool;

    public function mayVote(Poll $poll, ResourceReference $voter): bool;

    public function mayManage(Poll $poll, ?ResourceReference $actor): bool;
}
```

- `mayCreate()` is asked by `create()`, with the subject of the draft.
- `mayVote()` is asked by `cast()`, `change()`, `changeWithReceipt()` and `withdraw()`, once the poll is known open.
- `mayManage()` is asked by `close()`, `reschedule()` and `delete()`, and by the visibility of the results: whoever
  manages a poll sees its results. Its actor is `null` for someone not signed in.

`DefaultPollPolicy` lets everyone create and vote, and only the creator manage. A policy of members only:

```php
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\Resource\ResourceReference;

final readonly class MembersPolicy implements PollPolicy
{
    public function __construct(
        private Members $members,
    ) {
    }

    public function mayCreate(ResourceReference $actor, ?ResourceReference $subject): bool
    {
        return $this->members->isBoardMember($actor);
    }

    public function mayVote(Poll $poll, ResourceReference $voter): bool
    {
        return $this->members->isMemberInGoodStanding($voter);
    }

    public function mayManage(Poll $poll, ?ResourceReference $actor): bool
    {
        return null !== $actor && ($poll->isCreatedBy($actor) || $this->members->isBoardMember($actor));
    }
}
```

The policy is asked on every action: it keeps no state between requests, or resets it with `kernel.reset`.

## Counting methods

Every service implementing `Phil\Poll\Contract\CountingMethod` is added to `CountingMethods` beside the library's
six, by autoconfiguration; a poll names it by its `name()`. See the extension points of `phil/poll` for the
contract. Removing a method a stored poll names makes its results fail with `UnknownCountingMethod`.

A method that fills several seats implements `Phil\PollBundle\Domain\Counting\Contract\ElectingMethod`, which extends
`CountingMethod`: `elect($rules, $ballots, $seats)` returns an `Election` with its rounds, `count()` filling one seat.
`Polls` lets a poll counted by it name more than one seat, gives its election through `election()`, and its result
through `results()`. The scores of an election are billionths of a vote.

## The stores

`PollRepository` and `VoteRepository`, in `Phil\PollBundle\Domain\Repository`, are the ports of where polls and
ballots live; the bundle ships Doctrine and in-memory stores. Another store keeps a new ballot and its participation
together or not at all, refuses a second ballot of a voter with `AlreadyVoted`, and streams the ballots of a count
rather than loading them at once.

Another store of polls implements `raiseRevisionWhileOpen($id, $at, $write)` as one atomic step: it checks that the
poll is open at `$at` on the poll as it is now in the store — not on an object read earlier —, runs `$write`, and
raises the revision, all or nothing, and keeps a closing from committing between the check and the write. A
conditional `UPDATE` whose affected rows are counted, or a lock on the poll's row, does it; returning `false` without
calling `$write` is the refusal.

`VoterRecords` and `CreatorPolls`, in `Phil\PollBundle\Domain\Contract`, are the ports of the access and erasure
requests, implemented by the bundle's own stores; an application that replaces a store aliases them too.

### Upgrading a store from 0.2

`raiseRevisionWhileOpen()` is new in `PollRepository` in 0.3: a store of polls written for 0.2 implements it before it
runs with 0.3. `Polls` no longer calls `raiseRevision()` for a ballot, only for a closing and a new schedule. The
bundle's own stores need nothing: the Doctrine store uses the columns the table already has, without a migration.

## The templates

`@PhilPoll/ballot.html.twig` and `@PhilPoll/results.html.twig` have blocks an embedding page replaces: `choices`,
`status` and `actions` for the ballot; `lines` and `revealed` for the results. A block draws the recipes of the kit
through the map `kit` the template sets — `kit.Checkbox`, `kit.Field`, `kit.Progress` —, or `phil_poll_kit('Name')`,
which prefixes the subdirectory of the recipes. An application overrides a whole template under
`templates/bundles/PhilPollBundle/`, and the words under its own translation domain `phil_poll`. A page that draws the
views its own way reads them from `PollViews`. See [The voting interface](voting-interface.md).

The labels that follow a count — `ballot.help.seats`, `results.ballots`, `results.abstentions`, `results.mean` — are in
the catalogue `phil_poll+intl-icu`, in ICU MessageFormat: an application overrides them in its own
`translations/phil_poll+intl-icu.<locale>.*`, where `{count}` chooses the plural form and `#` prints it.

| What | Where |
|---|---|
| The recipes | Installed by the Symfony UX Toolkit from the PHIL UX kit; their subdirectory read from `ux_toolkit`, or `kit_subdirectory` |

## The events

The events of [Events](events.md) are the way to act after a vote — refresh a cache, notify the creator, move an
idea to the next status — without changing the bundle; the DOM event `poll:revealed` is the way to act in the
browser when results are revealed.
