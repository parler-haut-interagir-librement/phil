<!-- phil-dev source-sha256=ce3328e1e11bc6fa40435fa906f88c919a4d16319ab7a959a7feecb894b39777 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire un référentiel depuis un autre format tabulaire | Implémentez `Phil\ImportWizard\Contract\RowSource` et passez-la à `CsvFrameworkReader::fromRows()` |
| Stocker des référentiels | Stockez les compétences, les associations et l'échelle comme l'application l'entend, et reconstruisez le `Framework` |
| Stocker des évaluations | Stockez chaque `Rating` avec l'identifiant de sa personne, et donnez au calculateur les évaluations d'une personne |
| Évaluer à partir d'examens, de cours ou de badges | Construisez un `Rating` avec l'`EvidenceKind` qui convient et l'identifiant de sa source |
| Offrir d'autres échelles | Construisez un `Scale` des niveaux dont l'application a besoin |

Chaque service de la bibliothèque — `ProficiencyCalculator`, `PlanEvaluator`, `CsvFrameworkReader`,
`CaseFrameworkReader` — ne retient rien d'un appel à l'autre : une seule instance sert donc toutes les requêtes d'un
*worker*. Les valeurs sont immuables.

## Une autre source de lignes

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

Une source qui refuse son fichier lance `Phil\ImportWizard\Exception\SourceRefused` ; le lecteur la transforme en
`InvalidImport`.

## Versions d'un référentiel

Un référentiel lu de nouveau — un nouveau paquet CASE, un fichier corrigé — est un autre `Framework` du même
identifiant. Ses compétences gardent leurs identifiants ; le calculateur met de côté les évaluations des compétences
que la nouvelle version ne contient plus, et `PlanEvaluator::check()` dit quels plans en nomment une.
