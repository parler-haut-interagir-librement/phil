<!-- phil-dev source-sha256=d868104e94e4760ae58b3124f7c454d60b59638d56f344fbda9c6de9d7a3d4b4 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `ProtectionDecider` | Si une personne peut faire un geste sur une page, avec la cascade de la modification. |
| `ProtectionDecision` | La réponse, la protection à montrer, et l'explication d'un refus. |
| `Protections` | Le service : protéger, changer, lever, lire le journal, purger les échues, effacer un membre. |
| `Protection` | Une protection d'une page pour un geste : niveau, raison, membre, début, fin, cascade. |
| `Gesture` | `Edit`, `Move`, `Delete` ou `Create` ; seul `Edit` cascade. |
| `Subject` | Les vérifications d'un sujet, et le sujet `title:<slug>` d'un titre gardé de la création. |
| `Level` | Le nom d'un niveau et sa règle sur les conditions de l'accès au contenu. |
| `Levels` | Le catalogue de 1 à 32 niveaux, classés par leur ordre. |
| `JournalEntry` | Une ligne du journal. |
| `JournalAction` | `Protected`, `Changed`, `Lifted` ou `Expired`. |
| `InMemoryProtectionStore` | Le magasin en mémoire, pour les tests et les scripts. |
| `InMemoryJournal` | Le journal en mémoire, pour les tests et les scripts. |
| `InMemoryInclusions` | Les inclusions en mémoire, pour les tests et les scripts. |
| `Contract\ProtectionStoreInterface` | Où vivent les protections, plusieurs sujets lus d'un coup. |
| `Contract\JournalInterface` | Où vit le journal. |
| `Contract\InclusionsInterface` | Quelles pages incluent lesquelles. |
| `Event\PageProtected` | Une protection a été posée ou changée. |
| `Event\ProtectionLifted` | Un membre a levé une protection. |
| `Event\ProtectionExpired` | La purge a retiré une protection échue. |
| `Exception\PageProtectionExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidProtection` | Une valeur hors de ses bornes. |
| `Exception\InvalidLevels` | Un catalogue de niveaux qui ne peut pas être construit. |
| `Exception\ProtectionRefused` | Le membre ne passe pas un niveau que demande le changement, nommé par `$level`. |
| `Exception\UnknownProtection` | Aucune protection ne garde ce geste sur ce sujet. |

`LevelJudge` est interne : il évalue chaque niveau une fois pour une décision.
