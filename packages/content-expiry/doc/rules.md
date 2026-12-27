# Rules and status

## The rule of a kind

```php
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;

$rules = new ExpiryRules(
    new ExpiryRule('article', datedAfterDays: 730),
    new ExpiryRule('procedure', reviewEveryDays: 180, remindDaysBefore: 14),
    new ExpiryRule('job_offer', expiresAfterDays: 60, action: 'unpublish'),
);
```

| Setting | Effect | Default |
|---|---|---|
| `datedAfterDays` | From this age, readers are told that the content may be out of date | Never |
| `reviewEveryDays` | How long a verification holds | No verification |
| `remindDaysBefore` | How long before its end the reviewer is reminded, 0 to 365 | 14 |
| `expiresAfterDays` | The life of a content that has no expiry date of its own, from when it is followed | None |
| `action`, `target` | What happens at the expiry date, and what the action needs | `mark` |

A delay is 1 to 36,500 days of 24 hours. A kind without a rule has no delay of its own; its contents may still have a
reviewer, an embargo and an expiry date.

A content of a kind with a rule is followed from its first publication, by `TrackPublishedContent`, or by the command
with `--track`. A content without an address announces no publication: when a kind has some, run the command with
`--track` every day. Changing a rule changes the age at once. The dates already set stay until the next verification.

## The age

The age counts from the last publication, or from the last verification when it is more recent: a page someone has just
verified is not out of date because it is old. Publishing a small correction also makes a content younger.

## The status

`Freshness::of()` gives the state of a content in one language, `ofLanguages()` that of each of its languages. The
status is the most pressing one:

| Status | When |
|---|---|
| `embargoed` | Its embargo has not ended |
| `expired` | Its expiry date has come, even if its action has not been applied yet |
| `unverified` | Its verification has lapsed, or never came in time |
| `review_due` | Its verification lapses soon |
| `dated` | It is old enough for readers to be told |
| `current` | None of these |

The state also says whether the content is online, its age, and whether another version is online than the one verified.
`warnsReaders()` is true for a content that is expired, not verified or old.
