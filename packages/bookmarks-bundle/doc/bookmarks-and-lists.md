# Bookmarks and lists

## Targets

A bookmark points to a target the application names: a `Target` of a type and an identifier.

```php
use Phil\BookmarksBundle\Domain\ValueObject\Target;

$target = new Target('lesson', '42');
$target->key(); // "lesson:42"
```

A type is 1 to 64 lowercase ASCII letters, digits, `.`, `_` or `-`, starting with a letter, and never holds `:`; the
key `type:id` of two targets is therefore never the same. An identifier is 1 to 191 bytes of printable UTF-8, without
spaces. The bundle never reads the target itself: the application says whether it exists and who reads it, through its
[policy](extension-points.md).

## Adding, removing, toggling

`Bookmarks` is the service of a member's bookmarks. A member is a stable identifier of 1 to 191 bytes, never an email
address.

```php
$bookmark = $bookmarks->add($memberId, $target, $lesson->getTitle());
$bookmarks->remove($memberId, $bookmark->id());
$bookmark = $bookmarks->toggle($memberId, $target, $lesson->getTitle()); // null when it was removed
```

- A member keeps one bookmark per target: `add()` of a target already kept answers the bookmark kept, unchanged, and
  dispatches nothing.
- `note` and `listId` add it with a note and in one of the member's lists, in the same write; the list of another member
  gives `ListNotFound`.
- The label is the title the target had, trimmed and cut to 191 characters; it is kept, and changes only when the
  application says the target was renamed.
- `add()` refuses a type outside `target_types` and a target the policy does not let the member bookmark, with
  `TargetNotAllowed`, and a member who keeps as many bookmarks as allowed, with `LimitReached`.
- A member only reaches their own bookmarks: `get()`, `remove()` and the other calls by identifier answer
  `BookmarkNotFound` for the bookmark of another member, as for an unknown one.

## The buttons of a page

`among()` answers which targets of a page the member keeps, by target key, in one query per target type:

```php
$kept = $bookmarks->among($memberId, $targets); // at most 200 targets
$isKept = isset($kept[$target->key()]);
```

## Listing, notes, filing

```php
$page = $bookmarks->bookmarks($memberId);                          // the newest first, 50 rows
$page = $bookmarks->bookmarks($memberId, $listId, limit: 20, offset: 40);
$bookmarks->annotate($memberId, $bookmarkId, "Read it twice.\nThen the exercises.");
$bookmarks->file($memberId, $bookmarkId, $listId);                 // null takes it out of its list
$bookmarks->allows($memberId, $target);                            // the type is bookmarked and the policy agrees
```

A listing returns 1 to 200 rows. A note holds 1,000 characters at most, on as many lines as it needs: each line break,
Windows (`\r\n`) or classic Mac OS (`\r`), is kept as `\n`, and the templates show it. An empty note takes it away.

## Lists

`BookmarkLists` keeps a member's named lists. A list is a folder: a bookmark sits in one list at most.

```php
$list = $lists->create($memberId, 'Before the exam');
$lists->rename($memberId, $list->id(), 'Exam week');
$lists->delete($memberId, $list->id()); // its bookmarks stay, out of any list
$all = $lists->lists($memberId);        // by name
```

A name is 1 to 100 characters on one line, unique among the member's lists whatever its case: `ListNameTaken` refuses
a second one. The comparison uses a lowercase key kept in its own column, so that MySQL and SQLite apply the same rule.

## Sharing by a secret link

```php
$token = $lists->share($memberId, $list->id()); // given once
$shared = $lists->shared($token, $viewerId);    // $viewerId is null for a visitor
$lists->unshare($memberId, $list->id());
```

- The link is 256 random bits in base64url, 43 characters; only its SHA-256 is kept, so the link is given once and
  never shown again. Sharing again makes a new link and the former one stops working; `unshare()` takes it away.
- A shared list shows its name and its bookmarks — target, label and date —, the newest first. It never shows the
  member nor their notes; the date of the link stays with the list, for its member.
- The bookmarks whose target was removed, and those whose target the policy's `canSee()` hides from the reader, are
  left out: a page of a shared list can therefore hold fewer rows than asked.
- A link of another shape, unknown or taken away answers `ListNotFound`, whose message never repeats the link.
