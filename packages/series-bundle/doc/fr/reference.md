<!-- phil-dev source-sha256=7eac3506fdcfeba6b76a9eedbe2211b43fa50cd4b9a4e8ac2fe764ee3b4859ac -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\SeriesBundle\PhilSeriesBundle` | Le bundle : sa configuration `phil_series` et ses services. |
| `Phil\SeriesBundle\Application\SeriesCatalog` | Les séries : créer, obtenir, renommer, changer le statut, annoncer un rythme, fixer l'ouverture des entrées, retirer. Service public. |
| `Phil\SeriesBundle\Application\SeriesSeasons` | Les saisons d'une série : ajouter, obtenir, lister, renommer, déplacer avant ou après, retirer. Service public. |
| `Phil\SeriesBundle\Application\SeriesEntries` | Les entrées d'une série : ajouter, obtenir, trouver, renommer, dater, déplacer avant, après ou vers une saison, retirer. Service public. |
| `Phil\SeriesBundle\Application\SeriesNavigation` | Table des matières, précédent et suivant, les entrées d'une cible, la prochaine entrée attendue. Service public. |
| `Phil\SeriesBundle\Application\ReadingTracker` | Les débuts, lectures et progression d'un membre. Service public. |
| `Phil\SeriesBundle\Application\ReaderPrivacy` | Export et effacement d'un membre. Service public. |
| `Phil\SeriesBundle\Application\SeriesJsonLd` | Les données structurées de schema.org d'une série et d'une entrée. Service public. |
| `Phil\SeriesBundle\Application\TableOfContents` | Une série, ses saisons et ses entrées par place. |
| `Phil\SeriesBundle\Application\Neighbours` | Une entrée avec celle d'avant et celle d'après. |
| `Phil\SeriesBundle\Application\ReadingProgress` | La progression d'un membre dans une série. |
| `Phil\SeriesBundle\Application\EntryProgress` | L'état d'une entrée pour un membre. |
| `Phil\SeriesBundle\Domain\ValueObject\Target` | Une cible : un type et un identifiant, et sa clé `type:id`. |
| `Phil\SeriesBundle\Domain\Enum\SeriesStatus` | En cours, en pause ou terminée. |
| `Phil\SeriesBundle\Domain\Enum\Unlock` | Comment les entrées s'ouvrent : `Open`, `Sequential`, `Drip`. |
| `Phil\SeriesBundle\Domain\Enum\EntryState` | Lue, ouverte ou verrouillée. |
| `Phil\SeriesBundle\Domain\Model\Series` | Une série : titre, statut, rythme, façon d'ouvrir. Entité `phil_series`. |
| `Phil\SeriesBundle\Domain\Model\Season` | Une saison et sa place. Entité `phil_series_season`. |
| `Phil\SeriesBundle\Domain\Model\Entry` | Une entrée : cible, titre, place, saison, date. Entité `phil_series_entry`. |
| `Phil\SeriesBundle\Domain\Model\Reading` | Un membre a lu une cible. Entité `phil_series_reading`. |
| `Phil\SeriesBundle\Domain\Model\SeriesStart` | Le jour où un membre a commencé une série. Entité `phil_series_start`. |
| `Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface` | Où les séries et les lectures sont gardées. |
| `Phil\SeriesBundle\Domain\Identifier` | Les règles et les bornes des valeurs que garde le paquet. |
| `Phil\SeriesBundle\Domain\Calendar` | Des durées ajoutées à une date sur le calendrier. |
| `Phil\SeriesBundle\Domain\Event\EntryAdded` | Une entrée a été ajoutée à une série. |
| `Phil\SeriesBundle\Domain\Event\SeriesStatusChanged` | Le statut d'une série a changé. |
| `Phil\SeriesBundle\Domain\Event\SeriesFinished` | Un membre a lu la dernière entrée d'une série. |
| `Phil\SeriesBundle\Domain\Exception\SeriesExceptionInterface` | Toutes les exceptions du paquet. |
| `Phil\SeriesBundle\Domain\Exception\InvalidSeries` | Une valeur enfreint les règles du paquet. |
| `Phil\SeriesBundle\Domain\Exception\SeriesNotFound` | Aucune série, saison ou entrée par cet identifiant, ou aucune entrée pour une cible. |
| `Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken` | Trop d'entrées ou de saisons, ou une saison retirée alors qu'elle tient des entrées. |
| `Phil\SeriesBundle\Domain\Exception\TargetNotAllowed` | Un type non accepté, une cible déjà dans la série, ou la lecture d'une cible d'aucune série. |
| `Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository` | Le magasin dans Doctrine. |
| `Phil\SeriesBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository` | Le magasin en mémoire, pour les tests. |
| `Phil\SeriesBundle\Infrastructure\Privacy\SeriesPrivacy` | Le module `series` de phil/privacy-bundle : les débuts et les lectures d'un membre exportés et effacés. Enregistré quand ce bundle est installé. |
| `Phil\SeriesBundle\Infrastructure\Follow\NotifySeriesFollowers` | Publie une activité sur la série pour phil/follow-bundle à chaque nouvelle entrée. Enregistré quand ce bundle l'est. |

| Gabarit | Rôle |
|---|---|
| `@PhilSeries/series.html.twig` | La table des matières, avec la progression du lecteur. |
| `@PhilSeries/navigation.html.twig` | Les liens précédente et suivante d'une entrée. |
| `@PhilSeries/layout.html.twig` | La mise en page du bundle. |
