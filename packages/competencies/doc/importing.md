# Importing

## The CSV format

```csv
id,parent,code,name,description,url,rule
info,,1,Information literacy,,,at-least:1
browse,info,1.1,Browse the web,"Opens pages, follows links",https://frameworks.example/c/browse,
search,info,1.2,Search for information,,,
```

One competency a row, under a header that names its columns:

| Column | Accepted headers | Content |
|---|---|---|
| `id` (required) | `id`, `identifier`, `identifiant` | the stable identifier |
| `name` (required) | `name`, `nom`, `statement`, `énoncé`, `title`, `titre` | the name |
| `parent` | `parent`, `parent id`, `parent identifier`, `parent identifiant` | the identifier of the parent; empty for a root |
| `code` | `code`, `human coding scheme` | the code people read |
| `description` | `description`, `full statement` | the description |
| `url` | `url`, `uri`, `adresse` | an absolute web address |
| `rule` | `rule`, `aggregation`, `règle`, `cumul` | `all`, `at-least:N` or `manual`; `all` when empty |

Headers are read in any case, with spaces, `_` or `-` alike. A row may come before its parent; siblings keep the order
of the file; a blank row is skipped; cells are trimmed.

```php
use Phil\Competencies\Import\CsvFrameworkReader;

$framework = new CsvFrameworkReader()->fromString($csv, 'digital-skills', 'Digital skills', $scale, '2026');
```

The file is read by phil/import-wizard: a byte order mark dropped, the encoding checked, the delimiter detected —
comma, semicolon, tab —, quoted cells over several lines. The bounds are 8 MiB, 10 000 rows and 16 columns by default;
pass other `SourceLimits` to the constructor. `fromRows()` reads any `RowSource`, the CSV source of phil/import-wizard
or an adapter of another format.

The reading is strict: `InvalidImport` refuses the whole file, with the line at fault, for a missing header, an unknown
or repeated column, a missing `id` or `name` column, a row with more cells than the header, a cell with text after its
closing quote, a refused value, and a tree that is not one.

## The CASE package

```php
use Phil\Competencies\Import\CaseFrameworkReader;

$result = new CaseFrameworkReader()->read($json, $scale);

$result->framework;   // the framework, of origin Origin::Case
$result->skipped;     // ['association type "exemplar"' => 12, …]
```

The reader takes the JSON a CASE server gives for a `CFPackage`, bare or under a `CFPackage` key:

| CASE | Framework |
|---|---|
| `CFDocument` `identifier`, `title`, `version`, `uri` | the framework's identifier, title, version and URL |
| `CFItem` `identifier` | the competency's identifier |
| `CFItem` `abbreviatedStatement`, or `fullStatement` without it | the name |
| `CFItem` `fullStatement`, when an abbreviated statement names the item | the description |
| `CFItem` `humanCodingScheme`, `uri` | the code and the URL |
| `isChildOf` association | the parent; the document as destination makes a root |
| `sequenceNumber` of the `isChildOf` association | the order of siblings, then the order of the package |
| `isRelatedTo`, `precedes`, `isPeerOf`, `isPartOf`, `exactMatchOf`, `replacedBy` | an association |

What the model does not hold is set aside and counted by reason, never guessed: another association type, an
association to a node outside the items of the package, a second parent of an item, a URL that is not an absolute web
address. Every competency gets the rule `all`; the scale is the one the application gives.

`InvalidImport` refuses the whole package, with the JSON Pointer of the member at fault, when it is larger than its
bound — 32 MiB by default, a constructor argument —, not JSON, deeper than 32 levels, without its document, with more
than 10 000 items or 200 000 associations, with a member of the wrong type, with an item given twice, or with a tree
that is not one.
