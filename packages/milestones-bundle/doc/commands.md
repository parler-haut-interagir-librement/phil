# Console commands

| Command | Does |
|---|---|
| `phil:milestones:show <goal>` | Shows the goal's counter and each milestone with its state: unlocked with its date in UTC, awaiting approval, or locked. Hidden milestones are listed too. |
| `phil:milestones:set <goal> <value>` | Sets the counter to a whole number, 0 or more, and unlocks the automatic milestones it reaches. |
| `phil:milestones:unlock <goal> <milestone>` | Unlocks a milestone by the administration; `--revoke` takes the unlock back. |
| `phil:milestones:close <goal>` | Closes the goal. |
| `phil:milestones:advance [goal]` | Unlocks the milestones the goals reach without a count, for one goal or all. |

Each command fails, with its reason, on an unknown goal or milestone and on a value the goal refuses.

A goal that counts days unlocks its milestones when it is refreshed. Run `phil:milestones:advance` from a cron job,
or from the Scheduler of the application:

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('milestones')]
final class MilestonesSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(RecurringMessage::every('1 hour', new RunCommandMessage('phil:milestones:advance')));
    }
}
```
