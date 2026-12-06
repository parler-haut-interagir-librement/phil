# Configuration

The bundle's configuration lives under `phil_trust_levels`. Every option has a default; this example sets each one:

```yaml
# config/packages/phil_trust_levels.yaml
phil_trust_levels:
    enabled: true
    ladder:
        newcomer_period: P3D
        grace: P30D
        levels:
            - { name: visitor }
            - { name: learner, requires: { member_for: P1D, at_least: { lessons_completed: 1 } } }
            - { name: mentor, requires: { member_for: P30D, at_least: { answers_accepted: 10 } }, keeps: { at_least: { answers_accepted: 8 } } }
            - { name: staff, manual: true }
        privileges:
            post_links: learner
            create_group: learner
            hide_content: mentor
            pseudonym: mentor
    store: doctrine
    connection: default
    table_prefix: phil_trust_
    evaluation:
        activity_source: App\Trust\MemberActivity
        batch: 500
        schedule:
            enabled: true
            every: '1 day'
            time: '03:00'
    lock:
        factory: lock.factory
        ttl: 30
    pseudonyms:
        key: '%env(TRUST_PSEUDONYMS_KEY)%'
        privilege: pseudonym
    moderation:
        enabled: true
        privilege: hide_content
    privacy:
        enabled: true
    notifications:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `ladder` | `null` | The ladder, in the format of `TrustLadder::fromArray()` of `phil/trust-levels`: `levels` from the entry level up, `privileges`, `newcomer_period`, `grace`. `null` gives `TrustLadder::default()`: newcomer, basic, member, regular, and leader set by hand. A ladder the library refuses stops the build of the container with the library's reason. |
| `store` | `doctrine` | Where levels and pseudonyms are kept: `doctrine`, or `memory` for tests, which forgets them with the process. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `table_prefix` | `phil_trust_` | The prefix of the tables `<prefix>member` and `<prefix>pseudonym`: a lowercase letter, then up to 39 lowercase letters, digits or `_`. |
| `evaluation.activity_source` | `null` | The service, an `ActivitySourceInterface`, that measures the members. Without it, evaluations change nothing and a release is refused. |
| `evaluation.batch` | `500` | How many members a page of the activity source holds, from 1 to 1,000. |
| `evaluation.schedule.enabled` | `false` | Registers the schedule `phil_trust_levels`, with symfony/scheduler installed. |
| `evaluation.schedule.every` | `1 day` | The period of the evaluation of every member: a positive relative time, such as `12 hours`. |
| `evaluation.schedule.time` | `03:00` | The UTC time of day, `HH:MM`, the first run starts at. |
| `lock.factory` | `lock.factory` | The service, a Symfony `LockFactory`, of the lock per member. When it is `null`, or the service does not exist, the changes of a member run without a lock. |
| `lock.ttl` | `30` | Seconds a lock lasts when its process dies before releasing it; 1 at least. |
| `pseudonyms.key` | `null` | The key of at least 32 bytes the pseudonyms are drawn with. Read it from the secrets vault, never write it in the file. Without it, the `Pseudonyms` service is not registered. |
| `pseudonyms.privilege` | `pseudonym` | The privilege that opens pseudonyms. |
| `moderation.enabled` | `true` | Gives phil/moderation-bundle, when installed, the members trusted to hide a content. |
| `moderation.privilege` | `hide_content` | The privilege that lets a member hide a content until the moderation reviews it. |
| `privacy.enabled` | `true` | Answers the export and the erasure of phil/privacy-bundle, when installed, for the `doctrine` store. |
| `notifications.enabled` | `true` | Tells a member through phil/notifications-bundle, when its bundle is registered, that their level rose or fell. |

Privileges are names of 1 to 64 lowercase letters, digits or `_`, starting with a letter; a privilege the ladder does
not open is allowed to nobody.
