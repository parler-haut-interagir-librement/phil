# Questions

A `Question` is one version of a question of the bank: its identifier, its version, its stem, its `Interaction` — the
type, the options and the expected answers —, the feedback shown once it is answered, the stimulus it shares, and up to
20 tags. Identifiers are 1 to 64 lower-case letters, digits, `_`, `.` and `-`; texts are UTF-8 with bounded lengths.

## The nine types

The vocabulary follows the interactions of QTI 3.0, used as a checklist; the format of the library is its own.

| Type | Interaction | The answer it reads | Partial credit it declares |
|---|---|---|---|
| `single_choice` | `ChoiceInteraction`, 2 to 50 choices, one right | one choice identifier | all or nothing |
| `multiple_choice` | `ChoiceInteraction` with `multiple` | a list of choice identifiers, kept once in the question's order | all or nothing, right minus wrong |
| `true_false` | `TrueFalseInteraction` | `true` or `false` | all or nothing |
| `short_answer` | `ShortAnswerInteraction`, 1 to 20 `AnswerPattern` | a text up to its length, 200 by default | all or nothing, per part |
| `numeric` | `NumericInteraction`, a `Decimal` and its tolerance | a decimal, with a point or a comma | all or nothing |
| `matching` | `MatchingInteraction`, 2 to 30 premises and 2 to 30 targets | the target of each premise, by identifier | all or nothing, per part |
| `ordering` | `OrderingInteraction`, 2 to 30 items in the right order | every item identifier once, in an order | all or nothing, per part |
| `cloze` | `ClozeInteraction`, a text with 1 to 30 `[[id]]` gaps, each a `Gap` | the text of each gap, by identifier | all or nothing, per part |
| `essay` | `EssayInteraction`, a length and the guidance of the markers | a non-empty text up to its length | per part, the mark given by hand |

The first partial credit of a type is its default. A question declaring one its type does not accept is refused with
an `InvalidQuestion`.

## Reading an answer

`Interaction::answer()` reads what a form or a document sends and returns an `Answer` of the shape the question
expects, or throws an `InvalidAnswer` whose `reason` is a short code a screen translates — `answer.unknown_choice`,
`answer.not_a_number`, `answer.too_long`… —, never the answer itself. Only an answer the question read is marked.

- A **short answer** is compared once its ends are trimmed, its other spaces collapsed, and its case folded unless the
  question keeps it. In a pattern, `*` stands for any text, three times at most; the rest is literal. The answer gets
  the share of the best pattern it matches, in percent.
- A **number** is read as an exact decimal and compared to the expected one within the tolerance, both ends included:
  3.14 with a tolerance of 0.01 accepts 3.13 to 3.15.
- A **gap** accepts 1 to 10 texts, compared as a short answer is, without wildcards.

## Partial credit

| Partial credit | Share of the points |
|---|---|
| `all_or_nothing` | all for a fully right answer, none otherwise |
| `per_part` | the pairs, positions or gaps right out of their number; the percent of the pattern matched; the mark given by hand |
| `right_minus_wrong` | the right choices chosen minus the wrong ones, out of the right ones, never below zero |

## Stimuli

A `Stimulus` is a text several questions share — a passage, a table, a case —, shown once above them. A question names
its stimulus by identifier; the attempt keeps the version of the stimulus it showed, as it keeps the question's.

## What a screen shows

`presentation()` gives what a screen shows before the answer is final: the choices, the premises and the targets, the
items to order, the text cut at its gaps, the lengths. It never holds the expected answers. The targets of a matching
question and the items of an ordering question come in the order of a seed — the attempt's identifier —, the same on
every page of the attempt, and an ordering question is never shown in its right order.

### Drawing the choices of a single choice

A single choice may keep a pool of wrong choices and show each attempt only some of them: `draw` is how many choices
an attempt shows, two at least, the right one always among them, the wrong ones drawn by the attempt's seed and shown
in the author's order. `shown()` gives the choices of a seed; `answerShown()` reads an answer as `answer()` does, and
refuses with `answer.unknown_choice` a choice the attempt was not shown. A multiple choice does not draw.

A pool smaller than the draw shows every choice: `drawShortfall()` gives a `DrawShortfall` — the choices available and
the number asked —, for the author to fix the question before an attempt shows it.

`solution()` gives the expected answers, shown once the answer is final. An essay's guidance is for its markers and is
in neither.
