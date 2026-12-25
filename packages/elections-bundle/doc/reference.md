# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ElectionsBundle\PhilElectionsBundle` | The bundle: its configuration `phil_elections` and its services. |
| `Application\Elections` | What managers and scrutineers do: create, revise, reschedule, announce, cancel, delete, publish. |
| `Application\ElectionCycle` | Moves the elections along their schedule; holds or skips the primary, eliminates, opens the ballot as a poll, or acclaims; `advance()` and `run()`. |
| `Application\Candidacies` | Stand, revise, answer the questionnaire, withdraw; disqualify. |
| `Application\Ballots` | Vote, change, withdraw a ballot of the primary or of the ballot; `hasVoted()`, `turnout()`. |
| `Application\ElectionPages` | What the pages read: the elections of a scope, an election, its candidacies, its primary or its ballot, the count of its primary, its count, its result, its journal. |
| `Application\ElectionMaintenance` | Exports what a member did, and forgets an erased member. |
| `Application\ElectionPolls` | How an election names itself to phil/poll-bundle: `phil_election:<identifier>`. |
| `Application\ElectionDesk` | Internal: the store, the policy and the checks the services share. |
| `Application\Contract\ElectionPolicyInterface` | Who manages, stands, votes and scrutinizes. |
| `Domain\Model\Election` | An election: scope, title, description, seats, questions, schedule, phase, polls of the primary and of the ballot, elected candidacies, revision, decisions not yet written. |
| `Domain\Model\Candidacy` | A candidacy: member, name, statement, answers, state, reason. |
| `Domain\ValueObject\Schedule` | The four instants of an election, in UTC, and its primary: the instant it opens and its finalists. |
| `Domain\ValueObject\Decision` | A line of the journal: kind, role, member, instant, candidacy, public reason. |
| `Domain\Enum\ElectionPhase` | `draft`, `scheduled`, `nominations`, `questionnaire`, `primary`, `voting`, `counting`, `published`, `cancelled`. |
| `Domain\Enum\CandidacyState` | `standing`, `withdrawn`, `disqualified`, `eliminated`. |
| `Domain\Enum\DecisionKind` | What was decided: see [The journal](elections.md#the-journal). |
| `Domain\Enum\DecisionRole` | `manager`, `scrutineer`, `schedule`. |
| `Domain\Identifier` | The rules of the values: identifiers, scopes, titles, names, questions, texts, seats, pages. |
| `Domain\Repository\ElectionRepository` | The store of the elections, their candidacies and their journals, writes conditional on the revision. |
| `Domain\Event\*` | The events: `ElectionCreated`, `ElectionRevised`, `ElectionPhaseChanged`, `ElectionCancelled`, `ElectionPublished`, `ElectionDeleted`, `CandidacySubmitted`, `CandidacyRevised`, `CandidacyWithdrawn`, `CandidacyDisqualified`. |
| `Domain\Exception\ElectionsExceptionInterface` | Every exception of the package. |
| `Domain\Exception\InvalidElection` | A value breaks its rules. |
| `Domain\Exception\ActionNotAllowed` | The action is refused: the member may not, or the phase does not take it. |
| `Domain\Exception\ElectionNotFound`, `CandidacyNotFound` | Nothing has this identifier. |
| `Domain\Exception\ElectionChanged` | The election changed meanwhile; nothing was written. |
| `Infrastructure\Doctrine\DbalElectionRepository` | The store on a DBAL connection. |
| `Infrastructure\Doctrine\ElectionTables` | The three tables. |
| `Infrastructure\Console\AdvanceCommand` | `phil:elections:advance`: runs the schedule. |
| `Infrastructure\Doctrine\ElectionSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Privacy\ElectionsPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a member, module `elections`. |
| `Infrastructure\Memory\InMemoryElectionRepository` | The store in memory, for tests. |
| `Infrastructure\Policy\ConfiguredElectionPolicy` | The policy of the configured managers and scrutineers. |
| `Infrastructure\Poll\ElectionPollPolicy` | The decorator of the policy of phil/poll-bundle. |

The namespaces under `Application`, `Domain` and `Infrastructure` are relative to `Phil\ElectionsBundle`.

## Services

| Service | Public |
|---|---|
| `Elections`, `ElectionCycle`, `Candidacies`, `Ballots`, `ElectionPages`, `ElectionMaintenance` | yes |
| `ElectionRepository`, `ElectionPolicyInterface` (aliases) | yes |
| `ElectionDesk`, `phil_elections.clock`, `phil_elections.randomizer`, the store, the policy, the decorator, the listener, the command | no |
