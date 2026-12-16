# Extension points

## The policy

`Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface` decides who:

| Method | Asked before |
|---|---|
| `mayManage(string $member, string $scope)` | creating, revising, rescheduling, announcing, cancelling and deleting an election, disqualifying a candidacy, seeing a draft |
| `mayStand(string $member, Election $election)` | standing: the threshold to be a candidate |
| `mayVote(string $member, Election $election)` | casting, changing or withdrawing a ballot of the primary or of the ballot: the threshold to vote |
| `mayScrutinize(string $member, Election $election)` | seeing the count once the ballot closes, and publishing it |

Name the service in `policy`. Whatever it answers, a member who stood in an election — even withdrawn or disqualified —
neither manages nor scrutinizes it: the bundle checks it after the policy. The policy is asked again by the decorated
policy of phil/poll-bundle before every ballot.

## The store

`Phil\ElectionsBundle\Domain\Repository\ElectionRepository` keeps the elections, their candidacies and their journals.
Every write of an election, or of its candidacies, is conditional on the revision of the election read before it, and
raises it; the decisions the election recorded meanwhile are written with it, or not at all: a store of the
application keeps those rules, and runs the contract tests of the package, `RepositoryContract`.
Alias the interface to the service of the application to use it.

## The events

Every event carries identifiers only and is dispatched once its write is done:

| Event | When |
|---|---|
| `ElectionCreated` | A draft was created, in a scope. |
| `ElectionRevised` | The title, the description, the seats, the questions or the schedule changed. |
| `ElectionPhaseChanged` | The election moved from one phase to the next: `from` and `to` name them. A primary skipped changes no phase. |
| `ElectionCancelled` | The election was cancelled; its primary and its ballot, if they were open, are deleted. |
| `ElectionPublished` | The result was published; the candidacies elected are named, in the order of their election. |
| `ElectionDeleted` | The election was deleted with its candidacies, its journal, its primary and its ballot. |
| `CandidacySubmitted` | A member stood. |
| `CandidacyRevised` | A candidate changed the name, the statement or the answers. |
| `CandidacyWithdrawn` | A candidate withdrew. |
| `CandidacyDisqualified` | A manager disqualified a candidacy. |

Listen to `ElectionPublished` to give the role of moderator to the members of the candidacies elected, and to
`ElectionPhaseChanged` to tell the members of a scope that the nominations, the primary or the ballot are open. The
eliminations of the primary dispatch no event of their own: read them from the journal or the candidacies. phil/poll-bundle
dispatches its own events for the ballots, naming the poll.

## The poll bundle

The bundle decorates `Phil\PollBundle\Application\Contract\PollPolicy` with `ElectionPollPolicy`: the polls about an
election (`phil_election:<identifier>`) are created and managed by that election alone, and voted in while it is its
primary or its ballot open and the election policy lets the member; every other poll is left to the policy decorated. Turn
`decorate_poll_policy` off only to decorate it in the application, with the same rules.

## Stability

The package is in alpha: its classes may change at each minor version until 1.0. The policy, the store interface and
the events are its points of extension, and change only with a note in the changelog.
