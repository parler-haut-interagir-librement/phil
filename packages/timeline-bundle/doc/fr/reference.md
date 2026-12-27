<!-- phil-dev source-sha256=a16936c16d508c7d8250fde205407da12abe6e1d436a9f3bb18e831c66b882be -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\TimelineBundle\PhilTimelineBundle` | Le bundle : sa configuration `phil_timeline` et ses services. |
| `Domain\FuzzyDate` | Une date à la minute, au jour, au mois, à la saison, à l'année, à la décennie ou au siècle, avec son qualificatif ; son texte, ses minutes, son ordre. |
| `Domain\Precision` | Ce qu'on connaît d'une date, de `Century` à `Minute`. |
| `Domain\Season` | Une saison par son code EDTF, au nord ou au sud, et les mois qu'elle couvre. |
| `Domain\Qualifier` | `Exact`, `Circa`, `Before` (au plus tard) ou `After` (au plus tôt). |
| `Domain\Rules` | Les règles des identifiants, des textes et des adresses. |
| `Domain\ValueObject\Entry` | Une entrée datée : identifiant, titre, date, fin, fil, résumé, adresse, lieu. |
| `Domain\ValueObject\Era` | Une période d'une ligne du temps, de tous les fils ou d'un seul. |
| `Domain\ValueObject\Thread` | Un fil d'une ligne du temps, identifiant et libellé. |
| `Domain\ValueObject\Place` | Le lieu d'une entrée, avec ou sans coordonnées. |
| `Domain\ValueObject\Timeline` | Une ligne du temps : nom, titre, sources, fils, ères, nombre maximal d'entrées montrées. |
| `Domain\Contract\EntrySourceInterface` | Une source d'entrées, sous son nom. |
| `Domain\Contract\EntryStoreInterface` | Le magasin des entrées saisies à la main. |
| `Domain\Exception\InvalidDate`, `InvalidTimeline`, `TimelineNotFound` | Une date non lue, une valeur qui enfreint une règle, une ligne du temps non déclarée ; toutes `TimelineExceptionInterface`. |
| `Application\Chronology` | Lit les sources d'une ligne du temps et met ses entrées en ordre ; `view()` et `chronicle()`. |
| `Application\TimelineCatalog` | Les lignes du temps déclarées, par nom. |
| `Application\TimelineView` | Une ligne du temps à montrer : ses éléments en ordre, par ère (`$eras`, `$loose`), par fil (`$lanes`), `$truncated`. |
| `Application\Item`, `EraSection`, `Lane` | Une entrée avec sa source et son fil ; une ère et ses éléments ; un fil et ses éléments. |
| `Application\ChronicleView`, `PlaceEntries` | La ligne du temps par lieu ; un lieu et ses éléments. |
| `Application\StoredEntries` | La source `entered`, par-dessus le magasin. |
| `Application\DateWriter` | Dit une date ou un intervalle dans une langue. |
| `Application\Texts` | Les textes du domaine `phil_timeline`, du traducteur ou des catalogues du bundle. |
| `Infrastructure\Memory\InMemoryEntryStore` | Le magasin `memory`. |
| `Integration\Doctrine\DbalEntryStore` | Le magasin `doctrine`, sur Doctrine DBAL. |
| `Integration\Doctrine\TimelineTables` | La table du magasin, sous son préfixe. |
| `Integration\Doctrine\TimelineSchemaListener` | Ajoute cette table au schéma que génère l'ORM. |
| `Integration\Doctrine\Exception\StoredEntryUnreadable` | Une ligne de la table qui contient une valeur que le bundle n'écrit pas. |
| `Integration\Twig\TimelineExtension` | `timeline()`, `timeline_view()`, `timeline_span()`, `timeline_text()`, `timeline_date`. |
| `Integration\Twig\ChronicleExtension` | `timeline_chronicle()`, `timeline_chronicle_view()`, avec `chronicle: true`. |

## Services

| Service | Public | |
|---|---|---|
| `Application\Chronology` | oui | |
| `Application\TimelineCatalog` | oui | |
| `Application\DateWriter` | oui | |
| `Domain\Contract\EntryStoreInterface` | oui | Avec `store` à `doctrine` ou `memory` |
