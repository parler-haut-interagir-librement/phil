# Trust levels

The reputation opens no right alone. It joins the activity `phil/trust-levels` evaluates, as one more metric, and the
ladder decides what a level asks for.

```php
use Phil\Reputation\ReputationMetric;
use Phil\TrustLevels\Activity;

$activity = ReputationMetric::into(
    new Activity($joinedAt, ['approved_contributions' => 12]),
    $reputation->standingOf($member),
);

$trust->evaluate($member, $activity);
```

The metric is named `reputation`, or the name given as the last argument. A level then asks for it like any count:

```yaml
levels:
    -   name: regular
        requires: { at_least: { approved_contributions: 20, reputation: 200 } }
        keeps: { at_least: { approved_contributions: 10, reputation: 150 } }
```

`ReputationChanged` is the moment to evaluate the member again: listen to it and call `evaluate()` with the new
standing.

## Showing the reputation

- Name what the number measures, such as "help recognized by peers", rather than a bare score.
- Showing the number beside a name is the member's choice; the library gives no ranking of members.
- The history explains every point to the member; the "not helpful" signals stay theirs alone.
