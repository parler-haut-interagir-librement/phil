<!-- phil-dev source-sha256=178cb998e781f3544224938fa6e50d6384e442e21d816fdf2509cfd38e199ad7 -->
# Référence

Chaque type public du paquet, avec son rôle. Les services marqués publics peuvent être pris du conteneur.

## Services

| Type | Rôle |
|---|---|
| `Phil\IdeasBundle\PhilIdeasBundle` | Le bundle : sa configuration `phil_ideas` et ses services. |
| `Application\Ideas` | Public. Soumet, révise, supprime, prend et montre les idées. |
| `Application\Supports` | Public. Appuie et retire les appuis ; les idées qu'un membre appuie parmi certaines ; les appuis qui restent. |
| `Application\Statuses` | Public. Change les statuts, répond ; l'historique d'une idée ; les idées qui attendent une réponse. |
| `Application\Merges` | Public. Fusionne un doublon dans l'idée qu'il répète. |
| `Application\IdeaPages` | Public. Les listes d'un tableau et sa feuille de route. |
| `Application\Consultations` | Public, quand les consultations sont activées. Ouvre, ferme et ferme à leur échéance les consultations. |
| `Application\IdeasMaintenance` | Public. Les clés Hot, l'export d'un membre, l'oubli d'un membre effacé. |
| `Application\IdeaBox` | Interne. Ce que les services partagent : recherches, droits, comptes, seuil, clés Hot. |
| `Infrastructure\Console\MaintainCommand` | La commande `phil:ideas:maintain`, avec symfony/console. |

## Contrats et leurs implémentations par défaut

| Type | Rôle |
|---|---|
| `Application\Contract\IdeasPolicyInterface` | Qui soumet et appuie sur un tableau, et qui le modère. |
| `Infrastructure\Policy\OpenIdeasPolicy` | La politique par défaut : tout le monde participe, les membres configurés modèrent. |
| `Integration\Privacy\IdeasPrivacy` | Le module `ideas` de phil/privacy-bundle : l'export et l'effacement d'un membre par `IdeasMaintenance`. Enregistré quand ce bundle est installé. |
| `Application\Contract\BoardRulesInterface` | Le budget d'appuis et le seuil de réponse d'un tableau. |
| `Infrastructure\Defaults\ConfiguredBoardRules` | Par défaut : les nombres de `phil_ideas`, remplacés tableau par tableau. |
| `Application\Contract\ConsultationPollsInterface` | Les sondages auxquels une consultation est soumise. |
| `Integration\Poll\PollBundleConsultations` | Les sondages de phil/poll-bundle. |
| `Domain\Contract\IdeaRepositoryInterface` | Où les idées, appuis, mises à jour et consultations sont gardés. |
| `Infrastructure\Doctrine\DoctrineIdeaRepository` | Le magasin Doctrine ORM : requêtes bornées sur des colonnes indexées, mises à jour en bloc des appuis, une mise à jour conditionnelle pour fermer une consultation. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants des membres et de leurs sujets en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Memory\InMemoryIdeaRepository` | Le magasin en mémoire, pour les tests. |

## Modèle

| Type | Rôle |
|---|---|
| `Domain\Model\Idea` | Une idée : tableau, auteur, titre, texte, statut, nombre d'appuis, réponse, seuil, cible de fusion, clé Hot. |
| `Domain\Model\Support` | L'appui d'un membre à une idée, actif ou non. |
| `Domain\Model\IdeaUpdate` | Une entrée de l'historique d'une idée : un changement de statut avec sa raison, ou une réponse. |
| `Domain\Model\Consultation` | Une consultation : tableau, sondage, question, idées, type de bulletin, ouverture, clôture, résultat. |
| `Domain\ValueObject\ConsultationResult` | Les bulletins comptés, le score et le rang de chaque idée ; ses gagnantes. |
| `Domain\Enum\IdeaStatus` | Les statuts publics, ceux qui sont considérés, et ceux de la feuille de route. |
| `Domain\Enum\IdeaSort` | Hot, Top, New, Active. |
| `Domain\Enum\IdeaAction` | Submit, Support : ce que la politique peut refuser. |
| `Domain\Enum\ConsultationBallot` | Single, Multiple, Ranked. |
| `Domain\Identifier` | Les règles des valeurs : membres, tableaux, identifiants, titres, textes, réponses, questions, pages. |

## Événements

Tous dans `Domain\Event`, ne portant que des identifiants : `IdeaSubmitted`, `IdeaRevised`, `IdeaDeleted`,
`IdeaSupported`, `SupportWithdrawn`, `IdeaStatusChanged`, `IdeaResponded`, `ResponseThresholdReached`, `IdeaMerged`,
`ConsultationOpened`, `ConsultationClosed`.

## Exceptions

Toutes dans `Domain\Exception`, qui implémentent `IdeasExceptionInterface` : `InvalidIdea`, `IdeaNotFound`,
`ConsultationNotFound`, `ActionNotAllowed`, `SupportRefused`.

| Gabarit | Rôle |
|---|---|
| `@PhilIdeas/ideas.html.twig` | Les idées d'un tableau, avec leurs ordres, leurs statuts et leurs pages. |
| `@PhilIdeas/idea.html.twig` | La page d'une idée : sa réponse et son historique. |
| `@PhilIdeas/support.html.twig` | Le bouton qui appuie une idée ou retire l'appui. |
| `@PhilIdeas/layout.html.twig` | La mise en page du bundle. |
