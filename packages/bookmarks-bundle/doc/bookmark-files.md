# Bookmark files

`BookmarkFiles` reads and writes the Netscape bookmark files that every browser, Shaarli and linkding export and import.
A member brings the bookmarks they kept elsewhere, and takes theirs away.

## Importing

The import goes in two steps: the preview, which writes nothing, then the import itself, which reads the same file again
and does what the preview showed.

```php
$preview = $files->preview($memberId, $html);   // shown with @PhilBookmarks/import.html.twig
$done = $files->import($memberId, $html);       // once the member confirms
```

The application keeps the file between the two steps, in the session or a temporary file: the bundle keeps nothing.

Each link of the file becomes a row with one outcome:

| Status | What the import does |
|---|---|
| `new` | Bookmarks it, with the title of the link as its label — its address when it has none —, its note, its list and its date. |
| `kept` | Leaves it: the member already keeps its target, with their own note and list. |
| `repeated` | Leaves it out: an earlier link of the file leads to the same target. |
| `unlinked` | Leaves it out: the application has no target for its address. |
| `refused` | Leaves it out: its type is not bookmarked, or the policy refuses it to the member. |

What is kept of each link:

- **The note**, the text of its `<DD>`, on as many lines as it has: a note in two paragraphs stays in two paragraphs,
  and stays with its own link even right before the next one. A `<BR>` is a line break; a tab becomes a space. A note
  longer than 1,000 characters is cut, and the preview says so.
- **The folder**, which becomes a list of the member's, found whatever its case or created; nested folders make one
  list named by their path, joined by " / ", cut to 100 characters. Two links of the same title in one folder stay
  two bookmarks.
- **The date** of `ADD_DATE`, when it is past; the date of the import otherwise.
- **The privacy**: every bookmark imported is private, whatever the file says, and the import shares no list. The
  preview shows "private" on every row, and says when the file marked a link public (`PRIVATE="0"`).

The tags are shown in the preview and not kept: a bookmark has none.

Nothing is written when the bookmarks or the lists would pass the member's limits: `import()` throws `LimitReached`
before its first write. A file larger than 16 MiB, or of more than 100,000 links, throws `InvalidBookmark`.

Each bookmark is written with its note and its list at once. When a subscriber of `BookmarkAdded` throws, the import
stops there: the bookmarks already written are complete, and the same file imported again adds the rest.

The file is HTML nobody checks: it is read by its tags, never parsed as a document, and every text is decoded,
scrubbed of invalid UTF-8 and of control characters. The reader is fuzzed (`phil-dev fuzz netscape`).

## Exporting

```php
return new Response($files->export($memberId), headers: [
    'Content-Type' => 'text/html; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="bookmarks.html"',
]);
```

Each list is a folder, by name, then come the bookmarks in no list; in each, the oldest first, with its note, its date
and `PRIVATE="1"`. A target without an address is left out, and a list without any bookmark left. A file exported and
imported again by another member, or into another application, gives the same file back.

The format holds addresses and no reminder: `omissions()` says which bookmarks the file leaves out for want of an
address, and which are in it without the reminder that waits. Show them before the download, with
`@PhilBookmarks/export.html.twig`; the export of an access request holds them all
([Reminders and privacy](reminders-and-privacy.md#export-and-erasure)).

```php
$omissions = $files->omissions($memberId);

$omissions->withoutAddress;  // the bookmarks that are not in the file
$omissions->withoutReminder; // the bookmarks in the file whose reminder is not
$omissions->isEmpty();
```

## The addresses

A bookmark file holds addresses, and a bookmark targets something of the application. `TargetLinksInterface` goes from
one to the other:

```php
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

final readonly class CourseLinks implements TargetLinksInterface
{
    public function targetOf(string $url): ?Target
    {
        return 1 === preg_match('~^https://courses\.example\.org/lessons/(\d+)$~D', $url, $match)
            ? new Target('lesson', $match[1])
            : null;
    }

    public function urlOf(Target $target): ?string
    {
        return 'lesson' === $target->type ? 'https://courses.example.org/lessons/'.$target->id : null;
    }
}
```

`LinkTargets`, the default, makes an `http` or `https` address of 191 bytes at most its own target, of the type
`link`, and gives it back on export: useful when the members keep links to anywhere. Name `link` in `target_types` when
the types are restricted.
