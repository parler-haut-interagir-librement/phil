# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilMilestonesBundle` | The bundle and its configuration `phil_milestones`. |
| `Application\Milestones` | The goals and their counters: `goal()`, `progress()`, `add()`, `set()`, `refresh()`, `refreshAll()`, `unlock()`, `revoke()`, `close()`. |
| `Application\GoalDefinition` | A goal as the application defines it: the goal of `phil/milestones`, its start, its labels; `id()`, `countsDays()`, `label()`. |
| `Application\ConfiguredGoalCatalog` | The goals of the configuration, built once. |
| `Application\Contract\GoalCatalogInterface` | The goals the application defines: `get()`, `all()`. |
| `Application\Contract\CountsTowardGoalsInterface` | An event that says how much it counts toward each goal: `countTowardGoal()`. |
| `Application\Message\CountTowardGoal` | The Messenger message of a count: the goal's identifier and the count. |
| `Application\Message\CountTowardGoalHandler` | Counts what a `CountTowardGoal` message says. |
| `Application\Exception\MilestonesBundleExceptionInterface` | Every exception the bundle throws of its own. |
| `Application\Exception\UnknownGoal` | No goal bears the identifier asked for. |
| `Application\Exception\CounterRefused` | A count the goal cannot take: a goal that counts days, a count of 0, a counter out of bounds. |
| `Application\Exception\InvalidGoalDefinition` | A goal defined wrong. |
| `Domain\ValueObject\GoalState` | A goal's counter value and unlocks between two requests. |
| `Domain\Contract\GoalStateRepositoryInterface` | Where the goals keep their state: `state()`, `exclusively()`. |
| `Domain\Model\GoalRecord` | The mapping of the table `phil_milestones_goal`. |
| `Domain\Event\MilestoneRevoked` | An unlock taken back. |
| `Domain\Event\GoalClosed` | A goal closed. |
| `Infrastructure\Doctrine\DoctrineGoalStateRepository` | The goals' rows through the DBAL connection, under each row's lock. |
| `Infrastructure\EventListener\GoalCounter` | Counts the wired events toward their goals. |
| `Infrastructure\Console\ShowGoalCommand` | `phil:milestones:show`. |
| `Infrastructure\Console\SetCounterCommand` | `phil:milestones:set`. |
| `Infrastructure\Console\UnlockMilestoneCommand` | `phil:milestones:unlock`. |
| `Infrastructure\Console\CloseGoalCommand` | `phil:milestones:close`. |
| `Infrastructure\Console\AdvanceGoalsCommand` | `phil:milestones:advance`. |
| `Integration\Twig\MilestonesExtension` | The Twig functions `milestones_goal()`, `milestones_progress()` and `milestones_bar()`. |

## Services

| Service | Public | Is |
|---|---|---|
| `Phil\MilestonesBundle\Application\Milestones` | yes | The goals and their counters. |
| `Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface` | yes | An alias of `ConfiguredGoalCatalog`. |
| `Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface` | yes | An alias of `DoctrineGoalStateRepository`. |
