# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the goals from elsewhere than the configuration | Alias `Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface` to your own service, which gives `GoalDefinition` objects. |
| Keep the counters elsewhere than the bundle's table | Alias `Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface` to your own service; `exclusively()` must run its work under a lock of the goal. |
| Say what an event counts | Implement `Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface` on the event. |
| React to an unlock, a revoke or a close | Listen to `MilestoneUnlocked`, `MilestoneRevoked` or `GoalClosed` on the event dispatcher. |
| Change the progress bar | Override `@PhilMilestones/progress.html.twig`, or write your own template with `milestones_goal()` and `milestones_progress()`. |
