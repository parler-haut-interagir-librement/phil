# Suggesting and reviewing

## Targets

A suggestion changes a **target**: a subject of the application, in the pattern of `phil/reputation` — `answer:42`,
`wiki/page/7`, 1 to 191 letters, digits, `.`, `_`, `:`, `/` or `-`, starting with a letter or a digit — and, when it
changes one block of a UJO document rather than the whole content, that block's identifier, 1 to 64 letters, digits,
`_` or `-`. The library never reads the document: the application passes the text of the content, or of the block.

```php
Target::of('answer:42');           // the whole answer
Target::of('wiki/page/7', 'intro'); // the block "intro" of the page
```

## Suggesting

```php
$suggestion = $edits->submit($member, $target, $textSeen, $textProposed, 'Fixed the dates', Tokenizer::Words);
```

The suggestion keeps the text the author saw — the **base** —, the text they propose, the **tokenizer** of
`phil/text-diff` both are compared with — words by default, or lines, paragraphs, HTML — and a **summary**, mandatory:
1 to 500 printable characters, not only spaces, where `\r\n` and `\r` are read as `\n`. Its identifier is a ULID, so
identifiers sort in the order the suggestions were made.

`submit()` refuses, in this order: a value out of its bounds, a proposed text that is the base (`InvalidSuggestion`), a
member the policy does not let suggest (`SuggestionRefused`), and a target, or a member, that has too many suggestions
waiting already (`LimitReached`).

## Reviewing: the three-way merge

```php
$review = $edits->review($suggestion->id, $currentText);
```

The review reads the suggestion against the content as it is now. The base is compared with the proposed text and with
the current text; each change of the suggestion is a `SuggestedChange` — what it removes, what it puts in, its kind — and
**applies** when the content left its place alone:

- it shares no token of the base with a change made to the content since;
- when either is an insertion, it does not touch the other, edge included: an insertion right before or after a change
  made since could only be placed by a guess;
- two replacements side by side apply.

A change that does not apply is **stale**. A change the content already made the same way is stale too: the reviewer
sees there is nothing left to do. An applicable change carries its place in the current text, read from the tokens both
sides kept: `start` and `end` in characters, for a screen, and `byteStart` and `byteEnd` in bytes, for `substr()`.

`isOutdated()` says whether the content changed since the author saw it, `isStale()` whether a change no longer applies,
`applicable()` and `stale()` list them. `merged()` gives the current text with every change made, or only those listed:

```php
$review->merged();       // every change, or ChangeNotApplicable
$review->merged([0, 2]); // the changes 0 and 2 only
```

When the base is the current text, the second comparison is spared.

## Accepting

```php
$acceptance = $edits->accept($suggestion->id, $reviewer, $currentText);         // whole
$acceptance = $edits->accept($suggestion->id, $reviewer, $currentText, [0, 2]); // change by change
```

The acceptance gives `text`, the text the content becomes, `changes`, the indexes made, `whole`, and `coauthor()`, the
author to credit on the revision. The suggestion becomes `Accepted`, or `PartlyAccepted` when some changes were left
out. A change asked for that no longer applies throws `ChangeNotApplicable`, which names them, and the suggestion keeps
waiting: accepting it whole on a content that moved where it changes is never silent.

**The library never writes the content**: the application records the revision with the text and the co-author, as
[Integrating](integrating.md) describes.

## Rejecting and withdrawing

```php
$edits->reject($suggestion->id, $reviewer, 'Not sourced; see the talk page.');
$edits->withdraw($suggestion->id, $author);
```

A rejection carries a reason, 1 to 500 printable characters. Accepting and rejecting are refused, in this order, to the
**author** of the suggestion — a member never reviews their own —, on a suggestion **already decided**, and to a member
the **policy** does not let review; `SuggestionRefused::$reason` says which (`own`, `decided`, `policy`). Only the author
withdraws, and only a suggestion that waits (`not_author`, `decided`).

## The review queue

```php
$queue = $edits->queueOf($reviewer, 50);
```

The waiting suggestions a member may review, the oldest first, up to 1 to 200: the store is read by pages of 200 and
filtered by the policy, and the member's own suggestions are always left out.

## Bounds

| Bound | Default |
|---|---|
| The base, proposed or current text | 64 KiB |
| Suggestions waiting for one target | 20 |
| Suggestions of one member waiting | 50 |
| Edits a comparison searches for, the rest then given as rewritten whole | 1 000 |
| A page of the queue | 1 to 200 |

`Limits` changes the first four.

## Erasing a member

```php
$edits->erase($member);
```

The member's suggestions that wait, were rejected or were withdrawn are removed; their accepted ones are kept, since
their text is in the content, without their name; their name is removed from the suggestions they reviewed. `erase()`
says how many suggestions changed.

## Events

With a PSR-14 dispatcher, `SuggestionSubmitted`, `SuggestionAccepted` (with `whole` and the co-author),
`SuggestionRejected` and `SuggestionWithdrawn` are dispatched after the store saved the change. They carry identifiers
only: the texts, the summary and the reason stay in the store.
