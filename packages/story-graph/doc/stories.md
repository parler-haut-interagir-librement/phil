# Stories and readings

## The model

A `Story` holds its identifier, its revision, an optional title, the node a reading starts at, its nodes in the order
the author gave them, and its variables with their initial values.

| Type | Holds |
|---|---|
| `Node` | An identifier, a kind (`NodeKind::Passage` or `NodeKind::Ending`), a body, an optional title, tags, choices, effects applied on entry, and the outcome of an ending |
| `Choice` | An identifier unique in its node, a label, a target node, an optional condition, and its `once`, `whenLocked` and `fallback` settings, and effects applied when it is taken |
| `Effect` | `Effect::set($variable, $value)` or `Effect::add($variable, $integer)` |

The body is the author's text — Markdown, UJO (Universal JSON Output) as JSON, or plain text — kept as given. The
library neither renders nor sanitises it: the page that shows it escapes or renders it as it would any text an author
wrote.

### Names

| Name | Shape |
|---|---|
| Node identifier | Up to 200 bytes of UTF-8, no control character, no white space at either end, none of `[`, `]`, `{`, `}`, `\|`, `\`, `->`, `<-` — the name of a Twee passage, such as `The dark cave` |
| Choice identifier, variable name, outcome | A letter, then up to 63 letters, digits, `_`, `.` or `-` |
| Tag | One word of up to 64 bytes, without `[`, `]`, `{`, `}` or `\` |
| Story identifier | A letter or a digit, then up to 127 letters, digits, `_`, `.`, `:` or `-`; a UUID fits |
| Revision | 1 to 64 printable ASCII characters without space; `1` by default |
| Title, label | One line of 1 to 1,024 bytes |

A variable holds an integer between −2⁵³ + 1 and 2⁵³ − 1, a boolean, or a text of up to 1,024 bytes; its kind is that
of its initial value.

### What a story refuses

The constructor refuses, with `Exception\InvalidStory`: two nodes with one identifier, a start or a choice target the
story does not hold, an ending with choices, an outcome on a passage, two choices or two tags with one name in a node,
an effect on a variable the story does not declare, a set of another kind, an add to a variable that is not an
integer. Past a bound of its `Limits` it throws `Exception\LimitExceeded`. A story that passes may still be badly
shaped — a passage without a way out, a node nobody reaches —: that is what [the checker](checking.md) reports.

## Conditions

A condition is a `Phil\Rules\Rule`. It reads facts, which `ReadingFacts` gives from the reading, then from the
application:

| Fact | Value |
|---|---|
| `var.<name>` | The value of a variable the story declares |
| `visits.<node>` | How many times the reader entered the node, 0 when never |
| `story.node` | The identifier of the current node |
| `story.turns` | The number of choices taken |
| any other name | Asked of the facts the application passes, such as `quiz.score` or `enrolment.date` |

The names under `var.`, `visits.` and `story.` are never asked of the application, so it cannot shadow the reading. A
fact name of `phil/rules` is an identifier — letters, digits, `_`, `.`, `:`, `/` and `-` — so `visits.<node>` reads
only nodes whose identifiers have that shape, such as `case-2`, not `The dark cave`. A condition may use every built-in
type of `phil/rules` and every type the application registers in the `ConditionTypes` it reads stories with.

```json
{"version": 1, "condition": {"all": [
    {"type": "fact.compare", "operands": {"fact": "var.score", "operator": "gte", "value": 3}},
    {"type": "fact.compare", "operands": {"fact": "quiz.score", "operator": "gte", "value": 80}}
]}}
```

## The navigator

`Navigator` moves a reading through a story; it keeps no state.

| Method | Gives |
|---|---|
| `start($story)` | A reading at the start, with the initial variables and the effects of the start applied |
| `choices($story, $reading, $facts = null)` | The `ChoiceOption`s the reader sees |
| `choose($story, $reading, $choiceId, $facts = null)` | The reading after the choice |
| `current($story, $reading)` | The node the reading stands on |
| `isFinished($story, $reading)` | Whether that node is an ending |
| `adopt($story, $reading)` | A reading of an earlier revision, brought to this one |

### The choices a reader sees

In the order of the node:

1. a once-only choice already taken in this reading is left out;
2. a choice whose condition fails is locked: left out when its `whenLocked` is `Hide`, the default, listed with
   `open: false` and the condition's `Result` when it is `Show` — `Result::explanation()` gives the leaves that failed,
   for « read the case first »;
3. a fallback choice is listed only when no other choice is open.

An ending gives no choice.

### Taking a choice

`choose()` applies the choice's effects, enters its target — counting the visit, keeping the once-only choice as used,
adding a `Step` to the history — and applies the target's effects. Effects run in their order; an add saturates at the
integer bound. It throws `Exception\ChoiceUnavailable` with a stable `reason`:

| Reason | When |
|---|---|
| `choice.unknown` | The node holds no such choice |
| `choice.locked` | Its condition fails |
| `choice.used` | It may be taken once and was |
| `choice.fallback` | It is a fallback and another choice is open |
| `reading.ended` | The reading stands on an ending |

## Readings

A `Reading` holds the story identifier, the revision, the current node, the variables, the visits of each node, the
once-only choices used, the number of choices taken and the latest steps — at most `Limits::$maxHistory`, 500 by
default, the oldest dropped first. It holds no identifier of a person: the application stores it beside the learner or
the player, in a column or through `Json\ReadingCodec`. A reading is a value: every step gives a new one.

## Revisions

A story's revision names its version: a counter, a date, or the fingerprint `Json\StoryWriter::fingerprint()` gives. A
reading keeps the revision it was read on, and `choices()`, `choose()` and `current()` refuse, with
`Exception\InvalidReading`, a reading of another story or of another revision. `adopt()` brings a reading of an
earlier revision to the story as it is:

- the variables the story no longer declares are dropped, new ones take their initial value, and a variable whose kind
  changed is reset;
- the visits of removed nodes, and the used choices that are removed or no longer once-only, are forgotten;
- the current node, the turns and the history are kept.

A reading standing on a node the story no longer holds is refused: the application starts it again, or moves it to a
node of its choosing by building a `Reading`.
