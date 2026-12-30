# Pages and revisions

A wiki is a name the application gives — `course-12`, `group:7`, `handbook` — of 1 to 191 letters, digits, `.`, `_`,
`:`, `/` or `-`. A page belongs to one wiki. Its title is 1 to 191 characters on one line, without any of `[]{}|#<>`,
and its slug is that title transliterated to lowercase ASCII words: `Économie du savoir` is `economie-du-savoir`. Two
titles that share a slug cannot both be pages of a wiki, so a link finds its page however it is typed.

The content of a page is a UJO (Universal JSON Output) document, checked by `phil/ujo` and kept as JSON, at most
1 MiB. The time the editor saved it is not kept, so two saves of the same blocks read the same.

## Creating and editing

```php
$page = $pages->create('course-12', 'member-42', 'Linear algebra', $document, parentId: null, summary: 'First draft', categories: ['Algebra']);
$revision = $pages->edit($page->id(), 'member-7', $document, baseRevision: 1, baseFingerprint: $fingerprint, summary: 'Added an example');
```

Every save adds a revision that holds the whole page, numbered from 1, with its author, the title the page had and
what the author said of it. An edit names the revision it was made on; when the page has a newer one, `PageConflict`
is thrown and nothing is saved: the editor shows the newer revision, or its comparison, and the member edits again.
An edit that changes nothing returns the latest revision as it is.

An autosave may amend the latest revision without changing its number. The editor therefore keeps two values of the
revision it opens, in hidden fields of the form: `Revision::number()` and `Revision::fingerprint()`. When the content was
amended since, `PageConflict` is thrown as well. Compute neither when the form is submitted: the fingerprint read at that
moment is that of the newer text, and the edit would be saved over it.

The page is locked and read again before it is written, so that of two saves at once neither is lost: an edit or a
restoration that comes second throws `PageConflict`.

## Autosaves

`autosave()` applies a change to the latest content without naming a revision, as a collaborative editor does at each
block. When the latest revision is the author's own, was not restored, and was saved within `coalesce_seconds`, it is
amended in place; otherwise a revision is added. A history thus keeps one revision per writing session rather than
one per keystroke. When another save comes first, the change is applied again to the newer content: it is a function of
the content it is given, without other effects.

```php
$pages->autosave($pageId, 'member-42', fn (Document $content): Document => $content->withBlocks([...$content->blocks, $block]));
```

## History, comparison and restoring

```php
$revisions->history($pageId, reader: 'member-42', limit: 50);
$diff = $revisions->compare($pageId, from: 3, to: 5);      // a DocumentDiff of phil/text-diff
$html = $revisions->compareHtml($pageId, from: 3, to: 5);  // <ins> and <del> in the rendered blocks
$pages->restore($pageId, 'member-42', number: 3, summary: 'Back to the version before the edit war');
```

A restored revision is a new revision that names the one it came from.

## Renaming and redirects

`rename()` changes the title; when the slug changes, the former slug becomes a redirect to the page, so its old
address and the links written to its old title still find it. A page created later under that slug takes it back, and
so does a page renamed to it. A rename that changes the slug asks the policy for `Move` on the page and for `Create` on
the new title, so a title kept from creation is not reached by renaming either.

## The tree and its levels

A page has a parent or none. `create()` puts it last among the children of its parent; `move()` puts it under another
parent, or at the top, before or after one of its new siblings, and carries its subtree:

```php
$pages->move($pageId, 'moderator', parentId: $bookId, before: $chapterTwoId);
```

A page never goes under itself or one of its descendants, nor deeper than `levels.max_depth`. The names of
`levels.names` give a level to the first depths — `WikiPages::levelOf()` and `PageView::$level` return it. A page holds
at most 1,000 children, and moves with at most 1,000 descendants.

## Protection, categories and deletion

A protected page is edited only by those the policy lets edit protected pages. For protections by level, with a
reason, an end and a journal, see [Page protection](page-protection.md). `categorize()` files a page under up to
30 categories, in place of those it had; categories are found whatever the case they are typed in. `delete()` removes
a page with its revisions, links, categories and redirects; its children take its place under its parent, in their
order.

## Reading

```php
$view = $wiki->open('course-12', 'linear-algebra', reader: 'member-42'); // a slug, a title or a former slug
$view->page; $view->revision; $view->level; $view->redirectedFrom;
$wiki->ancestors($pageId); $wiki->children('course-12', $pageId); $wiki->recent('course-12');
$wiki->category('course-12', 'Algebra'); $wiki->categoriesOf($pageId);
```

Each listing holds only the pages the policy lets the reader read; the store is read in batches, at most 1,000 pages
for one listing, until the readable pages fill it. A listing returns 1 to 200 rows.

## Erasing one revision

A revision that holds what must go — a phone number, a name — is erased on its own, to answer a request under Québec's
Law 25 (article 28) or the GDPR (article 17):

```php
$pages->eraseRevision($pageId, 'moderator-1', number: 4, request: $erasureRequest->id);
```

- The content, title and summary of the revision are emptied in its row; its number, author and dates stay, so that
  the history keeps its order. `Revision::isErased()` and `erasedAt()` say so.
- `Revisions::revision()`, `compare()`, `compareHtml()` and `Pages::restore()` throw `RevisionErased` for it: it is
  neither read, compared nor restored. The history template shows who and when only, and links no comparison to it.
- The latest revision is the page itself and is refused: revise the page without what must go, then erase the older
  revision. Whatever a later revision repeats of the erased one stays in that later revision.
- The `erase_revision` action of the policy decides who erases: the moderators, with the open policy.
- `request` names the request answered, such as an erasure request of `phil/privacy-bundle`: letters, digits, `.`,
  `_`, `:` or `-`, 128 at most.
- The `PageRevisionErased` event is dispatched inside the erasure's transaction. With `audit.enabled`,
  `AuditRevisionErasures` writes it to the trail of `phil/audit-bundle` — the action `wiki.revision.erased`, the page as
  the subject, the member as the actor, the revision and the request in the payload, never what was erased —, and a
  trail that refuses the row leaves the revision as it was. The member who erases is then an identifier the trail
  accepts: letters, digits, `.`, `_`, `:` or `-`.
- A revision erased already is returned as it is, and announced once.

## Erased accounts

`WikiMaintenance::forgetMember()` gives every revision of a member to the stand-in member, so that the history keeps
its contents without naming the person. With `privacy.enabled`, `WikiPrivacy` runs it as the `wiki` module of the
erasure requests of `phil/privacy-bundle`, and reports `phil_wiki_revision.author` as pseudonymised.

## Events

Each change is dispatched as a PSR-14 event that carries identifiers only: `PageCreated`, `PageRevised` (with the
revision it was restored from, when it was), `PageMoved` (with the former slug of a rename), `PageProtected`,
`PageDeleted` and `PageRevisionErased`.
