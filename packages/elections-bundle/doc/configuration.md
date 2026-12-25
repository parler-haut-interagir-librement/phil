# Configuration

```yaml
# config/packages/phil_elections.yaml
phil_elections:
    enabled: true
    store: doctrine
    connection: default
    policy: null
    managers: ['member-1']
    scope_managers:
        forum: ['member-4']
    scrutineers: ['member-2', 'member-3']
    member_kind: member
    max_candidacies: 100
    decorate_poll_policy: true
    stand_in: deleted-member
    stand_in_name: 'Former member'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `store` | `doctrine` | Where the elections are kept: `doctrine`, on a DBAL connection, or `memory`, for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `policy` | `null` | The service, an `ElectionPolicyInterface`, that decides who manages, stands, votes and scrutinizes; when `null`, the members below. |
| `managers` | `[]` | The members who manage the elections of every scope, when no policy is named. |
| `scope_managers` | `{}` | The members who manage the elections of a scope, by scope, when no policy is named. |
| `scrutineers` | `[]` | The members who scrutinize every election, when no policy is named; when empty, the managers of its scope do. |
| `member_kind` | `member` | The kind of resource of a member, as phil/poll-bundle names a voter: `member:<identifier>`. |
| `max_candidacies` | `100` | The candidacies an election holds at most, standing or not, from 2 to 100: a ballot names at most 100 options. |
| `decorate_poll_policy` | `true` | Decorates the policy of phil/poll-bundle, so that the polls of the elections are managed by their election alone and voted in under the election policy. |
| `stand_in` | `deleted-member` | The member the elections and candidacies of an erased account are given to; a candidacy adds its own identifier to it. |
| `stand_in_name` | `Former member` | The name an erased candidate is shown under. |

Without a policy, every member may stand and vote: an application with thresholds — a reputation, a seniority, a
membership — names its own policy, see [Extension points](extension-points.md).

The services take their clock from the service `phil_elections.clock`, Symfony's global clock, and draw the order of
the ballot with the service `phil_elections.randomizer`, a `Random\Randomizer` on the secure engine.
