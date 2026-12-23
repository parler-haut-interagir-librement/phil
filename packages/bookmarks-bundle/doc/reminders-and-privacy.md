# Reminders and privacy

## Dated reminders

```php
$bookmarks->remind($memberId, $bookmarkId, new DateTimeImmutable('2027-01-10 08:00'));
$bookmarks->remind($memberId, $bookmarkId, null); // takes the reminder away
```

A reminder is set in the future, ten years ahead at most. `Reminders::sendDue()` sends the reminders due, the earliest
first, in a batch of 1 to 1,000; the command does the same:

```sh
php bin/console phil:bookmarks:remind --limit=100
```

Each batch is saved as sent in one transaction, then one `BookmarkReminderDue` is dispatched by reminder. The
application tells its member in a listener, by `phil/notifications-bundle` or its own channel:

```php
#[AsEventListener]
public function __invoke(BookmarkReminderDue $due): void
{
    $this->notifier->send($due->member, 'bookmark_reminder', ['target' => $due->targetType.':'.$due->targetId]);
}
```

Run one command at a time: two running together could read the same batch before either saves it, and remind a member
twice. A cron line under `flock`, or a schedule of symfony/scheduler with a lock, keeps it to one.

## Removed and renamed targets

`BookmarkMaintenance` hears what the application says of its targets:

```php
$maintenance->targetRemoved(new Target('lesson', '42'));                       // the bookmarks stay, marked removed
$maintenance->targetRelabelled(new Target('lesson', '42'), 'Linear algebra, 2nd part');
```

A bookmark whose target was removed keeps its label, and `isTargetRemoved()` lets the page say "content removed"
instead of dropping it without a trace; the first date is kept. Both calls answer how many bookmarks changed.

## Export and erasure

```php
$data = $maintenance->export($memberId); // lists and bookmarks, for an access request
$maintenance->forget($memberId);         // erases every bookmark and every list of the member
```

The export holds the member's lists, with when each was shared, and their bookmarks — target, label, note, list, the
dates of the reminder, of its sending, of the removal and of the creation —, without the shared links, which only exist
as hashes. The bundle keeps no email address: a member is the identifier the
application gives.

With phil/privacy-bundle installed, `BookmarksPrivacy` does both in a person's access and erasure requests, as the module
`bookmarks`, with nothing to configure.
