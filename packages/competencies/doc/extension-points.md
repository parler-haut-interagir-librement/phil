# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read a framework from another tabular format | Implement `Phil\ImportWizard\Contract\RowSource` and pass it to `CsvFrameworkReader::fromRows()` |
| Store frameworks | Store the competencies, associations and scale as the application sees fit, and build the `Framework` again |
| Store ratings | Store each `Rating` with the identifier of its person, and give a person's ratings to the calculator |
| Rate from assessments, courses or badges | Build a `Rating` with the matching `EvidenceKind` and the identifier of its source |
| Offer other scales | Build a `Scale` of the levels the application needs |

Every service of the library — `ProficiencyCalculator`, `PlanEvaluator`, `CsvFrameworkReader`, `CaseFrameworkReader`
— keeps nothing from one call to the next, so that one instance serves every request of a worker. The values are
immutable.

## Another source of rows

```php
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Source\SourceRow;

final readonly class SpreadsheetRows implements RowSource
{
    public function __construct(private Sheet $sheet)
    {
    }

    public function headers(): array
    {
        return $this->sheet->firstRow();
    }

    public function rows(): iterable
    {
        foreach ($this->sheet->rowsAfterTheFirst() as $line => $cells) {
            yield new SourceRow($line, $cells);
        }
    }
}

$framework = new CsvFrameworkReader()->fromRows(new SpreadsheetRows($sheet), 'digital-skills', 'Digital skills', $scale);
```

A source that refuses its file throws `Phil\ImportWizard\Exception\SourceRefused`; the reader turns it into
`InvalidImport`.

## Versions of a framework

A framework read again — a new CASE package, a corrected file — is another `Framework` with the same identifier. Its
competencies keep their identifiers; the calculator sets aside the ratings of competencies the new version no longer
holds, and `PlanEvaluator::check()` tells which plans name one.
