# Keyword filters

A keyword filter is a member's own list of words or phrases to keep out of their way: a title, 1 to 30 keywords, the
contexts where it applies, its action, and how long it lasts. A member keeps 50 filters at most.

## Keywords

A keyword is 1 to 64 characters of printable UTF-8, matched without regard to case; its runs of white space are read as
one space, and match any run of white space, a line break included. A keyword is named once in a filter, whatever its
case.

- **A whole word** — the default — matches only between characters that are not letters, digits or `_`: `cat` matches
  "a cat" and "CAT!", not "category" nor "bobcat".
- **Anywhere** matches inside words: `spoil` matches "spoilers".

Accents count: `élan` does not match "elan". Name each spelling the filter must catch.

## Contexts and actions

| Context | Where |
|---|---|
| `feed` | The member's feeds and lists |
| `discussion` | Threads, comments and answers |
| `notifications` | The member's notifications |
| `messages` | Their direct messages |
| `profiles` | The profiles they visit |

A **warning** filter shows the content behind a warning that names the filter; a **hiding** filter hides it. In the
notifications, a hiding filter keeps the member from being notified; a warning filter does not.

## Expiry

A filter lasts for good, or from 5 minutes to about 10 years from when it is saved. Updating a filter that expires
counts its life again from the update.

## The format

`FilterDefinition::fromArray()` reads a filter from a form, an API request or an import, strictly: an unknown key, a
value of the wrong type or out of its bounds is refused with `InvalidUserBlock`. `toArray()` gives the same shape back.

```json
{
    "title": "Spoilers",
    "keywords": ["season finale", {"keyword": "spoil", "whole_word": false}],
    "contexts": ["feed", "notifications"],
    "action": "hide",
    "expires_in": 604800
}
```

| Key | Value |
|---|---|
| `title` | 1 to 100 characters, without control characters; shown in the warnings |
| `keywords` | A list of 1 to 30 keywords: a string, a whole word, or `{keyword, whole_word}` |
| `contexts` | A list of the contexts above, at least one |
| `action` | `warn` (the default) or `hide` |
| `expires_in` | Seconds, from 300 to 315 360 000, or `null` for good (the default) |

## Saving

```php
$filter = $blocks->addFilter('ada', FilterDefinition::fromArray($request->toArray()));
$blocks->updateFilter('ada', $filter->id, $definition);
$blocks->removeFilter('ada', $filter->id);
$blocks->filtersOf('ada');      // the active ones, in the order they were first saved
```

A filter's identifier is a ULID. A member reaches only their own filters: updating another member's filter is refused
as if it did not exist.

## Cost

A filter's keywords are compiled into one regular expression when the filter is built, from quoted keywords only:
nothing a member types is read as a pattern. Judging a piece of content costs one match per filter of its context, on a
text of 1 MiB at most.
