# Import

```php
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\Matches;
use Phil\ContentArchive\Outcome;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;

$importer = new ArchiveImporter($targetSite, $identities, $models, $currentContents);
$rules = Rules::defaults()->withKind('author', Strategy::Attach);
$preview = $importer->preview($archive, $rules);

foreach ($preview->having(Outcome::Missing, Outcome::Absent) as $line) {
    // Ask for a record of the target site: $line->ref, $line->title, $line->pointedBy.
}

$matches = Matches::none()->with(new ItemRef('author', 'ana'), '7');
$report = $importer->import($importer->preview($archive, $rules, $matches));
```

`$targetSite`, `$identities` and `Rules` are those of `phil/content-transfer`. The preview writes nothing.

## Outcomes

| Outcome | What becomes of the item |
|---|---|
| `Created` | It is created. |
| `Updated` | Received before, it is updated; `changes` lists the fields a reader sees change. |
| `Unchanged` | Received before, nothing a reader sees changes: it is left alone. |
| `Kept` | Received before, it is kept as the target site has it, by the rules. |
| `Linked` | It is a record of the target site, to which the links point. |
| `Skipped` | It stays behind, by the rules. |
| `Missing` | It was to be attached, but the target site has no such record. |
| `Absent` | It is pointed to, but neither in the archive nor on the target site. |
| `Invalid` | It is in error and stays out; `issues` says why. |
| `Held` | It is under an item in error, at any depth, and stays out with it; `heldBy` is the item to correct. |
| `Unreached` | It is in the archive, but no item imported leads to it. |

For an item missing or absent, `pointedBy` names the contents whose links will be broken.

`Updated` lists its changes, and `Unchanged` exists, only when the importer is given a `CurrentContentsInterface`, which
reads the contents of the target site. A media item is always updated: its bytes are not compared. So is an item that
points to one the import creates, even without a change to list: its links then reach the new record.

## Matches

`Matches` names the record of the target site that stands for an item: the account of an author, a term, a page the
archive does not hold. The links point to the record, which is not written, and the match is remembered for the next
archive. For a root of the archive, the record is updated instead. A match with a record that does not exist throws
`InvalidConfiguration`. The match of a root is remembered once the site has accepted the update.

A match is a claim made by the person who imports. Check that they may edit the target: `MatchPolicyInterface` is asked
at the preview and again at the import. Pass yours to the importer, as `matchPolicy`; a match it refuses throws
`InvalidConfiguration`, before anything is written. Without a policy, every match is accepted.

## Formatting lost

A content read from its [edited Markdown file](markdown.md#reading-an-edited-file) comes in without what Markdown has no
form for. `losingFormatting()` gives the contents the import would write so, and their issues name what is lost:

```php
foreach ($preview->losingFormatting() as $line) {
    // Name the content and its issues: $line->title, $line->issues.
}
```

On a page, ask for a confirmation before `import()`. In a command, a warning is enough: `import()` asks nothing.

## After the preview

`import()` carries out the preview as it is: make it again if the target site may have changed. An import that stops
halfway, previewed and done again, carries on from there.

An item in error is left out, and the items under it are held with it, at any depth: a page never arrives without its
parent. Correct the item, then preview the archive again. Name both before the import:

```php
foreach ($preview->having(Outcome::Held) as $line) {
    // $line->title waits for $preview->line($line->heldBy)->title, whose issues say what to correct.
}
```
