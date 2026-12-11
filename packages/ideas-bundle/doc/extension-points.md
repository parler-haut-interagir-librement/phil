# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who submits, supports and moderates | Implement `Application\Contract\IdeasPolicyInterface` and name the service under `policy` |
| Keep the budget and the threshold of each board elsewhere | Implement `Application\Contract\BoardRulesInterface` and name the service under `board_rules` |
| Run the consultations on another voting system | Implement `Application\Contract\ConsultationPollsInterface` and name the service under `consultations.service` |
| Keep the ideas elsewhere | Alias `Domain\Contract\IdeaRepositoryInterface` to your own service; the contract tests of `tests/Unit/Infrastructure/RepositoryContract.php` describe what it must do |
| Weigh the supports and the age otherwise | Name a `Phil\Ranking\Ranker` service under `ranker` |
| React to a change | Listen to the events of `Domain\Event`: notifications of the followers, search, activity feeds |
| Change the pages | Override the templates or their blocks, as [Templates](templates.md) explains |
| Run the maintenance on your own schedule | Call `Application\IdeasMaintenance` and `Application\Consultations::closeDue()`, or run `phil:ideas:maintain` |

The services the bundle registers hold no state between requests; a service that replaces one must hold none either,
or reset it through `kernel.reset`.
