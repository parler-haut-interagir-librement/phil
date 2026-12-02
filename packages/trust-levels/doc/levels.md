# Levels

A ladder lists levels from the entry level up. Its order is the only order there is: a level is above every level
written before it. No number is shown or kept, and a member never sees a score — only what the level lets them do.

## The ladder

```yaml
newcomer_period: P3D   # how long a member is shown as new
grace: P30D            # how long a level is kept once the activity no longer keeps it
levels:
  - name: newcomer
  - name: basic
    requires: { member_for: P1D, at_least: { approved_contributions: 1 } }
    keeps: {}
  - name: member
    requires:
      member_for: P14D
      at_least: { approved_contributions: 10 }
      at_most: { upheld_reports_90d: 0 }
    keeps: { at_most: { upheld_reports_90d: 2 } }
  - name: regular
    requires: { member_for: P60D, at_least: { contributions_90d: 20 }, at_most: { upheld_reports_90d: 0 } }
    keeps: { at_least: { contributions_90d: 15 }, at_most: { upheld_reports_90d: 1 } }
  - name: leader
    manual: true
privileges:
  post_links: basic
  post_images: basic
  create_group: member
  hide_content: regular
  pseudonym: regular
```

`TrustLadder::fromArray()` reads this array, as a YAML or JSON file gives it, and refuses with `InvalidTrustLadder`
anything else: an unknown key, a name that is not 1 to 64 lowercase letters, digits or `_`, a duration that is not
ISO 8601 or is longer than ten years, a privilege opened at a level the ladder does not have. A ladder holds 1 to 16
levels, 64 privileges and, per level, 16 requirements to reach it and 16 to keep it. `TrustLadder::default()` is the
ladder above.

The **entry level** is where every member starts: it asks for nothing and is never granted by hand.

## Requirements

A requirement reads the `Activity` the application gives:

| Key | Met when |
|---|---|
| `member_for: P7D` | The member joined at least that long ago. |
| `at_least: { metric: n }` | The count of the metric is `n` or more. |
| `at_most: { metric: n }` | The count of the metric is `n` or less. |

The metrics are the application's: counts of acts it measures, such as contributions approved, reports upheld against
the member, or contributions over the last ninety days. A metric the activity does not give counts zero. The library
reads acts only, never what a member reads or how long they stay on a page.

```php
use Phil\TrustLevels\Activity;

$activity = new Activity($member->joinedAt(), [
    'approved_contributions' => 42,
    'contributions_90d' => 18,
    'upheld_reports_90d' => 0,
]);
```

An activity gives at most 64 metrics, each a whole number from zero.

## Evaluation

`TrustLevels::evaluate($member, $activity)` decides the member's level, saves it, and gives a `TrustChange` when the
level moved, or `null`:

1. **Up.** The member climbs to the next level while its requirements are met, several levels in one evaluation. The
   climb stops under a manual level and under a restriction.
2. **Kept.** When the activity no longer meets what keeps the level, the member keeps it for its grace — the level's
   own `grace`, else the ladder's. The grace starts at the first evaluation that finds the level not kept, and starts
   over from zero once the activity keeps it again.
3. **Down.** When the grace has run out, the member goes down to the highest level the activity keeps.

What keeps a level defaults to what reaches it. Lower requirements to keep it leave a margin, so that a member near a
threshold does not lose and regain the level from one evaluation to the next. A count that only grows — contributions
since joining — keeps a level forever; a count over a window — contributions over ninety days — lets it go when the
member stops.

The application evaluates when the activity changes: after a contribution is approved, a report upheld, or on a daily
schedule for the counts over a window. An evaluation that changes nothing writes nothing, except the start or the end
of a grace.

## Newcomers

`TrustLevels::isNewcomer($joinedAt)` says whether the member joined less than the ladder's `newcomer_period` ago, so
that the application marks their first contributions and others are patient with them.

## Levels set by hand

```php
$trust->grant('member-7', 'leader', 'moderator-2', 'Runs the study group');
$trust->restrict('member-9', 'basic', 'moderator-2', 'Links to spam in three courses');
$trust->release('member-9', 'Appeal accepted', $activity);
```

- **A grant** is a floor: the member stands at least at that level, whatever the activity. A manual level is held
  only under a grant.
- **A restriction** is a ceiling, applied at once: the member stands at most at that level, whatever the activity.
- **A release** lifts the pin and lets the activity decide again, at once; a member who held a manual level falls to
  the highest level the activity keeps.

A member holds one pin at the most; a new grant or restriction replaces it. The pin keeps who set it, why and when.
Each change by hand carries its reason in `TrustChange::$note`, for the explanation shown to the member.

## Changes

A `TrustChange` names the member, the level before and after, whether it went up, the `ChangeReason` — promoted,
demoted, granted, restricted or released —, the privileges it opened (`unlocked`) and those it closed (`lost`), in the
order of the configuration. The dispatcher receives it in a `TrustLevelChanged`, after the state is saved, so that the
application announces "you can now post links" or explains a loss.

## Changing the ladder

A member stored at a level the ladder no longer has stands at the entry level until the next evaluation climbs them
back; a pin at such a level is dropped.
