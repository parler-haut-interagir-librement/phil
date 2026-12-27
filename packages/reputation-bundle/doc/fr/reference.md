<!-- phil-dev source-sha256=57ec06a892a8591d948befe5a63d4325154980be6ec8ff908095f41210bcd0bc -->
# Référence

## Services

| Service | Ce que c'est |
|---|---|
| `Recognitions` | Chaque changement du grand livre. Public. |
| `Standings` | Les points d'un membre, depuis le cache. Public. |
| `Histories` | Les historiques, tels qu'un lecteur peut les voir. Public. |
| `Phil\Reputation\Reputation` | Le service de la librairie, pour lire. Public. |
| `Phil\Reputation\ReputationRules` | Les règles. Public. |
| `Phil\Reputation\Contract\ReputationStoreInterface` | Le stockage : Doctrine ou mémoire. Public. |

## Classes

| Classe | Rôle |
|---|---|
| `Application\HistoryEntry` | Une ligne d'historique telle que son lecteur peut la voir. |
| `Application\SubjectView` | Le titre et la page d'une contribution. |
| `Application\SerialVote` | Les reconnaissances d'un pair envers un membre annulées un jour. |
| `Application\NoSubjects` | Cache toutes les contributions. |
| `Application\NoMemberLocks`, `NoTransaction`, `NoSerialVotes` | Ce qui tourne sans verrou, sans transaction ou sans liste. |
| `Application\EventBuffer`, `HeldEvents` | Retiennent les événements d'un changement jusqu'à sa validation. Internes. |
| `Application\Reason` | Lit la raison d'une correction. Interne. |
| `Application\Exception\MemberNotIdentified` | L'identifiant d'utilisateur ne peut nommer un membre. |
| `Application\Exception\StoredEntryUnreadable` | Une ligne tient une valeur que le bundle n'écrit jamais. |
| `Infrastructure\Doctrine\DbalReputationStore` | Le grand livre dans Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalLedgerTransaction` | La transaction d'un changement. |
| `Infrastructure\Doctrine\ReputationTables` | La table, pour une migration. |
| `Infrastructure\Doctrine\ReputationSchemaListener` | Ajoute la table au schéma de l'ORM. |
| `Infrastructure\Lock\SymfonyMemberLocks` | Le verrou par membre. |
| `Infrastructure\EventListener\ForgetCachedStanding` | Oublie un total qui a changé. |
| `Infrastructure\Security\CurrentMember` | L'identifiant d'utilisateur du jeton. |
| `Infrastructure\Security\ReputationVoter` | Les droits des modérateurs. |
| `Infrastructure\Http\HistoryController`, `MemberController`, `SerialVotesController` | Les pages. |
| `Infrastructure\TrustLevels\ReputationActivitySource` | Ajoute la mesure à l'activité. |
| `Infrastructure\TrustLevels\EvaluateTrustLevel` | Évalue un membre dont les points ont changé. |
| `Infrastructure\Moderation\ReportSerialVoting` | Signale un pair qui vote en série. |
| `Infrastructure\Qa\SerializedRecognitions` | Le verrou et la transaction autour des reconnaissances de phil/qa-bundle. |
| `Infrastructure\Privacy\ReputationPrivacy` | L'export et l'effacement. |

## Routes

| Route | Méthode | Chemin |
|---|---|---|
| `phil_reputation_history` | `GET` | `/` |
| `phil_reputation_serial_votes` | `GET` | `/serial-votes` |
| `phil_reputation_member` | `GET`, `POST` | `/members/{member}` |
