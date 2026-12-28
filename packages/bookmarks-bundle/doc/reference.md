# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\BookmarksBundle\PhilBookmarksBundle` | The bundle: its configuration `phil_bookmarks` and its services. |
| `Phil\BookmarksBundle\Application\Bookmarks` | A member's bookmarks: add, remove, toggle, get, find, among, list, count, annotate, remind, file; the limit and whether a member may bookmark a target. Public service. |
| `Phil\BookmarksBundle\Application\BookmarkLists` | A member's lists: create, rename, delete, get, list, share, unshare, read a shared list; the limit. Public service. |
| `Phil\BookmarksBundle\Application\BookmarkFiles` | The Netscape bookmark files of a member: preview, import, export, what the export leaves out. Public service. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeReader` | Reads the links of a Netscape bookmark file, their notes and folders. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeWriter` | Writes links as a Netscape bookmark file. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeEntry` | One link of a file: address, title, note, folders, date, privacy, tags. |
| `Phil\BookmarksBundle\Application\Netscape\ExportOmissions` | What the file of a member leaves out: the bookmarks without an address, and the reminders. |
| `Phil\BookmarksBundle\Application\Netscape\ImportPreview` | What an import does: each link with its outcome, and the lists it creates. |
| `Phil\BookmarksBundle\Application\Netscape\ImportRow` | One link as the import treats it: status, target, label, note, list. |
| `Phil\BookmarksBundle\Application\Netscape\ImportStatus` | What the import does with a link: `new`, `kept`, `repeated`, `unlinked`, `refused`. |
| `Phil\BookmarksBundle\Application\Contract\TargetLinksInterface` | Between the addresses of a file and the targets of the application. |
| `Phil\BookmarksBundle\Application\Reminders` | Sends the reminders due in bounded batches. Public service. |
| `Phil\BookmarksBundle\Application\BookmarkMaintenance` | Removed and renamed targets, export and erasure of a member. Public service. |
| `Phil\BookmarksBundle\Application\SharedList` | A list as its secret link shows it: name and bookmarks. |
| `Phil\BookmarksBundle\Application\SharedBookmark` | One bookmark of a shared list: target, label, date. |
| `Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface` | Who bookmarks a target, who sees it in a shared list. |
| `Phil\BookmarksBundle\Domain\ValueObject\Target` | A target: a type and an identifier, and its key `type:id`. |
| `Phil\BookmarksBundle\Domain\Model\Bookmark` | A member's bookmark: target, label, note, list, reminder, removal of its target. Entity `phil_bookmark`. |
| `Phil\BookmarksBundle\Domain\Model\BookmarkList` | A member's named list and the hash of its shared link. Entity `phil_bookmark_list`. |
| `Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface` | Where the bookmarks and lists are kept. |
| `Phil\BookmarksBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkAdded` | A member bookmarked a target they had not kept yet. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkRemoved` | A member removed a bookmark. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkReminderDue` | A reminder came due. |
| `Phil\BookmarksBundle\Domain\Exception\BookmarksExceptionInterface` | Every exception of the package. |
| `Phil\BookmarksBundle\Domain\Exception\InvalidBookmark` | A value breaks the rules of the package. |
| `Phil\BookmarksBundle\Domain\Exception\BookmarkNotFound` | No bookmark of the member by that identifier. |
| `Phil\BookmarksBundle\Domain\Exception\ListNotFound` | No list of the member by that identifier, or no list shared by that link. |
| `Phil\BookmarksBundle\Domain\Exception\ListNameTaken` | The member has a list of that name. |
| `Phil\BookmarksBundle\Domain\Exception\LimitReached` | The member keeps as many bookmarks or lists as allowed. |
| `Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed` | The type is not bookmarked, or the policy refuses. |
| `Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository` | The store in Doctrine. |
| `Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository` | The store in memory, for tests. |
| `Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy` | The default policy: every target open to everyone. |
| `Phil\BookmarksBundle\Infrastructure\Links\LinkTargets` | The default links: a web address is its own target, of the type `link`. |
| `Phil\BookmarksBundle\Infrastructure\Privacy\BookmarksPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a member, module `bookmarks`. |
| `Phil\BookmarksBundle\Infrastructure\Console\RemindCommand` | The command `phil:bookmarks:remind`. |
