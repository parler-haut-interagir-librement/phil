# Storage and privacy

## The tables

| Table | Holds | Key |
|---|---|---|
| `phil_assessment_questions` | each version of a question, as the fields of the exchange format, with its type and its instant | identifier, version |
| `phil_assessment_stimuli` | each version of a stimulus | identifier, version |
| `phil_assessment_assessments` | each assessment, as the fields of the exchange format | identifier |
| `phil_assessment_accommodations` | the extra seconds and tries of a person at an assessment | assessment, person |
| `phil_assessment_attempts` | each attempt as the fields of the stored attempt, with its assessment, person, number among the person's attempts, revision, start, deadline, end and end reason | identifier; assessment, person, number unique |

The instants are `datetime_utc_immutable` columns. On MySQL and MariaDB the keys and identifiers are stored with the
`utf8mb4_bin` collation, so that they compare byte by byte, as PostgreSQL and SQLite compare them. The key of the
versions refuses a version written twice: two corrections saved at once never overwrite each other.

With the ORM, `AssessmentSchemaListener` adds the tables to the schema it generates for the configured connection:
`doctrine:migrations:diff` writes their migration and `doctrine:schema:validate` keeps them. Without it, the application
adds `AssessmentTables::configure($schema, $platform)` to its own schema.

## The revisions of an attempt

An attempt is written over the revision read, `… WHERE id = ? AND revision = ?`, which the database runs atomically.
Of two requests that change the same attempt at once — two tabs, a double click —, the second reads the attempt again
and applies its answers to it; after three refusals the page says the attempt changed elsewhere.

A new attempt carries its number among the person's attempts at the assessment, the count read plus one, and the
assessment, the person and the number are unique together. Of two requests that start an attempt at once, the second
meets the key, reads the attempts again and resumes the one the first added: the person never gets more attempts than
the assessment allows.

## Personal data

An attempt names its person by the identifier the application gives them and holds their answers, their certainties
and the marks given by hand, with their instants; an accommodation names its person too. Nothing else of the person is
stored: no address, no IP address.

With phil/privacy-bundle, `AssessmentPrivacy` implements its `PersonalDataExporter` and `PersonalDataEraser` contracts
as the module `assessment`: the export gives each attempt as the stored attempt and each accommodation; the erasure
deletes them. The statistics of the questions read only the attempts that remain.
