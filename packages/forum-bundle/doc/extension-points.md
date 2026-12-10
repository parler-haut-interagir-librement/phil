# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who reads, posts, votes and moderates | Implement `Application\Contract\ForumPolicyInterface` and name the service under `policy` |
| Name the new accounts | Implement `Application\Contract\NewcomersInterface` and name it under `newcomers.service`, or name a `TrustLevels` service under `newcomers.trust_levels` |
| Refuse replies between members another way | Alias `Application\Contract\InteractionsInterface` to your own service |
| Keep the forums elsewhere | Alias `Domain\Contract\ForumRepositoryInterface` to your own service; the contract tests of `tests/Unit/Infrastructure/RepositoryContract.php` describe what it must do |
| Weigh the votes and the age otherwise | Name a `Phil\Ranking\Ranker` service under `ranker` |
| Render the pages | Render `@PhilForum/threads.html.twig` and `thread.html.twig` from your controllers, see [Templates](templates.md), or read `ForumPages` in your own templates |
| React to a change | Listen to the events of `Domain\Event`: notifications, search, activity feeds |
| Run the maintenance on your own schedule | Call `Application\ForumMaintenance`, or run `phil:forum:maintain` |

The services the bundle registers hold no state between requests; a service that replaces one must hold none either,
or reset it through `kernel.reset`.
