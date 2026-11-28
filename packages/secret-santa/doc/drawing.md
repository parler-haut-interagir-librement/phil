# Drawing

## Rules

`Constraints` holds who may not give to whom. Every method gives new rules and leaves the old ones as they are.

| Method | Forbids |
|---|---|
| `forbid($giver, $receiver)` | One direction: the giver may still receive from that receiver. |
| `forbidMutual($a, $b)` | Both directions between two people. |
| `forbidAll($pairs)` | Many directions at once, from `Pair` values. |
| `keepApart(...$members)` | Every gift between two members of one group: a couple, a household, a team. |
| `keepApartAll($groups)` | Many groups at once. |
| `avoidRepeating($previousDraw)` | Each gift of an earlier draw; call it once per earlier year to keep. |

`allows($giver, $receiver)` answers for one pair; nobody may give to themselves, without a rule. Rules may name people
who are not in a given draw: those rules simply do not apply. A set of rules holds at most 100,000 forbidden pairs and
group memberships together (`Constraints::MAX_RULES`); a pair already forbidden, or of one person, adds nothing.

## Loops

Follow the gifts from any giver — Ana gives to Ben, who gives to Chloé, … — and the chain comes back to Ana: that is a
loop. A draw is made of one or more loops. `CyclePolicy` chooses their shape:

| Policy | Gives |
|---|---|
| `PreferSingleCycle`, the default | One loop through everybody when one is found; otherwise a complete draw with as few loops as were joined. |
| `SingleCycle` | One loop through everybody, or `NoValidDraw`. |
| `AnyCycles` | Any complete draw, two people giving to each other included. |

A single loop means that no small group gives only among itself, and that nobody gives to the person who gives to
them — unless there are only two participants. `Draw::cycles()`, `isSingleCycle()` and `hasMutualPairs()` read the
shape of a draw.

## How a draw is found

The participants are first sorted in byte order, so the order they come in never changes the result for a given
randomizer state. Then:

1. Every participant must have somebody to give to and somebody to receive from: otherwise `NoValidDraw` names them —
   `nobodyToGiveTo` or `nobodyToReceiveFrom`.
2. For a single loop, the participants are shuffled and each gives to the next, the last to the first. The first
   shuffle that breaks no rule is the draw: every allowed single loop is equally likely. For any complete draw, a
   shuffled permutation is checked the same way, and every allowed draw is equally likely.
3. When `shuffleAttempts` shuffles (200 by default) all break a rule, a matching of givers to receivers by augmenting
   paths finds a complete draw, or proves that none exists — then `NoValidDraw::noDraw()`. The givers and their
   receivers are taken in a shuffled order, so every allowed draw can come out, but not with equal chances.
4. For a single loop, the loops of that draw are joined two by two: when a giver of one loop may take the receiver of a
   giver of another loop, and that giver the first one's receiver, swapping their receivers joins the two loops. At
   most `searchBudget` pairs (2,000,000 by default) are looked at. When no swap joins the loops left, `SingleCycle`
   throws `NoValidDraw::searchExhausted()`, and `PreferSingleCycle` keeps the draw with its remaining loops.

Usual rules — couples, households, a few forbidden pairs, last year's gifts — leave most gifts allowed, and step 2
succeeds within a few shuffles. Rules so tight that each person may give to only two or three others may hold a single
loop that the joining of step 4 does not find; `PreferSingleCycle` then still gives a complete draw.

The cost is bounded: building the allowed gifts reads the rules once, at most a million pairs for a thousand
participants; the shuffles cost `shuffleAttempts` passes; the matching costs at most one search of the allowed gifts per
participant; the joining stops at its budget. A thousand participants in households of four draw in about sixty
milliseconds, and with half of them in one single group in under a tenth of a second.

## Randomness

`draw()` takes a `Random\Randomizer`; without one, it uses the system's secure source (`Random\Engine\Secure`), so
nobody can predict a draw from earlier ones. A test passes a seeded engine; a verifiable draw passes the engine of a
`DrawSeed`, as [verifiable draws](verifiable-draws.md) explain.

## When there is none

| Exception | Means | What the organizer can do |
|---|---|---|
| `NoValidDraw::nobodyToGiveTo` | The rules keep one person (in `participant`) from giving to anybody. | Loosen their rules. |
| `NoValidDraw::nobodyToReceiveFrom` | The rules keep everybody from giving to one person. | Loosen the rules about them. |
| `NoValidDraw::noDraw` | No complete draw exists, for instance a group holding more than half of the participants. | Split the group, or add people. |
| `NoValidDraw::searchExhausted` | No single loop was found. | Allow several loops, or loosen the rules. |

Invalid input — fewer than two or more than 1,000 participants, an identifier listed twice or out of bounds — throws
`Exception\InvalidInput` instead.
