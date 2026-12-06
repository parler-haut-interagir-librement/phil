# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilTrustLevelsBundle` | The bundle: its configuration `phil_trust_levels` and its services |
| `Application\Evaluations` | Evaluates one member or all from the activity, and sets levels by hand, under the member's lock |
| `Application\EvaluationReport` | What a run over the members did: evaluated, changed, skipped |
| `Application\Contract\ActivitySourceInterface` | The port the application implements: a member's activity, and the members to evaluate |
| `Application\Contract\MemberLocksInterface` | The port that runs the changes of one member one at a time |
| `Application\NoActivitySource` | The default source: knows no member |
| `Application\NoMemberLocks` | Runs the work without a lock |
| `Application\Message\EvaluateMember` | Evaluate one member, by identifier |
| `Application\Message\EvaluateAllMembers` | Evaluate every member the source lists |
| `Application\Exception\TrustLevelsBundleExceptionInterface` | Every exception the bundle throws |
| `Application\Exception\ActivityUnavailable` | A release for a member the source does not know |
| `Application\Exception\StoredTrustUnreadable` | A row holds a value the bundle never writes |
| `Infrastructure\Doctrine\TrustTables` | The two tables, their names under a prefix, and the instants as they are kept |
| `Infrastructure\Doctrine\DbalTrustStore` | The members' levels in Doctrine DBAL |
| `Infrastructure\Doctrine\DbalPseudonymStore` | The pseudonyms' wearers in Doctrine DBAL |
| `Infrastructure\Doctrine\TrustSchemaListener` | Adds the tables to the schema the ORM generates |
| `Infrastructure\Lock\SymfonyMemberLocks` | One lock of symfony/lock per member |
| `Infrastructure\Messenger\EvaluateMemberHandler` | Handles `EvaluateMember` |
| `Infrastructure\Messenger\EvaluateAllMembersHandler` | Handles `EvaluateAllMembers`: one message per member, or every evaluation in place without a bus |
| `Infrastructure\Scheduler\TrustLevelsSchedule` | The schedule `phil_trust_levels` |
| `Infrastructure\Console\EvaluateCommand` | The command `phil:trust-levels:evaluate` |
| `Infrastructure\Moderation\TrustLevelsTrustedHiders` | The trusted hiders of phil/moderation-bundle |
| `Infrastructure\Privacy\TrustLevelsPrivacy` | The export and the erasure of phil/privacy-bundle, module `trust_levels` |
| `Infrastructure\Notifications\TrustChangeNotifier` | Tells a member through phil/notifications-bundle that their level rose or fell |
| `Infrastructure\DependencyInjection\TrustLevelsPass` | Falls back to no lock without the factory, and points the moderation at the trusted hiders |

## Services

| Service | Public | Class |
|---|---|---|
| `Phil\TrustLevels\TrustLadder` | yes | The ladder from the configuration |
| `Phil\TrustLevels\TrustLevels` | yes | The levels, on the configured store |
| `Phil\TrustLevels\Pseudonyms` | yes, with a key | The pseudonyms |
| `Phil\TrustLevelsBundle\Application\Evaluations` | yes | The evaluations |
| `Phil\TrustLevels\Contract\TrustStoreInterface` | yes, alias | `DbalTrustStore`, or `InMemoryTrustStore` |
| `Phil\TrustLevels\Contract\PseudonymStoreInterface` | yes, alias | `DbalPseudonymStore`, or `InMemoryPseudonymStore` |
| `Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface` | yes, alias | The configured source, or `NoActivitySource` |
| `Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface` | yes, alias | `SymfonyMemberLocks`, or `NoMemberLocks` |
| `Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy` | no, tagged `phil_privacy.exporter` and `phil_privacy.eraser` | With phil/privacy-bundle and the `doctrine` store |
| `Phil\TrustLevelsBundle\Infrastructure\Notifications\TrustChangeNotifier` | no, listens to `TrustLevelChanged` | With phil/notifications-bundle registered |
