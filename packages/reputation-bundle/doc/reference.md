# Reference

## Services

| Service | What it is |
|---|---|
| `Recognitions` | Every change of the ledger. Public. |
| `Standings` | The points of a member, from the cache. Public. |
| `Histories` | The histories, as a reader may see them. Public. |
| `Phil\Reputation\Reputation` | The library's service, for reading. Public. |
| `Phil\Reputation\ReputationRules` | The rules. Public. |
| `Phil\Reputation\Contract\ReputationStoreInterface` | The store: Doctrine or memory. Public. |

## Classes

| Class | Role |
|---|---|
| `Application\HistoryEntry` | A line of a history as its reader may see it. |
| `Application\SubjectView` | The title and the page of a contribution. |
| `Application\SerialVote` | A peer's recognitions of a member annulled on a day. |
| `Application\NoSubjects` | Hides every contribution. |
| `Application\NoMemberLocks`, `NoTransaction`, `NoSerialVotes` | What runs without a lock, a transaction or a list. |
| `Application\EventBuffer`, `HeldEvents` | Hold the events of a change until its commit. Internal. |
| `Application\Reason` | Reads the reason of a correction. Internal. |
| `Application\Exception\MemberNotIdentified` | The user identifier cannot name a member. |
| `Application\Exception\StoredEntryUnreadable` | A row holds a value the bundle never writes. |
| `Infrastructure\Doctrine\DbalReputationStore` | The ledger in Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalLedgerTransaction` | The transaction of a change. |
| `Infrastructure\Doctrine\ReputationTables` | The table, for a migration. |
| `Infrastructure\Doctrine\ReputationSchemaListener` | Adds the table to the schema of the ORM. |
| `Infrastructure\Lock\SymfonyMemberLocks` | The lock per member. |
| `Infrastructure\EventListener\ForgetCachedStanding` | Drops a standing that changed. |
| `Infrastructure\Security\CurrentMember` | The user identifier of the token. |
| `Infrastructure\Security\ReputationVoter` | The rights of the moderators. |
| `Infrastructure\Http\HistoryController`, `MemberController`, `SerialVotesController` | The pages. |
| `Infrastructure\TrustLevels\ReputationActivitySource` | Adds the metric to the activity. |
| `Infrastructure\TrustLevels\EvaluateTrustLevel` | Evaluates a member whose points moved. |
| `Infrastructure\Moderation\ReportSerialVoting` | Reports a peer who votes in series. |
| `Infrastructure\Qa\SerializedRecognitions` | The lock and the transaction around the recognitions of phil/qa-bundle. |
| `Infrastructure\Privacy\ReputationPrivacy` | The export and the erasure. |

## Routes

| Route | Method | Path |
|---|---|---|
| `phil_reputation_history` | `GET` | `/` |
| `phil_reputation_serial_votes` | `GET` | `/serial-votes` |
| `phil_reputation_member` | `GET`, `POST` | `/members/{member}` |
