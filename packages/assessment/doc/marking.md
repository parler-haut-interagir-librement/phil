# Marking

## Exact numbers

Points, tolerances, penalties and pass marks are `Decimal`s: read from text of at most 9 digits before the point and 6
after it, held as whole millionths, never as floats. A share of the points is a `Fraction` between 0 and 1, kept
reduced: two of three gaps right is 2/3. A product or a quotient is rounded half away from zero to the millionth, once
per mark; an operation that would leave the range throws an `InvalidDecimal`.

## The explanation

Each interaction returns a `Credit`: a share with the `Step`s that explain it, or pending for a person. A step is a
code a screen translates, with its parameters — counts, shares, points —, never the text of an answer.

| Code | Parameters | Said of |
|---|---|---|
| `choice.right`, `choice.wrong` | `count`, `of` | the right choices chosen out of the right ones, the wrong ones chosen |
| `partial.right_minus_wrong` | `share` | the share of several choices |
| `true_false.right`, `true_false.wrong` | — | a true or false statement |
| `short_answer.match`, `short_answer.no_match` | `pattern`, `percent` | the pattern matched, from 1 |
| `numeric.within`, `numeric.outside` | `tolerance` | a number |
| `numeric.converted` | `from`, `to` | an answer in an equivalent unit, converted to the question's |
| `numeric.dimension` | `unit`, `dimension`, `expected` | an answer in a unit of another dimension |
| `numeric.unit_refused` | `unit`, `expected` | an answer in another unit the question does not admit |
| `matching.right`, `ordering.right`, `cloze.right` | `count`, `of` | the pairs, positions or gaps right |
| `ordering.transitions` | `count`, `of`, `after` | the transitions kept, `after` listing the position of each pair's first item, from 1, separated by commas |
| `manual.pending`, `manual.marked` | `mark`, `of` | an answer marked by hand |
| `certainty` | `level`, `right`, `wrong` | the certainty given and its factors |
| `interactive.try` | `try`, `penalty` | the try that counts and what it cost |
| `unanswered` | — | a question left unanswered |
| `mark` | `mark`, `of` | the mark out of the highest |

## The behaviours

| Behaviour | Built by | Marks |
|---|---|---|
| Deferred | `Behaviour::deferred()` | every answer once the attempt ends: the points times the share |
| Certainty-based | `Behaviour::deferred(true)` | the points times the share times the factor of a right answer at the certainty given, plus the points times the share missed times the factor of a wrong one |
| Interactive | `Behaviour::interactive($maxTries, $penalty)` | each try: the points times its share minus the penalty times the tries before it, never below zero; the best try counts |

Interactive allows 1 to 10 tries per question; the penalty is a share of the points from 0 to 1. A try is refused once
the tries are used or a try got all the points.

### Certainty-based marking

The person says how sure they are of each answer. Only a real certainty pays:

| Certainty | Right | Wrong |
|---|---|---|
| `Certainty::Low` | 1 × the points | 0 |
| `Certainty::Medium` | 2 × the points | −2 × the points |
| `Certainty::High` | 3 × the points | −6 × the points |

A part answer weighs both factors in one ratio, rounded once. The highest mark of a question is three times its points,
and a mark may be negative; an essay asks for no certainty and keeps its points as its highest mark.

## The grader

`Grader::grade()` marks an attempt with the versions of the questions it showed and the behaviour it started with, and
returns an `AttemptResult`: each question's `ItemResult` — its mark, its highest mark, its steps, whether it was
answered —, the total of those marked, the highest total, whether answers wait for a person, and whether the attempt
passes — unknown while answers wait or without a pass mark. A question left unanswered gets zero. `credit()` gives the
credit of the last answer recorded, as a screen shows it after a try.

## Statistics

`ItemStatistics::of()` reads marked attempts and changes nothing. For each version of a question it gives the
**facility** — the mean share of its highest mark earned, from 0 to 1 — and the **discrimination** — the facility among
the 27 % of attempts with the highest totals minus the facility among the 27 % with the lowest, from −1 to 1 —, unknown
below four attempts. Ties are ordered by the attempt's identifier, so that the same attempts always give the same
figures. `QuestionStatistics::distinguishesPoorly()` says whether a question tells the stronger from the weaker too
little to be kept as it is, below 0.2 unless the application chooses another threshold. Answers waiting for a person
count in neither figure.

`DistractorAnalysis::of()` reads attempts and changes nothing. For each version of a choice or true-or-false question
answered in four attempts at least, its `DistractorTable` counts, option by option in the author's order, how many of
the stronger group and of the weaker group chose it, and how many of each left the question unanswered. The groups are
the 27 % of attempts at each end, as for the discrimination, ranked by their total without that question's mark, so
that the question does not rank the attempts it is judged by; ties follow the attempt's identifier. A multiple choice
counts each option chosen. An interactive attempt counts its first try, since the later ones follow the feedback.
Each `ChoiceCount` also gives how many of each group were shown the option, `upperShown` and `lowerShown`: the whole
group, unless the question draws its choices, in which case an option left out of an attempt's draw counts only among
the attempts that were shown it. `DistractorTable::toReview()` lists the wrong options that draw a larger share of the
stronger group than of the weaker, each share out of the attempts shown the option: "B: 12 of 20" against "B: 3 of 20"
while the key says C asks whether the stem defends B too, before changing the key.

## Agreement between two markers

`MarkerAgreement::of()` compares the marks two markers gave the same copies, each an array of `Decimal` by copy
identifier — a copy is whatever the application has marked twice, such as an essay of an attempt. Only the copies both
marked are compared, as R's `kappa2` does: `agreed` lists those with the same mark, `disagreements` the others, each a
`Disagreement` with both marks to read again together, and `awaiting` the copies still waiting for their second mark,
kept apart. `percent()` is the exact agreement out of `comparable()`, without a correction for chance: "exact agreement
on 12 of the 16 comparable copies (75 %)". It is null while no copy has both marks.
