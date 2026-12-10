# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Say who bookmarks and who sees a target | Implement `TargetPolicyInterface` and name the service in `phil_bookmarks.policy` |
| Lead the addresses of a bookmark file to your targets | Implement `TargetLinksInterface` and name the service in `phil_bookmarks.links`, see [Bookmark files](bookmark-files.md) |
| Render the pages | Render the templates of `@PhilBookmarks` from your controllers, see [Templates](templates.md), or write your own |
| Keep the bookmarks elsewhere | Implement `BookmarkRepositoryInterface` and alias it to your service |
| Tell a member of a reminder | Listen to `BookmarkReminderDue` |
| Follow the bookmarks | Listen to `BookmarkAdded` and `BookmarkRemoved` |

## The policy

```php
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

final readonly class CoursePolicy implements TargetPolicyInterface
{
    public function canBookmark(string $member, Target $target): bool
    {
        return $this->courses->canRead($member, $target->type, $target->id);
    }

    public function canSee(?string $viewer, Target $target): bool
    {
        return null !== $viewer && $this->courses->canRead($viewer, $target->type, $target->id);
    }
}
```

`canBookmark()` is asked at each `add()`, even for a target the member already keeps. `canSee()` is asked for each
bookmark of a shared list, with null for a visitor who is not signed in. `OpenTargetPolicy`, the default, answers yes
to both.

## The events

The events are PSR-14 events that carry identifiers only — the bookmark, the member, the target type and identifier —,
dispatched when an event dispatcher is registered:

| Event | When |
|---|---|
| `BookmarkAdded` | A member bookmarked a target they had not kept yet; not for a target already kept. |
| `BookmarkRemoved` | A member removed a bookmark, by `remove()` or `toggle()`. |
| `BookmarkReminderDue` | A reminder came due, after its batch was saved as sent. |

## The store

`BookmarkRepositoryInterface` keeps the bookmarks and lists; `DoctrineBookmarkRepository` and
`InMemoryBookmarkRepository` pass the same contract of tests. A store saves each write when its method returns, or when
the outermost `transactional()` returns, and stays usable after a refusal thrown in a transaction.
