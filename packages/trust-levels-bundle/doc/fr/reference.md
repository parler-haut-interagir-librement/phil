<!-- phil-dev source-sha256=19afd72115d0506e8700ab3f2a2dad4b20aaca0c6fb155003a4ad94b412d857c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilTrustLevelsBundle` | Le bundle : sa configuration `phil_trust_levels` et ses services |
| `Application\Evaluations` | Évalue un membre ou tous à partir de l'activité, et fixe des niveaux à la main, sous le verrou du membre |
| `Application\EvaluationReport` | Ce qu'un passage sur les membres a fait : évalués, changés, ignorés |
| `Application\Contract\ActivitySourceInterface` | Le port que l'application implémente : l'activité d'un membre, et les membres à évaluer |
| `Application\Contract\MemberLocksInterface` | Le port qui exécute un à un les changements d'un même membre |
| `Application\NoActivitySource` | La source par défaut : ne connaît aucun membre |
| `Application\NoMemberLocks` | Exécute le travail sans verrou |
| `Application\Message\EvaluateMember` | Évaluer un membre, par identifiant |
| `Application\Message\EvaluateAllMembers` | Évaluer chaque membre que la source liste |
| `Application\Exception\TrustLevelsBundleExceptionInterface` | Chaque exception que le bundle lance |
| `Application\Exception\ActivityUnavailable` | Une levée pour un membre que la source ne connaît pas |
| `Application\Exception\StoredTrustUnreadable` | Une ligne contient une valeur que le bundle n'écrit jamais |
| `Infrastructure\Doctrine\TrustTables` | Les deux tables, leurs noms sous un préfixe, et les instants tels qu'ils sont gardés |
| `Infrastructure\Doctrine\DbalTrustStore` | Les niveaux des membres dans Doctrine DBAL |
| `Infrastructure\Doctrine\DbalPseudonymStore` | Les porteurs des pseudonymes dans Doctrine DBAL |
| `Infrastructure\Doctrine\TrustSchemaListener` | Ajoute les tables au schéma que génère l'ORM |
| `Infrastructure\Lock\SymfonyMemberLocks` | Un verrou de symfony/lock par membre |
| `Infrastructure\Messenger\EvaluateMemberHandler` | Traite `EvaluateMember` |
| `Infrastructure\Messenger\EvaluateAllMembersHandler` | Traite `EvaluateAllMembers` : un message par membre, ou chaque évaluation sur place sans bus |
| `Infrastructure\Scheduler\TrustLevelsSchedule` | L'horaire `phil_trust_levels` |
| `Infrastructure\Console\EvaluateCommand` | La commande `phil:trust-levels:evaluate` |
| `Infrastructure\Moderation\TrustLevelsTrustedHiders` | Les masqueurs de confiance de phil/moderation-bundle |
| `Infrastructure\Privacy\TrustLevelsPrivacy` | L'exportation et l'effacement de phil/privacy-bundle, module `trust_levels` |
| `Infrastructure\Notifications\TrustChangeNotifier` | Dit à un membre, par phil/notifications-bundle, que son niveau a monté ou baissé |
| `Infrastructure\DependencyInjection\TrustLevelsPass` | Se rabat sur l'absence de verrou sans la fabrique, et pointe la modération vers les masqueurs de confiance |

## Services

| Service | Public | Classe |
|---|---|---|
| `Phil\TrustLevels\TrustLadder` | oui | L'échelle issue de la configuration |
| `Phil\TrustLevels\TrustLevels` | oui | Les niveaux, sur le magasin configuré |
| `Phil\TrustLevels\Pseudonyms` | oui, avec une clé | Les pseudonymes |
| `Phil\TrustLevelsBundle\Application\Evaluations` | oui | Les évaluations |
| `Phil\TrustLevels\Contract\TrustStoreInterface` | oui, alias | `DbalTrustStore`, ou `InMemoryTrustStore` |
| `Phil\TrustLevels\Contract\PseudonymStoreInterface` | oui, alias | `DbalPseudonymStore`, ou `InMemoryPseudonymStore` |
| `Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface` | oui, alias | La source configurée, ou `NoActivitySource` |
| `Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface` | oui, alias | `SymfonyMemberLocks`, ou `NoMemberLocks` |
| `Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy` | non, étiqueté `phil_privacy.exporter` et `phil_privacy.eraser` | Avec phil/privacy-bundle et le magasin `doctrine` |
| `Phil\TrustLevelsBundle\Infrastructure\Notifications\TrustChangeNotifier` | non, écoute `TrustLevelChanged` | Avec phil/notifications-bundle enregistré |
