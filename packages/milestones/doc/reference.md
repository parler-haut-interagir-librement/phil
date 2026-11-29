# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Goal` | A counter and its milestones: advancing, an administrator's unlock, progress. |
| `Milestone` | One threshold of a goal: how it unlocks, its visibility and its reward term. |
| `CounterKind` | What a goal counts: an amount, people, the day, or an entered value. |
| `Counter` | The day of a goal, worked out from its start. |
| `Unlock` | Automatic or by administration. |
| `Visibility` | Published or hidden until unlocked. |
| `RewardTerm` | Kept after the goal closes, or until the close. |
| `Unlocks` | The milestones unlocked and when, the close, and their stored text. |
| `Advance` | The unlocks to store and the events of one change. |
| `MilestoneUnlocked` | The event of one milestone unlocked, with identifiers only. |
| `Progress` | Where a goal stands: reached, unlocked, awaiting approval, visible, next, rewards. |
| `ProductionThreshold` | An item made only on enough orders before a deadline. |
| `ProductionStatus` | Open, confirmed or cancelled. |
| `Exception\MilestonesExceptionInterface` | Every exception of the package. |
| `Exception\InvalidMilestone` | A value outside its bounds. |
| `Exception\InvalidUnlock` | An unlock the library refuses, or stored unlocks that do not read back. |

The constructor of `Progress` and the static method `Milestone::checkId()` are marked `@internal`: `Goal::progress()`
builds a progress, and the method checks the identifiers the public types take.
