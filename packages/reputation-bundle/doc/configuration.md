# Configuration

Every option has a default.

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Turns the whole bundle off. |
| `rules` | `null` | The rules, in the format of `ReputationRules::fromArray()`; the default rules when null. |
| `store` | `doctrine` | `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `table_prefix` | `phil_reputation_` | The prefix of the table, `<prefix>entry`. |
| `subjects` | `null` | The `SubjectDirectoryInterface` service; every contribution is hidden when null. |
| `lock.factory` | `lock.factory` | The `LockFactory` service; no lock when null, or when the default one is missing. |
| `lock.ttl` | `30.0` | Seconds a lock lasts when its process dies. |
| `cache.pool` | `cache.app` | The cache pool of the standings; no cache when null, or when the default one is missing. |
| `cache.ttl` | `300` | Seconds a standing is kept at most, 1 to 86,400. |
| `pages.enabled` | `false` | Registers the controllers and the voter of the pages. |
| `pages.layout` | `@PhilReputation/layout.html.twig` | The template the pages extend. |
| `pages.current_member` | `null` | The `CurrentMemberInterface` service; the user identifier when null. |
| `pages.moderator_role` | `ROLE_MODERATOR` | The role that reads and corrects the reputation of members. |
| `pages.history` | `50` | Lines of a history on a page, 1 to 500. |
| `trust_levels.enabled` | `true` | Links phil/trust-levels-bundle, when installed. |
| `trust_levels.metric` | `reputation` | The name of the metric in the ladder. |
| `moderation.target_type` | `null` | The target type of members in phil/moderation-bundle; no report when null. |
| `moderation.reason` | `other` | The reason of those reports. |
| `privacy.enabled` | `true` | Answers phil/privacy-bundle, when installed, for the Doctrine store. |

## The rules

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    rules:
        starting_points: 1
        floor: 1
        daily_cap: 200
        serial_threshold: 5
        timezone: America/Toronto
        kinds:
            helpful: { points: 10 }
            accepted: { points: 15, capped: false }
            translation_reviewed: { points: 5 }
```

A wrong rule stops the build of the container. The points are read from the ledger, so a daily limit changed today also
applies to past days; the points of a kind apply to new recognitions only. Keep the time zone once the ledger has
entries: each one is kept with its day.

Name a kind of yours in the translation domain `phil_reputation`, under `kind.translation_reviewed`; the page shows the
name of the kind otherwise.
