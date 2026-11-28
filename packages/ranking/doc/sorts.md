# Sorts

Every sort gives an entry a key, a float; the highest key comes first. Ties fall to the most recent publication, then
to the identifier compared as bytes, so that a list never shuffles between two reads.

The formulas below are the whole story: an application can publish them for its members, and `Ranker::explain()`
gives the value of each term for one entry.

## The terms

| Term | Meaning |
|---|---|
| score | The votes for minus the votes against. |
| weight | `log10(max(1, score + 2))`: a new entry without votes weighs about 0.30, ten points about 1.08, a hundred about 2.01; a score of −1 or less weighs nothing. |
| decay | `0.5 ^ (hours / half-life)`, and 0 once the hours reach the horizon. |
| bump | The latest activity, never before publication, and never later than the bump window after publication. |

## Hot

`weight × decay(hours since publication)`

An entry loses half its weight every half-life, twelve hours by default: a new entry with a few votes passes an old one
with many, and the front of the list renews itself through the day. The logarithm makes the first votes count most: going
from 0 to 10 points weighs as much as going from 10 to 100.

## Active

`weight × decay(hours since the bump)`

Hot, measured from the latest activity — a comment, an answer — rather than from publication. A lively discussion stays
near the top while it lives. An activity bumps the entry only within the bump window after publication, 48 hours by
default, so that a late comment does not bring an old entry back to the top; a policy with a `null` window lets any
activity bump it.

## Scaled

`hot ÷ log10(10 + community members)`

For a list that mixes several communities: a large community gathers more votes, so its hot key is divided by the
logarithm of its size. The divisor is 1 for an unknown or empty community, 2 for ninety members, 4 for about ten
thousand. Within one community, Scaled keeps the order of Hot.

## Controversial

`votes ^ balance`, where `balance = min(for, against) ÷ max(for, against)`

Many votes evenly split come first: thirty for and thirty against give 60, forty for and ten against give 50^0.25, about
2.66. An entry that nobody opposes, or that nobody supports, has a key of 0.

## Top

`score`

The votes for minus the votes against, without time. It is usually read over a period: the top of the day, of the week,
of the year.

## Best

The lower bound of the Wilson score interval of the share of votes for, at the policy's confidence:

`(p + z²/2n − z × √((p(1 − p) + z²/4n) / n)) ÷ (1 + z²/n)`

where `n` is every vote, `p` the share of votes for and `z` the confidence, 1.96 by default for 95 %. It answers "what
share of votes for can we be confident of": ten votes for and none against give about 0.72, one vote for gives about
0.21, ninety for and ten against about 0.83. An entry without votes has a key of 0. It suits answers to a question, where
a few votes should not beat many.

## New and New Comments

New is the publication instant; New Comments is the bump instant, with the same bump window as Active. Both keys are
Unix timestamps.

## Periods

`rank()` takes a `Period` — `Hour`, `Day`, `Week`, `Month` (thirty days), `Year` (365 days) or `All` — and keeps the
entries published within it, counted back from now, the start included. A period applies to any sort; it is most often
read with Top.

## The policy

`RankingPolicy` tunes the sorts. Every value is checked when the policy is built.

| Parameter | Default | Bounds | Effect |
|---|---|---|---|
| `halfLifeHours` | 12.0 | more than 0, at most 87,600 | The hours after which a hot, active or scaled entry weighs half as much. |
| `bumpWindowHours` | 48.0 | more than 0, at most 87,600, or `null` | The hours after publication during which an activity bumps the entry. |
| `horizonHours` | 168.0 | more than 0, at most 87,600 | The hours after publication, or after the bump, from which a decaying key is 0. |
| `confidence` | 1.96 | more than 0, at most 10 | The z-score of Best: higher trusts few votes less. |
| `maxEntries` | 100,000 | 1 to 10,000,000 | The most entries one call to `rank()` reads. |

## Entries

`Entry` refuses an empty identifier or one longer than 255 bytes, and vote or member counts below 0 or above
1,000,000,000,000. A publication in the future counts as published now.
