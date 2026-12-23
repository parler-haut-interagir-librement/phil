# phil/bookmarks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/bookmarks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/bookmarks-bundle)

**Let members save what they want to come back to, in Symfony: private bookmarks, lists shared by secret link, notes,
reminders, browser bookmark files.**

phil/bookmarks-bundle gives a Symfony application the "save for later" of a learning platform or a community: a member
bookmarks a lesson, a forum thread, a wiki page, a question — any target the application names by a type and an
identifier — and finds it again. A bookmark is private: no other member sees it, and nothing counts the bookmarks of a
target in public. A member keeps one bookmark per target, with the title the target had as its label and a note of
their own; files it in one of their named lists; and sets a date to be reminded of it. A list can be shared by a secret
link, which shows its name and its bookmarks, never its member nor their notes. When a target is renamed or removed,
the application says so, and the bookmark keeps its place and says "content removed" rather than vanishing.

It is for any Symfony application whose members read things they want to come back to: the lessons of a course, the
threads of a forum, the pages of a wiki, the questions of a Q&A. The bundle never reads the targets: the application
says who may bookmark one and who may see one in a shared list, through one policy. It keeps the bookmarks in
Doctrine, checks every value where it enters, bounds every listing, and dispatches events that carry identifiers only.

It is a Symfony bundle on Doctrine ORM. The reminders are sent in bounded batches by the `phil:bookmarks:remind`
command, and each becomes an event the application turns into a notification. Members are stable identifiers, never
email addresses; the export of a member's bookmarks answers an access request, and their erasure an erasure request.

## Status

| Part | State |
|---|---|
| `Bookmarks`: add once per target, remove, toggle, find among a page of targets, list, annotate, file, remind | Implemented and tested |
| `BookmarkLists`: named lists unique whatever their case, deleted with their bookmarks kept, shared by a secret link | Implemented and tested |
| `Reminders` and `phil:bookmarks:remind`: the reminders due, sent in bounded batches | Implemented and tested |
| `BookmarkMaintenance`: targets removed or renamed, export and erasure of a member, joined to the requests of `phil/privacy-bundle` by `BookmarksPrivacy` | Implemented and tested |
| `DoctrineBookmarkRepository`, `InMemoryBookmarkRepository` | Implemented and tested, on SQLite |
| `BookmarkFiles`: preview, import and export of the Netscape bookmark files of browsers, notes on several lines, folders as lists, every bookmark private | Implemented, tested and fuzzed |
| Twig templates of the bookmarks, a shared list, the import, the export and the button, in English and French | Implemented and tested |
| The Stimulus controller of the button, example controllers | Not part of the bundle yet: the button works without JavaScript, and the application writes its controllers |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, enabling the bundle, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Bookmarks and lists](doc/bookmarks-and-lists.md) | Targets, adding, the button, notes, lists, sharing by a secret link. |
| [Reminders and privacy](doc/reminders-and-privacy.md) | Dated reminders, removed and renamed targets, export and erasure. |
| [Bookmark files](doc/bookmark-files.md) | Importing and exporting the Netscape files of browsers: the preview, the folders, the notes, privacy. |
| [Templates](doc/templates.md) | The Twig templates of the bookmarks, a shared list, the import, the export and the button, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The policy, the events, and what the application replaces. |
| [Testing](doc/testing.md) | The bundle's tests and its benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_bookmarks.yaml
phil_bookmarks:
    policy: App\Bookmarks\CoursePolicy
    target_types: [lesson, forum.thread, wiki.page]
```

```php
$bookmark = $bookmarks->toggle($memberId, new Target('lesson', '42'), 'Linear algebra');
$kept = $bookmarks->among($memberId, $targetsOfThePage); // by "type:id", for the buttons
$bookmarks->remind($memberId, $bookmark->id(), new DateTimeImmutable('+1 week'));
```

## Requirements

PHP 8.5 or later with the sodium extension, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
