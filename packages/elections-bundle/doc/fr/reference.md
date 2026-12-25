<!-- phil-dev source-sha256=334112488459c2b734f0eb9b5e1b1ea33a82701fe4e5577bc2e7f54d954e3e3b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ElectionsBundle\PhilElectionsBundle` | Le bundle : sa configuration `phil_elections` et ses services. |
| `Application\Elections` | Ce que font les gestionnaires et les scrutateurs : créer, réviser, reprogrammer, annoncer, annuler, supprimer, publier. |
| `Application\ElectionCycle` | Fait avancer les élections selon leur calendrier ; tient ou saute la primaire, élimine, ouvre le scrutin comme sondage, ou acclame ; `advance()` et `run()`. |
| `Application\Candidacies` | Se porter candidat, réviser, répondre au questionnaire, se retirer ; disqualifier. |
| `Application\Ballots` | Déposer, modifier, retirer un bulletin de la primaire ou du scrutin ; `hasVoted()`, `turnout()`. |
| `Application\ElectionPages` | Ce que lisent les pages : les élections d'une portée, une élection, ses candidatures, sa primaire ou son bulletin, le dépouillement de sa primaire, son dépouillement, son résultat, son journal. |
| `Application\ElectionMaintenance` | Exporte ce qu'un membre a fait, et oublie un membre effacé. |
| `Application\ElectionPolls` | Comment une élection se nomme auprès de phil/poll-bundle : `phil_election:<identifiant>`. |
| `Application\ElectionDesk` | Interne : le stockage, la politique et les vérifications que partagent les services. |
| `Application\Contract\ElectionPolicyInterface` | Qui gère, se porte candidat, vote et scrute. |
| `Domain\Model\Election` | Une élection : portée, titre, description, sièges, questions, calendrier, phase, sondages de la primaire et du scrutin, candidatures élues, révision, décisions pas encore écrites. |
| `Domain\Model\Candidacy` | Une candidature : membre, nom, déclaration, réponses, état, motif. |
| `Domain\ValueObject\Schedule` | Les quatre instants d'une élection, en UTC, et sa primaire : l'instant où elle s'ouvre et ses finalistes. |
| `Domain\ValueObject\Decision` | Une ligne du journal : type, rôle, membre, instant, candidature, motif public. |
| `Domain\Enum\ElectionPhase` | `draft`, `scheduled`, `nominations`, `questionnaire`, `primary`, `voting`, `counting`, `published`, `cancelled`. |
| `Domain\Enum\CandidacyState` | `standing`, `withdrawn`, `disqualified`, `eliminated`. |
| `Domain\Enum\DecisionKind` | Ce qui a été décidé : voir [Le journal](elections.md#le-journal). |
| `Domain\Enum\DecisionRole` | `manager`, `scrutineer`, `schedule`. |
| `Domain\Identifier` | Les règles des valeurs : identifiants, portées, titres, noms, questions, textes, sièges, pages. |
| `Domain\Repository\ElectionRepository` | Le stockage des élections, de leurs candidatures et de leurs journaux, écritures conditionnelles à la révision. |
| `Domain\Event\*` | Les événements : `ElectionCreated`, `ElectionRevised`, `ElectionPhaseChanged`, `ElectionCancelled`, `ElectionPublished`, `ElectionDeleted`, `CandidacySubmitted`, `CandidacyRevised`, `CandidacyWithdrawn`, `CandidacyDisqualified`. |
| `Domain\Exception\ElectionsExceptionInterface` | Toute exception du paquet. |
| `Domain\Exception\InvalidElection` | Une valeur enfreint ses règles. |
| `Domain\Exception\ActionNotAllowed` | L'action est refusée : le membre ne le peut pas, ou la phase ne s'y prête pas. |
| `Domain\Exception\ElectionNotFound`, `CandidacyNotFound` | Rien n'a cet identifiant. |
| `Domain\Exception\ElectionChanged` | L'élection a changé entre-temps ; rien n'a été écrit. |
| `Infrastructure\Doctrine\DbalElectionRepository` | Le stockage sur une connexion DBAL. |
| `Infrastructure\Doctrine\ElectionTables` | Les trois tables. |
| `Infrastructure\Console\AdvanceCommand` | `phil:elections:advance` : applique le calendrier. |
| `Infrastructure\Doctrine\ElectionSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Privacy\ElectionsPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'un membre, module `elections`. |
| `Infrastructure\Memory\InMemoryElectionRepository` | Le stockage en mémoire, pour les tests. |
| `Infrastructure\Policy\ConfiguredElectionPolicy` | La politique des gestionnaires et scrutateurs configurés. |
| `Infrastructure\Poll\ElectionPollPolicy` | Le décorateur de la politique de phil/poll-bundle. |

Les espaces de noms sous `Application`, `Domain` et `Infrastructure` sont relatifs à `Phil\ElectionsBundle`.

## Services

| Service | Public |
|---|---|
| `Elections`, `ElectionCycle`, `Candidacies`, `Ballots`, `ElectionPages`, `ElectionMaintenance` | oui |
| `ElectionRepository`, `ElectionPolicyInterface` (alias) | oui |
| `ElectionDesk`, `phil_elections.clock`, `phil_elections.randomizer`, le stockage, la politique, le décorateur, l'écouteur, la commande | non |
