<!-- phil-dev source-sha256=2660c5ca53580dee46ac73b4404afa6a67710e891d643003e3f228675bb39c8d -->
# Référence

## Le bundle

| Classe | Rôle |
|---|---|
| `PhilSearchConsoleBundle` | Le bundle et sa configuration `phil_search_console`. |

## Domaine

| Classe | Rôle |
|---|---|
| `Domain\ValueObject\PropertySettings` | Ce que la copie lit d'une propriété : son nom, la propriété, les types de recherche, les dimensions, les jours de la première copie et les lignes gardées. |
| `Domain\ValueObject\DayFigures` | Les totaux d'un jour pour un type de recherche, provisoires ou définitifs. |
| `Domain\ValueObject\Totals` | Les chiffres de plusieurs jours additionnés, la position pondérée par les impressions. |
| `Domain\Measure` | Clics, impressions, taux de clics ou position moyenne, tels qu'un widget les montre. |
| `Domain\Contract\FigureStoreInterface` | Où les chiffres copiés sont gardés. |
| `Domain\Exception\SearchConsoleBundleException` | Toute exception du bundle lui-même. |
| `Domain\Exception\InvalidSettings` | Des réglages ou des chiffres hors bornes. |
| `Domain\Exception\UnknownProperty` | Aucune propriété de la configuration n'a le nom demandé. |

## Application

| Classe | Rôle |
|---|---|
| `Application\Properties` | Les propriétés de la configuration, par nom, chacune avec son client. |
| `Application\DailyCopy` | Copie une propriété dans le magasin. |
| `Application\CopyReport` | Ce qu'une copie a fait, type de recherche par type de recherche. |
| `Application\TypeCopy` | Ce qu'une copie a fait pour un type de recherche. |
| `Application\Message\CopySearchConsole` | Demande à un *worker* de copier une propriété, par son nom. |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Infrastructure\Doctrine\DbalFigureStore` | Les chiffres dans deux tables, par Doctrine DBAL. |
| `Infrastructure\Doctrine\FigureTables` | Les deux tables. |
| `Infrastructure\Doctrine\FigureSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryFigureStore` | Les chiffres en mémoire. |
| `Infrastructure\Messenger\CopySearchConsoleHandler` | Copie la propriété que nomme un message. |
| `Infrastructure\Scheduler\CopyScheduleProvider` | L'horaire `phil_search_console`. |
| `Infrastructure\Console\CopyCommand` | `phil:search-console:copy`. |
| `Infrastructure\Reporting\SearchConsoleMetric` | Une mesure d'une propriété pour `phil/reporting-bundle`. |
| `Infrastructure\Reporting\SearchConsoleSeries` | La série d'une propriété pour `phil/reporting-bundle`. |
| `Infrastructure\Reporting\SearchConsoleDays` | Les jours de Search Console que couvre une période. |

## Services

| Service | Ce que c'est |
|---|---|
| `Phil\SearchConsoleBundle\Application\Properties` | Public. |
| `Phil\SearchConsoleBundle\Application\DailyCopy` | Public. |
| `Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface` | Alias public du magasin. |
| `phil_search_console.client.<property>` | Le `SearchConsoleClient` de la bibliothèque pour une propriété. |
| `phil_search_console.http.api`, `phil_search_console.http.tokens` | Le `SafeHttpClient` de l'API et celui du point d'émission des jetons, avec les limites de la bibliothèque. |
| `phil_search_console.clock` | L'horloge de la copie. |
| `phil_search_console.metric.<property>.<measure>`, `phil_search_console.series.<property>` | Les widgets, étiquetés `phil_reporting.metric_source` et `phil_reporting.series_source` avec leur clé. |
