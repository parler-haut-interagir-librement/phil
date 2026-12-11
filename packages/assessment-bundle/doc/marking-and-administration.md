# Marking and administration

## The markers' pages

| Route | Path | Who | What |
|---|---|---|---|
| `phil_assessment_grading` | `GET /grading/{assessment}` | `phil_assessment.grade` | The ended attempts with their totals and what waits for a mark, and the statistics of the questions |
| `phil_assessment_grading_attempt` | `GET /grading/attempt/{id}` | `phil_assessment.grade` | An attempt, each essay with its guidance and a form for its mark and comment |
| `phil_assessment_grading_mark` | `POST /grading/attempt/{id}` | `phil_assessment.grade` | Gives an essay its mark, from 0 to its points, once the attempt ended |

The statistics are read from the 500 latest ended attempts with no answer waiting: the facility and the discrimination
of each version of a question, and a badge on the questions that distinguish too little. A mark is written as a decimal,
with a point or a comma; a mark out of range is said and refused.

## The administration of the bank

| Route | Path | Who | What |
|---|---|---|---|
| `phil_assessment_bank` | `GET /admin` | `phil_assessment.manage` | The latest version of each question, 100 a page, the assessments, and the import form |
| `phil_assessment_bank_question` | `GET /admin/question/{id}` | `phil_assessment.manage` | Every version of a question, the latest first, each saying when its pool of choices falls short of its draw |
| `phil_assessment_bank_assessment` | `GET /admin/assessment/{id}` | `phil_assessment.manage` | An assessment, its questions, and the accommodations of its people |
| `phil_assessment_bank_accommodation` | `POST /admin/assessment/{id}/accommodation` | `phil_assessment.manage` | Gives a person extra minutes and extra tries |
| `phil_assessment_bank_import` | `POST /admin/import` | `phil_assessment.manage` | Imports a document, or previews a CSV file |
| `phil_assessment_bank_confirm` | `POST /admin/import/confirm` | `phil_assessment.manage` | Imports the CSV file previewed |

### Importing a document

A document of the exchange format `phil-assessment/1` is imported whole: each stimulus and question saved as a new
version when it differs from the latest, each assessment replaced. A document that cannot be read, or a question that
would change the type of one in the bank, is refused with the path of its fault, and nothing of it is kept but what was
saved before the fault. The command `phil:assessment:import <file>` does the same.

### Importing a CSV file

A CSV file of questions, 1 MiB, 500 rows and 32 cells a row at most, is first previewed: the new questions, the new
versions and the refused rows, each with its line and the cell at fault. A file sent larger than 1 MiB is refused with
413 before it is read, and a file read is never read past 1 MiB and one byte; a file that did not arrive whole is
refused with 422 before it is read. A request larger than PHP's `post_max_size`, which arrives without its fields, is
refused with 413 too. Each refusal is said in the language of the page. The import writes the file as previewed, and refuses it when the
bank changed since. The refused rows come back as a CSV file to correct and import again. The columns are those of
phil/assessment's CSV import.

### Accommodations

An accommodation gives one person extra minutes, up to a day, and extra tries per question in interactive mode, up to
ten. It counts for the attempts started after it.
