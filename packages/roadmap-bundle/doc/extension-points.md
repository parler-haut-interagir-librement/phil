# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who edits a roadmap | Implement `Application\Contract\RoadmapPolicyInterface` and name the service under `policy` |
| Keep the items elsewhere | Alias `Domain\Contract\RoadmapRepositoryInterface` to your own service; the contract tests of `tests/Unit/Infrastructure/RepositoryContract.php` describe what it must do |
| React to a change | Listen to the events of `Domain\Event`: supporters told of a shipped item, search, activity feeds |
| Tell the authors of the ideas otherwise | Turn `notifications.enabled` off and listen to `IdeaLinked`, `ItemMoved`, `ItemShipped` and `ItemDropped` |
| Change the pages | Override the templates or their blocks, as [Templates](templates.md) explains |
| Keep the counts in step yourself | Turn `listen_to_ideas` off and call `Links::supportsChanged()`, `merged()` and `deleted()`, or `RoadmapMaintenance::recount()` |

The services the bundle registers hold no state between requests; a service that replaces one must hold none either,
or reset it through `kernel.reset`.
