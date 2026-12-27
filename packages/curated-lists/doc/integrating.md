# Integrating a feature

## The page of an item

The page of a game, a book or an article shows the lists that hold it, as the viewer may see them, and lets the viewer
add it to one of their own:

```php
$item = new ItemRef('game', $game->id());

$holding = $lists->listsContaining($viewer, $item);   // public lists, and the private ones the viewer curates

foreach ($lists->listsOf($viewer) as $list) {
    $onIt = null !== $lists->entryOf($viewer, $list->id, $item);   // the box ticked, or the "add" button
}
```

`listsCuratedBy()` gives the lists the viewer curates as a collaborator, to offer them too, and
`invitationsOf()` those the member is invited to and answers. `publicListsOf()` gives the
closed and open lists of a member, for their profile.

## Adding, annotating, ordering

```php
$entry = $lists->add($member, $listId, $item, 'Long, and worth every hour.');
$lists->annotate($member, $listId, $entry->id, 'Long, and worth every hour. Play it with four.');
$lists->move($member, $listId, $entry->id, 1);   // first: its rank on a ranked list
$lists->remove($member, $listId, $entry->id);
```

A form or an API reads the identifiers it receives through the service, which checks them: a wrong list or entry
identifier is `Exception\InvalidCuratedList`, a list the member may not see `Exception\ListNotFound`, an entry not on
the list `Exception\EntryNotFound`, an action the member may not take `Exception\ContributionRefused`.

## An open list and its policy

An open list is filled by its readers: the books a reading group suggests, the talks a community recommends. The
application decides who may add to it through `Contract\ContributionPolicyInterface`, asked before each addition by a
member who does not curate the list:

```php
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;

final readonly class TrustedMembersPolicy implements ContributionPolicyInterface
{
    public function __construct(private TrustLevels $trust, private Blocks $blocks)
    {
    }

    public function mayContribute(string $member, CuratedList $list): bool
    {
        return $this->trust->levelOf($member) >= 1 && !$this->blocks->blocks($list->owner, $member);
    }
}
```

Without a policy, nobody but its curators adds to an open list: `CuratorsOnlyPolicy` refuses every other member until
the application plugs in its rule. A site open to sign-ups should ask for a trust level, with `phil/trust-levels` for
instance, before letting strangers write on someone else's list; `AnyMemberPolicy` lets any member add, for a site
whose members are all known. A refusal throws
`Exception\ContributionRefused`, which names no reason.

`Event\EntryAdded` carries the member who added the entry: the application may tell the owner of an open list that
someone contributed, or hold the entry for review by removing it. A contributor changes and removes only what they
added; the curators keep the last word on every entry.

## The exports

A list exports as Markdown or OPML, for a forge, a blog, an outline editor or a reader of feeds. The application presents
each item through `Contract\ItemPresenterInterface`: its label and the address of its page, or `null` to leave it out —
an item deleted, or one the viewer of the export may not see.

```php
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;

final readonly class GamePresenter implements ItemPresenterInterface
{
    public function __construct(private Games $games, private Urls $urls)
    {
    }

    public function present(ItemRef $item): ?ItemView
    {
        $game = $this->games->find($item->id);

        return null === $game ? null : new ItemView($game->title(), $this->urls->absolute('game', $game->slug()));
    }
}

$list = $lists->get($viewer, $listId);
$markdown = new MarkdownExport($presenter)->render($list, $lists->entries($viewer, $listId));
```

- **Markdown**: the title as a heading, the description in paragraphs, then one line per entry — numbered on a ranked
  list, bulleted otherwise —, a link to the item's page, a dash and the note. Every text is escaped: nothing a member
  or a content wrote becomes a link, an image, an HTML tag, an emphasis or a heading.
- **OPML 2.0**: the title and the moment the list last changed in the head, one `outline` per entry, of type `link`
  with its `url` when the item has a page, the note in the `_note` attribute outline editors read. The description is
  not part of the outline.
- A note's line breaks become spaces in both exports.
- `ItemView` keeps only an absolute `http` or `https` address, serialized as a browser would; a label is made safe —
  invalid UTF-8 replaced, control characters and runs of white space made one space, cut at 200 characters —, never
  refused. An item without a label is named by its key, `type:id`.

Serve a Markdown export as `text/markdown; charset=utf-8` and an OPML export as `text/x-opml; charset=utf-8`, each as
an attachment named after the list.

## A member's data and the erasure of content

- `exportOf($member)` gives the lists the member owns with their entries, and the entries they added to other lists,
  for the export of their data. The note of such an entry is left out when another member wrote it, or when its author
  is not known.
- `forgetMember($member)` deletes the lists they own with their entries, takes them off the collaborators and the
  invitations of every list, removes every entry they added, and empties the notes they wrote on the entries of others.
  Nothing is dispatched: the erasure of an account is not a change to report.
- `forgetItem($item)` takes a content off every list when the application deletes it; nothing is dispatched.
