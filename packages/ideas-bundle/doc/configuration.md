# Configuration

The bundle's configuration lives under `phil_ideas`. Every option has a default; the example sets them all:

```yaml
# config/packages/phil_ideas.yaml
phil_ideas:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: ['member-1']
    board_moderators:
        product: ['member-2']
    ranker: ~
    board_rules: ~
    support_budget: 10
    response_threshold: 100
    boards:
        course-42: { support_budget: 3 }
        community: { response_threshold: ~ }
    consultations:
        enabled: true
        service: ~
        member_kind: user
    stand_in: deleted-member
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the ideas are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, an `IdeasPolicyInterface`, that decides who submits, supports and moderates. When null, every member submits and supports, and the members below moderate. |
| `moderators` | `[]` | The members who moderate every board, when no policy is named. |
| `board_moderators` | `{}` | The members who moderate a board, by board key, when no policy is named. |
| `ranker` | `null` | The service, a `Phil\Ranking\Ranker`, that computes the Hot key; one with the default policy of phil/ranking when null. |
| `board_rules` | `null` | The service, a `BoardRulesInterface`, that gives the budget and the threshold of each board; when null, the three options below. |
| `support_budget` | `null` | The supports a member may have active on a board at once, 1 to 1,000; null for no limit. |
| `response_threshold` | `null` | The supports after which an idea awaits an official response, 1 to 1,000,000; null for none. |
| `boards` | `{}` | The budget and the threshold of some boards, by board key, in place of the two above. A key left out keeps the value above; `~` sets none. |
| `consultations.enabled` | `false` | Registers the service `Consultations`. |
| `consultations.service` | `null` | The service, a `ConsultationPollsInterface`, that runs the polls; the adapter of phil/poll-bundle when null. |
| `consultations.member_kind` | `user` | The kind of resource the members are to phil/poll-bundle: a member `member-9` votes and creates as `user:member-9`. |
| `stand_in` | `deleted-member` | The member the ideas, updates and consultations of an erased account are given to. |

A board is any key the application chooses — 1 to 191 letters, digits, `.`, `_`, `:`, `/` or `-` — such as `product`,
`course:42` or `group/7`. The bundle keeps no list of boards: an idea submitted to a new key opens it.
