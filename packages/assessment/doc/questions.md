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
| `numeric` | `NumericInteraction`, a `Decimal`, its tolerance and its `Unit` if any | a decimal, with a point or a comma, and a unit for a question that has one | all or nothing |
| `matching` | `MatchingInteraction`, 2 to 30 premises and 2 to 30 targets | the target of each premise, by identifier | all or nothing, per part |
| `ordering` | `OrderingInteraction`, 2 to 30 items in the right order | every item identifier once, in an order | all or nothing, per part, transitions |
| `cloze` | `ClozeInteraction`, a text with 1 to 30 `[[id]]` gaps, each a `Gap` | the text of each gap, by identifier | all or nothing, per part |
| `essay` | `EssayInteraction`, a length and the guidance of the markers | a non-empty text up to its length | per part, the mark given by hand |

The first partial credit of a type is its default. A question declaring one its type does not accept is refused with
an `InvalidQuestion`.

An ordering question marked per part counts the items at their right position; marked by `transitions`, it counts the
pairs of consecutive items that follow each other as in the right order, wherever the pair stands, out of one fewer
than the items. For "write, revise, print, hand out", the answer "print, hand out, write, revise" keeps two transitions
out of three, where per part it would have none: the step `ordering.transitions` gives the positions of the pairs kept,
for a screen to mark them.

### Units of a numeric question

A numeric question may name the `Unit` of its expected number: `mm`, `cm`, `dm`, `m`, `km` for a length, `mg`, `g`,
`kg`, `t` for a mass, `ms`, `s`, `min`, `h`, `d` for a time, `mL`, `cL`, `dL`, `L` for a volume, the litre also in lower
case. An answer may then follow its number with a unit, `150 cm`; without one, it is in the question's. With
`equivalentUnits`, an answer in another unit of the same dimension is converted exactly before it is compared, and the
step `numeric.converted` shows the conversion: for 1.5 m, `150 cm` earns the points and `15 cm` shows `0.15 m`. An
answer in a unit of another dimension earns nothing with the step `numeric.dimension`, and one in another unit the
question does not admit with `numeric.unit_refused`. An unknown unit is refused with `answer.unknown_unit`. Temperatures
are left out: their scales do not share a zero.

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
question and the items of an ordering question come in the order of a seed — `Attempt::seedFor()`, the attempt's
identifier with the question's —, the same on every page of the attempt, and an ordering question is never shown in
its right order. Two questions whose choices share identifiers are not ordered nor drawn alike.

### Drawing the choices of a single choice

A single choice may keep a pool of wrong choices and show each attempt only some of them: `draw` is how many choices
an attempt shows, two at least, the right one always among them, the wrong ones drawn by the attempt's seed and shown
in the author's order. `shown()` gives the choices of a seed; `answerShown()` reads an answer as `answer()` does, and
refuses with `answer.unknown_choice` a choice the attempt was not shown. A multiple choice does not draw.

A pool smaller than the draw shows every choice: `drawShortfall()` gives a `DrawShortfall` — the choices available and
the number asked —, for the author to fix the question before an attempt shows it.

`solution()` gives the expected answers, shown once the answer is final. An essay's guidance is for its markers and is
in neither.
