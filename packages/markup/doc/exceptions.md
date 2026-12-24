# Exceptions

Every exception of the library implements `Phil\Markup\Exception\MarkupException`.

| Exception | Extends | Thrown when |
|---|---|---|
| `InputTooLarge` | `InvalidArgumentException` | A source is longer than the ceiling of the reader or of `DefaultCompiler` it is given to — `maxBytes`, 1 MiB by default, 4 MiB for UJO —, or an HTML longer than the ceiling of the purifier — `maxBytes`, 4 MiB by default —; `$bytes` and `$limit` say both lengths |
| `InputTooComplex` | `InvalidArgumentException` | A Markdown source holds more lines than the budget of its reader — `maxLines`, 100,000 by default —, or the tables of a source more cells than the budget of its reader or of `DefaultCompiler` — `maxTableCells`, 16,384 by default —, or the variables of a BBCode or wiki source expand to more bytes than the ceiling of its reader, `maxBytes`, or a Markdown or BBCode source makes more nodes than `maxNodes`, 32,768 by default, or the document of a source passes a limit of `phil/ujo`; `$budget` names the budget, `lines`, `cells`, `expansion`, `nodes` or `document`, and `$limit` its value |
| `InvalidSource` | `InvalidArgumentException` | A UJO source is not JSON, breaks the structure of a document, or holds a block of no known type or whose data breaks its type |
| `MissingExtension` | `LogicException` | `AmmoniaPurifier::defaultPolicies()` is called where the `ammonia` extension of PHP is not loaded; `$extension` names it |
| `UnknownFormat` | `InvalidArgumentException` | A compiler is asked a format no reader knows; or an add-on gives `DefaultCompiler` a name that is already a format, or not 1 to 16 lower-case letters, digits and hyphens starting with a letter |

The message names the format and what is wrong, for example `The ujo source cannot be read: …`, followed by the
message of `phil/ujo`, which is kept as the previous exception. `UnknownFormat` names the format and the formats the
compiler knows, `The format "textile" is not known; use one of: markdown, html, …`, and keeps them in `$known`.

The readers of the formats people write — Markdown, BBCode, the wikis — never throw on what a source says, but for its
budgets: any text is a document, and a construct that is not well formed is text. `DefaultCompiler::compile()` and
`compileFor()` throw `InvalidSource` for the `ujo` format only; HTML and plain text never throw either.

Every reader, and `DefaultCompiler` in every format, refuses a source longer than its ceiling by `InputTooLarge`,
`The input is 1048577 bytes long, above the limit of 1048576 bytes.`, before it reads a byte of it: a source is never
cut to fit. See [The ceiling of a source](analyser.md#the-ceiling-of-a-source). Every purifier refuses an HTML longer
than its ceiling the same way, before a sanitizer sees it: see
[The ceiling of an HTML purified](reference.md#the-ceiling-of-an-html-purified). The Markdown reader refuses a source
holding more lines than its budget by `InputTooComplex`, `The input holds more than 100000 lines.`, before it builds
them: see [The budget of lines of Markdown](analyser.md#the-budget-of-lines-of-markdown). Every reader of a format
with tables refuses a source whose tables hold more cells than its budget by `InputTooComplex`,
`The tables of the input hold more than 16384 cells.`, as soon as it counts one too many: see
[The budget of table cells](analyser.md#the-budget-of-table-cells). Every reader of BBCode or of a wiki refuses a source
whose variables, every use counted, expand to more bytes than its ceiling by `InputTooComplex`,
`The variables of the input expand to more than 1048576 bytes.`, before the use one too many is copied: see
[The budget of variables](analyser.md#the-budget-of-variables).
