# CSV import

Questions come from a CSV file through phil/import-wizard: one row per question, by its identifier.
`QuestionImportProfile::profile()` is the import profile; `QuestionImportTarget` writes the rows to the bank.

## The file

| Column | Headers also read | Holds |
|---|---|---|
| `question_id` | `id`, `identifier`, `question id`, `identifiant`, `code` | the identifier, required |
| `type` | `question type`, `kind`, `type de question` | one of the nine types, required |
| `stem` | `question`, `question text`, `text`, `énoncé`, `texte` | the stem, required; the text with gaps of a cloze question |
| `choices` | `options`, `answers`, `choix`, `réponses`, `pairs`, `items` | the choices, the pairs `premise = target`, or the items in the right order, separated by `\|` |
| `correct` | `correct answer`, `answer`, `right answer`, `bonne réponse`, `réponse`, `solution` | the right answers of the type, below |
| `tolerance` | `margin`, `marge`, `tolérance` | the tolerance of a numeric question |
| `unit` | `unité`, `units` | the unit of a numeric question, a symbol of `Unit` such as `m` or `kg` |
| `equivalent_units` | `equivalent units`, `unités équivalentes` | yes or no: a numeric question converts an answer in another unit of the same dimension |
| `draw` | `drawn`, `tirage`, `choix tirés` | how many choices each attempt shows of a single choice, two at least |
| `partial_credit` | `partial`, `partial credit`, `note partielle`, `crédit partiel` | the partial credit, the type's default when empty |
| `case_sensitive` | `case`, `casse`, `sensible à la casse` | yes or no, for a short answer and the gaps |
| `feedback` | `rétroaction`, `commentaire`, `explanation`, `explication` | the feedback |
| `stimulus` | `passage`, `shared text`, `texte commun` | the identifier of the stimulus |
| `tags` | `tag`, `étiquettes`, `étiquette`, `category`, `catégorie` | the tags, separated by `\|` |

The choices, the premises and the items get the identifiers `1`, `2`, `3`… in their order, the targets of a matching
question likewise in the order they first appear.

| Type | `correct` |
|---|---|
| `single_choice`, `multiple_choice` | the numbers of the right choices, separated by `\|`: `1` or `1\|3` |
| `true_false` | `true` or `false`, `vrai` or `faux` |
| `short_answer` | the accepted patterns, separated by `\|`, each worth all the points or `pattern=50` for 50 percent |
| `numeric` | the expected number, with a point or a comma |
| `cloze` | the texts of each gap in order, separated by `\|`, the alternatives of a gap by `;`: `blue;azure\|Paris` |
| `essay` | the guidance of the markers |
| `matching`, `ordering` | nothing: the `choices` cell says it all |

A text holding `|` cannot be written in this file: the exchange format has no such limit.

## The dry run and the import

The profile carries `QuestionRowRule`: in the dry run, each row is read as a question, and a row the bank would refuse
is refused in the preview with the cell at fault and the reason, before anything is written.

```php
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\Assessment\Import\QuestionImportTarget;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Output\RejectedRowsFile;
use Phil\ImportWizard\Plan\ImportPlanner;

$target = new QuestionImportTarget(new QuestionBank($repository));
$source = CsvRowSource::fromFile($path, limits: QuestionImportProfile::limits());
$plan = new ImportPlanner()->plan($source, QuestionImportProfile::profile(), $target);

// Show $plan->preview() and the refused rows; keep $plan->fingerprint with the confirmation.

$result = new Importer()->commit($plan, $target, $confirmedFingerprint);
$toCorrect = RejectedRowsFile::csv($plan, $result->rejections);
```

A new identifier becomes the version 1 of a question; an identifier already in the bank becomes its next version — a
corrected question, never a change in place —, and a row that does not differ from the latest version adds nothing. A
row whose type differs from the question already there is refused by the target. `RejectedRowsFile` gives the refused
rows back as a CSV file, each with its line and its errors, to correct and import again.

## Bounds

`QuestionImportProfile::limits()` gives the bounds of a file of questions: 1 MiB, 500 rows after the header and 32
cells a row. A file beyond them is refused whole by the source, before any row is planned; `CsvRowSource::fromFile()`
reads 1 MiB and one byte at most, so that a larger file never fills the memory. Each column bounds its
cells too: an identifier of 64 characters, a stem, a feedback and a `correct` cell of 10,000, a `choices` cell of
20,000, the tags of 1,500.

A profile read back from JSON names the rule: pass `[QuestionRowRule::class]` to `ImportProfile::fromJson()`.
