# Reference

Every public type, relative to `Phil\SearchQuery`. Those of `Reading`, marked `@internal` in the code, are not part of
the API.

## Reading

| Type | Role |
|---|---|
| `QueryParser` | `parse()` gives the `Query` of a typed text. |
| `Syntax` | The fields and whether labels are read; `field()`, `nearest()`. |
| `Field` | A field: `text()`, `choice()`, `flag()`, `number()`, `date()`, `path()`; `named()`, `spelled()`, `single()`; `choices()`, `choiceSpelled()`, `maxValues()`, `accepts()`. |
| `FieldKind` | `Text`, `Choice`, `Flag`, `Number`, `Date`, `Path`. |
| `ParserLimits` | The bounds of a text, with their `MAX_*` constants; `PROBLEMS`, `SUGGESTIONS`. |

## The query

| Type | Role |
|---|---|
| `Query` | `clauses`, `problems`; `texts()`, `plainText()`, `filters()`, `labels()`, `selection()`, `option()`; `isEmpty()`, `isComplete()`, `onlyExcludes()`; `with()`, `without()`; as a string, the text to type. |
| `Clause` | What a `Text`, a `Filter` and a `Label` share: `excluded`, `span`, `write()`. |
| `Text` | A word or a phrase: `word()`, `phrase()`; `text`, `phrase`. |
| `Filter` | A `field` and its `values`. |
| `Label` | A `name`, an `operator` and a `value`; `number()`. |
| `LabelOperator` | `Equal`, `Different`, `Less`, `AtMost`, `More`, `AtLeast`, `Contains`; `isOrdering()`. |
| `Selection` | What is asked of a field: `all`, `any`, `none`; `isEmpty()`. |

## Values

| Type | Role |
|---|---|
| `Value\FilterValue` | The interface of them all: `write()`. |
| `Value\TextValue` | The `text` of a text, a choice or a path. |
| `Value\FlagValue` | `on`. |
| `Value\NumberRange` | `min`, `max`, `minExcluded`, `maxExcluded`; `exactly()`, `between()`, `atLeast()`, `moreThan()`, `atMost()`, `lessThan()`; `contains()`. |
| `Value\DateRange` | `from`, `to`; `on()`, `between()`, `since()`, `until()`; `startsAt()`, `endsBefore()`, `contains()`. |

## Problems

| Type | Role |
|---|---|
| `Problem` | A `kind`, a `span`, the `text` typed there, the `parameters` of its message; `message()`, `DOMAIN`. |
| `ProblemKind` | Why, each the key of a message; `leavesOut()`, `english()`. |
| `Span` | A place: `offset` and `length` in characters, `utf16Offset` and `utf16Length` for a browser; `of()`. |

## Exceptions

A typed text throws none of them.

| Type | Thrown when |
|---|---|
| `Exception\SearchQueryException` | the interface of them all |
| `Exception\InvalidSyntax` | a field or a syntax is declared wrongly |
| `Exception\InvalidLimits` | a bound of `ParserLimits` is out of range |
| `Exception\InvalidClause` | a clause or a value is built that no typed text could give |
