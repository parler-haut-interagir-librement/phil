<!-- phil-dev source-sha256=d429c6adf0afa17448e05bce568cb3dfb11ba2fe844d6a46a7bfa9e5a01ff8c8 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\RoadmapBundle\PhilRoadmapBundle` | Le bundle : sa configuration `phil_roadmap` et ses services. |
| `Application\Roadmap` | Planifie, révise, déplace, livre, abandonne, rouvre et supprime des éléments. |
| `Application\Links` | Lie des idées aux éléments, lit les idées d'un élément et l'élément d'une idée, tient les comptes au pas. |
| `Application\RoadmapPages` | Les colonnes, les éléments livrés et abandonnés, un élément, si un membre modifie. |
| `Application\RoadmapMaintenance` | Relit les comptes d'un tableau, oublie un membre effacé. |
| `Application\RoadmapDesk` | Ce que les services partagent : le magasin, la politique, les idées, la synchronisation. |
| `Application\IdeaStatusSync` | Donne aux idées liées le statut de leur élément, quand `sync_idea_statuses` est activé. |
| `Application\Contract\RoadmapPolicyInterface` | Qui modifie la feuille de route d'un tableau. |
| `Domain\Model\RoadmapItem` | Un élément : tableau, titre, résumé, colonne, état, compte, version, raison. |
| `Domain\Model\IdeaLink` | Une idée liée à un élément, dont l'idée est la clé. |
| `Domain\Enum\Horizon` | Les colonnes `now`, `next` et `later`. |
| `Domain\Enum\ItemState` | `open`, `shipped` ou `dropped`. |
| `Domain\Identifier` | Les règles des valeurs gardées : membres, identifiants, tableaux, titres, textes, versions, adresses, pages. |
| `Domain\Contract\RoadmapRepositoryInterface` | Où les éléments et les liens sont gardés. |
| `Domain\Event\*` | `ItemPlanned`, `ItemRevised`, `ItemMoved`, `ItemShipped`, `ItemDropped`, `ItemReopened`, `ItemDeleted`, `IdeaLinked`, `IdeaUnlinked`. |
| `Domain\Exception\RoadmapExceptionInterface` | Toutes les exceptions du paquet : `InvalidRoadmapItem`, `ActionNotAllowed`, `RoadmapItemNotFound`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Doctrine\DoctrineRoadmapRepository` | Le magasin Doctrine, deux tables. |
| `Infrastructure\Memory\InMemoryRoadmapRepository` | Le magasin en mémoire, pour les tests. |
| `Infrastructure\Policy\ConfiguredRoadmapPolicy` | Les éditeurs nommés dans la configuration. |
| `Infrastructure\Listener\IdeaEventsListener` | Suit les appuis, fusions et suppressions de phil/ideas-bundle. |
| `Integration\Notifications\NotifyIdeaAuthors` | Avise les auteurs des idées liées par phil/notifications-bundle. Enregistré quand ce bundle l'est. |
| `Integration\Notifications\RoadmapItemSubjects` | Nomme l'élément d'une notification, avec l'adresse de sa page. Enregistré avec `NotifyIdeaAuthors`. |

## Services

| Service | Public |
|---|---|
| `Phil\RoadmapBundle\Application\Roadmap` | oui |
| `Phil\RoadmapBundle\Application\Links` | oui |
| `Phil\RoadmapBundle\Application\RoadmapPages` | oui |
| `Phil\RoadmapBundle\Application\RoadmapMaintenance` | oui |
| `Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface` | oui, un alias du magasin |
| `Phil\RoadmapBundle\Application\Contract\RoadmapPolicyInterface` | oui, un alias de la politique |
| `phil_roadmap.clock` | non |

| Gabarit | Rôle |
|---|---|
| `@PhilRoadmap/roadmap.html.twig` | Les trois colonnes d'un tableau. |
| `@PhilRoadmap/item.html.twig` | La page d'un élément, avec les idées derrière lui. |
| `@PhilRoadmap/changelog.html.twig` | Les éléments livrés, ou abandonnés, les plus récents d'abord. |
| `@PhilRoadmap/layout.html.twig` | La mise en page propre au bundle. |
