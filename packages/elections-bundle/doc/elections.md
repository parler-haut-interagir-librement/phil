# Running an election

## The phases

| Phase | What happens | Ends |
|---|---|---|
| `draft` | The managers prepare the election; only they see it. | When a manager announces it. |
| `scheduled` | The election is public and waits for its nominations. | At `nominationsOpenAt`. |
| `nominations` | Members stand, revise their candidacies, withdraw them. | At `nominationsCloseAt`. |
| `questionnaire` | No one stands any more; the candidates answer the questions. Lasts no time when the ballot opens as the nominations close. | At `primaryOpensAt` when the schedule holds a primary not skipped, else at `votingOpensAt`. |
| `primary` | The members approve the candidates they want on the ballot. | At `votingOpensAt`. |
| `voting` | The ballot is open. | At `votingClosesAt`. |
| `counting` | The ballot is closed; the scrutineers see the count. | When a scrutineer publishes it. |
| `published` | The result is everyone's. | — |
| `cancelled` | A manager cancelled the election, with a reason. | — |

`Schedule::of()` takes the four instants, kept in UTC: the nominations close after they open, no later than the ballot
opens, and the ballot closes last; an election runs a year at most. It may also take the instant a primary opens and
the finalists it keeps; see [The primary](#the-primary). The title, the description, the seats, the
questions and the schedule change while the election is a draft or announced (`Elections::revise()`,
`Elections::reschedule()`), never once its nominations open.

`ElectionCycle::advance()` moves an election through every phase whose date has passed, and `ElectionCycle::run()`
does it for every election due; see [Installation](installation.md#running-the-schedule).

## Candidacies and the questionnaire

`Candidacies::stand()` takes the member, the election, the name shown on the ballot (1 to 100 characters on one line)
and a statement (up to 5,000 characters). A member stands once in an election, while its nominations are open, when
the policy lets them, and an election holds at most `max_candidacies` candidacies, standing or not.

Until the primary or the ballot opens, the candidate revises the name and the statement (`revise()`), answers the questionnaire
(`answer()`, the answers by the position of their question from 0, each replacing the answers given before, a blank
one removing its answer), or withdraws (`withdraw()`); a manager disqualifies a candidacy with a reason shown to
everyone (`disqualify()`). A withdrawn, disqualified or eliminated candidacy stays on the record and its member does
not stand again in the election. Once the primary or the ballot opens, the candidacies on it stay as they are.

## The primary

When many stand, a primary keeps the finalists before the ballot, as Stack Exchange does for its moderators. The
schedule holds one when `Schedule::of()` is given its fifth and sixth arguments: the instant it opens, once the
nominations close and before the ballot opens, and the finalists it keeps, 2 to 100 and more than the seats of the
election.

When the primary opens, it is held only if more candidates stand than its finalists; otherwise it is **skipped**, the
questionnaire runs until the ballot opens, and the candidates may still revise, answer and withdraw until then. A
primary held is a poll of phil/poll-bundle:

- multiple ballots, from one candidate to all of them, counted choice by choice (`choices`): each candidate's score is
  the number of members who approved them;
- anonymous when the election is, its options in an order drawn by lot;
- closing by itself at `votingOpensAt`, its results shown to no one through the poll bundle.

`Ballots::vote()`, `change()` and `withdraw()` work in the primary as in the ballot, with the candidacies approved in
any order; `hasVoted()`, `turnout()` and `ElectionPages::ballot()` read the primary while it is open, the ballot after.

When the ballot opens, the finalists approved most stay, with every candidate tied for the last place among them, so
that no lot decides who stands: a primary that keeps 3 finalists and places two candidates third keeps 4. The others
are **eliminated**, in the same write that opens the ballot. A primary without a ballot keeps everyone.
`ElectionPages::primaryCount()` gives the count of the primary, every candidate's approvals and place, to everyone once
the primary closes; it is `null` when no primary was held.

## The ballot and the lot

When the ballot opens, the candidacies still standing become the options of a poll of phil/poll-bundle:

- ranked ballots, from one candidate to all of them, counted by `meek_stv`, the single transferable vote of Meek, over
  the seats of the election;
- anonymous unless the election was created otherwise: each ballot is kept apart from its voter and changed only by
  the receipt given with it, once;
- closing by itself at `votingClosesAt`, whether the schedule has run or not;
- its results shown to no one through the poll bundle: the election shows its count itself.

The candidates are declared in an order drawn by lot with the secure engine of `Random\Randomizer`. That order is the
order of the ballot (`ElectionPages::ballot()`), so that no candidate gains from being listed first, and the last
resort of the count when two candidates tied in every round.

`Ballots::vote()` takes the member, the election and the identifiers of the candidacies in the order of preference;
`change()` replaces a ballot, by its receipt when the election is anonymous; `withdraw()` withdraws a named ballot.
`hasVoted()` and `turnout()` read the participation. A ranking that names a candidacy not on the ballot, or one twice,
is refused with phil/poll's `InvalidBallot`; a second ballot with `AlreadyVoted`.

A voter who clicks twice gets `AlreadyVoted` whatever the second form holds, and even once the ballot is closed. Tell them
that their vote was taken and that nothing was added, without showing their choice; the receipt of an anonymous ballot was
given with the first answer and cannot be given again:

```php
try {
    $receipt = $ballots->vote($member, $electionId, $choices)->receipt;
} catch (AlreadyVoted) {
    return $this->render('election/already_voted.html.twig');
}
```

## Acclamation

When the ballot would open with no more candidates standing than seats, there is nothing to count: the candidates are
**acclaimed**, the election moves straight to `counting`, and the scrutineers publish the result as for a ballot. An
election with no candidate is acclaimed with nobody elected.

## The count and its publication

Once the ballot closes, the scrutineers — never a member who stood — see the count with `ElectionPages::count()`: the
`Election` of phil/poll-bundle, with the ballots counted, the candidacies elected in the order of their election and
every round with its quota, votes, keep factors, transfers and exclusions, as plain values with `toArray()`, so that
anyone holding the ballots replays it. `Elections::publish()` then records the candidacies elected; from then on
everyone sees the count and `ElectionPages::elected()` lists the elected candidacies. An acclaimed election has no
count.

## Cancellation and deletion

A manager cancels an election that is not over with a public reason (`Elections::cancel()`); its primary and its
ballot, if they were open, are deleted with the ballots cast. An election is deleted (`Elections::delete()`), with its
candidacies, its journal, its primary and its ballot, while it is a draft or announced, or once it is over; one under
way is cancelled first.

## The journal

Every decision about an election is written to its journal in the same write as the election, or not at all:

| Kind | Decided by | With |
|---|---|---|
| `created`, `revised`, `rescheduled`, `announced`, `cancelled` | A manager | The reason of a cancellation. |
| `disqualified` | A manager | The candidacy and the reason. |
| `nominations_opened`, `nominations_closed`, `primary_opened`, `primary_skipped`, `ballot_opened`, `acclaimed`, `ballot_closed` | The schedule | — |
| `eliminated` | The schedule, closing the primary | The candidacy. |
| `published` | A scrutineer | — |

`ElectionPages::decisions()` lists it, the earliest decision first, as `Decision` values: the kind, the role
(`manager`, `scrutineer` or `schedule`), the instant, the candidacy and the public reason. The member who decided is
shown to the managers and the scrutineers of the election only; everyone else sees the role. The journal of a draft is
its managers', as the draft is. Nothing in it is changed afterwards, but for an erased member, replaced by the
stand-in.

## Concurrent writes

Every write of an election, or of one of its candidacies, is conditional on the revision of the election read before
it. Of two writes that read the same election, the second writes nothing and throws `ElectionChanged`: read it again
and retry. A candidacy racing the opening of the primary or the ballot is thus either on it or refused, and two
workers running the schedule open one primary and one ballot: the poll created by the one that lost is deleted, and
the candidacies it eliminated stay standing.

## Who sees what

| Viewer | Sees |
|---|---|
| A manager of the scope | Its drafts, besides what everyone sees. |
| Everyone, signed in or not | The announced elections, their candidacies with their states and reasons, the primary and the ballot once open, the count of the primary once it closes, the result and the count once published, the journal with the roles that decided. |
| A scrutineer | The count once the ballot closes. |
| A manager or a scrutineer who did not stand | The members who decided, in the journal. |

## Events

Every change dispatches an event carrying identifiers only; see [Extension points](extension-points.md#the-events).

## Export and erasure

`ElectionMaintenance::export()` gives what the elections hold about a member: the elections they created, their
candidacies with their statements and answers, and the decisions they made, without naming the candidate a decision was
about.

`ElectionMaintenance::forget()` forgets an erased member: the elections they created pass to the stand-in; their
candidacies pass to it too, under its name, without their statements or their answers, keeping their state, so that a
published result still adds up. An election holds one candidacy per member: each erased candidate is named by the
stand-in followed by the identifier of the candidacy, `deleted-member-01JDRZ0000000000000000001A`. The decisions they
made name the stand-in in the journals. The ballots stay in phil/poll-bundle: an anonymous ballot names no voter, and a
named one is erased by `phil/poll-bundle` in the same request when its option `privacy.account_kind` is the
`member_kind` of the elections: set it to `member`, whose default is `user`, or ask for the erasure of
`member:<identifier>`. The name a candidate stood under stays as the label of the poll's option.

With phil/privacy-bundle installed, `ElectionsPrivacy` does both in a person's access and erasure requests, as the
module `elections`, with nothing to configure.
