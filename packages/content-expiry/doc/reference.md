# Reference

Every public type of the package, with its role.

## Services

| Type | Role |
|---|---|
| `ExpiryPlanner` | Follows a content, sets and removes its embargo and its expiry date |
| `Reviews` | Names a reviewer, attests a content language by language |
| `VerificationReport` | What a verification of several languages did |
| `Freshness` | Gives the state of a content |
| `Visibility` | Says whether the dates let a content be read, and previews them |
| `Expiration` | Applies an expiry, closes what was planned for a deleted content |
| `MissedDates` | Plans again, once a day, what the schedule gave up on |
| `MissedDatesReport` | What it planned again, and how many warnings failed |
| `Reminders` | Sends the review reminders |
| `ReminderReport` | How many were sent, failed and were given up on |
| `PersonalData` | Exports and erases what is kept of a person |

## Rules, records and states

| Type | Role |
|---|---|
| `Rule\ExpiryRule` | The defaults of one kind of content |
| `Rule\ExpiryRules` | The rule of each kind |
| `Record\ExpiryRecord` | What is kept of a content in one language |
| `Record\ReminderStage` | The last reminder sent |
| `Record\ClosureReason` | Why nothing more is planned |
| `State\ExpiryState` | How a content stands at one instant |
| `State\ExpiryStatus` | Its most pressing status |
| `State\Age` | An age in its largest whole unit |
| `State\Audience` | The public, or people who may read drafts |
| `State\VisibilityMoment` | What the public sees at one instant |

## Actions

| Type | Role |
|---|---|
| `Action\ExpiryActions` | The actions the application offers |
| `Action\MarkExpired` | Leaves the content online, shown as expired |
| `Action\UnpublishContent` | Takes the content offline |
| `Action\MoveToSection` | Moves the content to another section |
| `Action\ApplyTransition` | Applies a transition of a workflow of the application |
| `Action\TrashContent` | Moves the content to the trash of `phil/trash-bundle` |
| `Trash\RemoveExpiryOnRestore` | Takes the expiry date off a content restored from the trash |

## Ports

| Type | Role |
|---|---|
| `Contract\ExpiryAccess` | Who may verify and who may plan |
| `Contract\PlanOperation` | What a person asks to plan |
| `Contract\ExpiryAction` | What happens at an expiry date |
| `Contract\ExpirySchedule` | Plans a transition at a date |
| `Contract\ExpiryStore` | Keeps the records |
| `Contract\ContentInspector` | Reads where a content stands |
| `Contract\ContentFacts` | What it read |

## Adapters

| Type | Role |
|---|---|
| `Dbal\DbalExpiryStore` | The records in a table |
| `Store\InMemoryExpiryStore` | The records in memory |
| `Content\ContentManagerInspector` | Reads the contents of `phil/content-bundle` |
| `Scheduling\SchedulerExpirySchedule` | Plans on `phil/scheduled-transitions-bundle` |
| `Scheduling\ExpiryTransitionHandler` | Applies `expire`, closes the transitions of a deleted content |
| `Workflow\EmbargoGuard` | Keeps what the dates hide from being published |
| `Publishing\TrackPublishedContent` | Follows a content from its publication |
| `Audit\AuditExpiry` | Writes the events to `phil/audit-bundle` |
| `Command\RunExpiryCommand` | `phil:content-expiry:run`, the daily run |

## Events

| Type | Dispatched when |
|---|---|
| `Event\ContentVerified` | A person attested a content |
| `Event\ContentExpired` | The action of a content was applied |
| `Event\ExpiryBlocked` | An expiry could not be applied at its date; again each day |
| `Event\PublicationMissed` | An embargo ended and the content was not published; again each day |
| `Event\ExpiryPlanned` | A person set, moved or removed a date |
| `Event\ExpiryClosed` | What was planned for a deleted content was closed |
| `Event\ReviewReminder` | A verification lapses soon, or has lapsed |

## Exceptions

| Type | Thrown when |
|---|---|
| `Exception\ContentExpiryException` | The interface of all of them, with the key of a sentence to show |
| `Exception\InvalidExpiry` | A rule, a date or an identifier is not accepted |
| `Exception\AccessDenied` | The person may not do this |
| `Exception\ContentGone` | The content no longer exists |
| `Exception\ContentChanged` | The version or the record changed in the meantime |
| `Exception\NothingToExpire` | The content has nothing to expire now |
| `Exception\ActionRefused` | The content or the schedule does not allow it now |
