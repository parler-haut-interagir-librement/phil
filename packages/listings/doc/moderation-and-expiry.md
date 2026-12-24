# Moderation and expiry

## Moderation before or after publication

A kind's `moderation` is `Moderation::BeforePublication` or `Moderation::AfterPublication`.

- **Before publication**: `submit()` sends a listing to `pending_review`, and nobody else sees it until a moderator
  calls `approve()`, which publishes it, or `reject()`, which returns it to its author with a `ModerationReason`. A
  published listing that is edited goes back to `pending_review`, with its expiry kept. So does an expired one, which
  `extend()` and `relaunch()` refuse until a moderator approves it: approval publishes it for a whole `lifetimeDays`. An
  expired listing left as it was is extended or relaunched without a moderator.
- **After publication**: `submit()` publishes a listing at once. Members report what should not be there.

A moderator can `remove()` a pending, published, hidden or expired listing for good, with its reason. The reasons are
keys — `spam`, `off_topic`, `unsafe` — that the application translates and lists.

## Reports

`report($policy, $reporter, $at)` counts a member's report on a visible listing; the author cannot report their own,
and a listing that is not visible cannot be reported. A member's second report changes nothing. The report that
brings the distinct reporters to the kind's `reportsToHide` turns the listing `hidden`, under every kind of
moderation: it leaves the view until a moderator restores it with `approve()`, which clears the reports and keeps its
expiry while it lies ahead, or removes it with `remove()`.

The reports themselves — their reason, their text, the queue a moderator reads — are the application's, or a
moderation bundle's: the listing counts the reporters it needs to decide when to hide.

## Expiry

A listing is published for the kind's `lifetimeDays` from its publication; past `expiresAt`, `isVisibleAt()` is
false. `at($at)` turns a published listing past its expiry into an expired one, for a scheduler that keeps statuses
current; an expired listing keeps everything else.

## Reminders

`needsReminderAt($policy, $at)` is true when the author should be reminded to extend: the listing is visible, it may
still be extended, `$at` is within the kind's `reminderDays` of its expiry, and no reminder was sent since its last
extension. The application sends the reminder — a notification carrying the listing's identifier — then saves
`markReminded($at)`. A kind with `reminderDays: 0` never reminds. In this sketch, `$store` is the application's store
of listings and `RemindToExtend` its message:

```php
foreach ($store->publishedExpiringBefore($now->modify('+7 days')) as $listing) {
    if ($listing->needsReminderAt($policies->get($listing->kind), $now)) {
        $bus->dispatch(new RemindToExtend($listing->id->value));
        $store->save($listing->markReminded($now));
    }
}
```

## Extensions

`extend($policy, $at)` adds the kind's `extensionDays` to a published or expired listing, counted from its expiry
or from `$at`, whichever is later: an early extension loses no day, a late one starts from today. An expired listing
is published again. Each extension counts against the kind's `maxExtensions`; past it, `extend()` throws
`ForbiddenTransition`, and the author writes a new listing. The reminder is due again before the new expiry.

## Edits and relaunches

Members answer what they read: a listing that changes days later misleads those who already responded. The author
therefore rewrites a published listing with `editByAuthor()` during the kind's `editHours`, 24 by default, counted from
its publication; past them it throws `ForbiddenTransition`, and only the team rewrites it, with `edit()`. A draft and a
rejected listing are always the author's to edit. `isEditableByAuthorAt($policy, $at)` tells a page whether to show the
button:

```php
$listing = $listing->isEditableByAuthorAt($policy, $now)
    ? $listing->editByAuthor($policy, $title, $criteria, $location, $minimumAge, $now)
    : $listing->relaunch($policy, $now);
```

`relaunch($policy, $at)` publishes a published or expired listing anew: `publishedAt` becomes `$at`, the expiry is a whole
`lifetimeDays` away — or stays where it was when that is later —, the reminder is due again and the hours to edit start
over. A relaunch counts against `maxExtensions` as an extension does, so that no listing lives forever.
