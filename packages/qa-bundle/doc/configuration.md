# Configuration

The bundle's configuration lives under `phil_qa`:

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: [member-1, member-2]
    ranker: ~
    reputation:
        service: Phil\Reputation\Reputation
        kinds:
            question_upvoted: helpful
            answer_upvoted: helpful
            answer_accepted: accepted
    user_blocks: Phil\UserBlocks\UserBlocks
    one_answer_per_member: true
    reminder_days: 7
    stand_in: deleted-member
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the questions, answers and votes are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `QaPolicyInterface`, that decides who asks, answers, votes and moderates. When null, every member asks, answers and votes, and the members of `moderators` moderate. |
| `moderators` | `[]` | The members who moderate every section when `policy` is null. |
| `ranker` | `null` | The service, a `Phil\Ranking\Ranker`, that computes the Hot key and sorts the answers by votes; one with the default policy of `phil/ranking` when null. |
| `reputation.service` | `null` | The service, a `Phil\Reputation\Reputation`, in which votes and accepted answers recognize their authors; no reputation when null. It needs `phil/reputation`. |
| `reputation.kinds` | see above | The kind of recognition of the rules of `phil/reputation` for each reason; a reason set to null gives no reputation. A kind is a lowercase letter, then up to 63 lowercase letters, digits or `_`. |
| `user_blocks` | `null` | The service, a `Phil\UserBlocks\UserBlocks`, whose [blocks](questions-and-answers.md#blocks) refuse the answers and votes between two members; none when null. It needs `phil/user-blocks`. |
| `one_answer_per_member` | `true` | Whether a member answers a question once, and revises that answer afterwards. |
| `reminder_days` | `null` | The days, 1 to 365, after which an answered question without an accepted answer reminds its author, once; never when null. |
| `stand_in` | `deleted-member` | The member the questions and answers of an erased account are given to. |
