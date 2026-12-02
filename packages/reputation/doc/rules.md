# Rules

`ReputationRules` says how reputation is earned.

| Rule | Default | Bounds |
|---|---|---|
| Kinds of recognition, each with its points and whether they count toward the cap | see below | 1 to 32 kinds, 1 to 1000 points each |
| Starting points, where every member starts | 1 | 0 to 1000 |
| Floor, under which no member falls | 1 | 0 up to the starting points |
| Daily cap on capped points | 200 | 1 to 100 000 |
| Serial voting threshold: recognitions from one peer to the same member in a day | 5 | 2 to 100 |
| Time zone in which a day starts | `UTC` | any zone PHP knows |

A kind of recognition earns points, never takes any: there is no downvote to configure.

## The default rules

`ReputationRules::default()` suits a community of questions and answers:

| Kind | Points | Capped |
|---|---|---|
| `helpful` | 10 | yes |
| `accepted` | 15 | no |
| `edit_approved` | 2 | yes |

A member who receives twenty `helpful` in a day earns 200 points; the twenty-first counts nothing that day, unless one
of the others is withdrawn. An accepted answer counts past the cap: one person chose it, and only once per subject.

## The configuration

`ReputationRules::fromArray()` reads a YAML or JSON configuration strictly: an unknown key, a value of the wrong type
or out of its bounds is refused with `InvalidReputationRules`, whose message names the key.

```yaml
starting_points: 1
floor: 1
daily_cap: 200
serial_threshold: 5
timezone: America/Toronto
kinds:
    helpful: 10                         # capped
    accepted: { points: 15, capped: false }
    thanked: { points: 2 }
```

A kind is named by 1 to 64 lowercase letters, digits or `_`, starting with a letter. Its points come alone, or in a
map of `points` and `capped`, which is `true` when left out. Every key but `kinds` has the default of the table above.

Changing the rules changes how the whole ledger is read: lowering the cap or the points of a kind lowers every
member's reputation at once, since the points are never stored. A kind removed from the rules is no longer given; the
recognitions already recorded keep the points they were given with.

## Choosing the numbers

- **The floor** keeps a member visible after a correction, and stops a reputation from becoming a debt: a member at the
  floor earns again from there.
- **The cap** limits what a popular day brings, so that the reputation measures help over time, not a viral moment.
- **The threshold** names how many recognitions from one peer to the same member in a day look like a favour rather
  than reading: five by default, fewer on a small community where one person may read everything someone writes.
- **The time zone** sets when the cap starts again: the one of the community, or `UTC` for a community spread over
  the world.
