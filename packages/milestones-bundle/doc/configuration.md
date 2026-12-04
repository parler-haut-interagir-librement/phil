# Configuration

```yaml
# config/packages/phil_milestones.yaml
phil_milestones:
    goals:
        pledges:
            counter: amount
            milestones:
                - { id: first-thousand, threshold: 100000, label: 'A thousand dollars' }
                - { id: secret-chapter, threshold: 250000, visibility: hidden, reward_term: until_close }
                - { id: printed-book, threshold: 500000, unlock: by_administration }
            count:
                - { event: App\Event\OrderPaid }
                - { event: App\Event\OrderRefunded }
        launch-week:
            counter: day
            start: '2026-12-01 00:00'
            timezone: America/Toronto
            milestones:
                - { id: day-three, threshold: 3 }
                - { id: last-day, threshold: 7 }
```

## `goals`

The goals, by identifier: a lowercase letter or digit, then up to 63 lowercase letters, digits, `-` or `_`. The
configuration defines up to 1,000 goals; a goal defined wrong fails the container's build.

| Option | Default | Meaning |
|---|---|---|
| `counter` | required | What the counter counts: `amount` in the smallest unit of a currency, `people`, `day` of the goal from its start, or a value `entered` by hand. |
| `start` | `null` | The first instant of a goal that counts days, read in `timezone`; such a goal needs one, and no other goal takes one. |
| `timezone` | `UTC` | The time zone of `start`, whose midnights begin the days. |
| `milestones` | required | The milestones, 1 to 200, in any order: they are sorted by threshold. |
| `count` | `[]` | The application's events that count toward the goal; a goal that counts days takes none. |

## `goals.*.milestones`

| Option | Default | Meaning |
|---|---|---|
| `id` | required | The milestone's identifier, unique in the goal, of the same form as a goal's. |
| `threshold` | required | The counter value that reaches the milestone, 1 or more. |
| `unlock` | `automatic` | `automatic` when the counter reaches it, or `by_administration`. |
| `visibility` | `published` | `published`, or `hidden` until it unlocks. |
| `reward_term` | `kept` | Whether its reward is `kept` after the goal closes, or lasts `until_close`. |
| `label` | `null` | The words shown for the milestone, 1 to 200 characters; its identifier when left out. |

## `goals.*.count`

| Option | Default | Meaning |
|---|---|---|
| `event` | required | The event class, exactly: a subclass is wired on its own. |
| `by` | `1` | What each event adds, from -1,000,000,000 to 1,000,000,000, below 0 to take away; an event that implements `CountsTowardGoalsInterface` says it instead. |

The bundle listens to each wired class on the event dispatcher. See [Goals and counting](goals.md).
