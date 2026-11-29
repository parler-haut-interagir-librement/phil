# Actions and outcomes

## The seven actions

| Action | Argument | What the site does |
|---|---|---|
| `Action::Block` | none | Refuses the text: its author sees which words and changes them. |
| `Action::Hold` | none | Keeps the text for a moderator's approval before anyone else sees it. |
| `Action::Flag` | none | Publishes the text and reports it to the moderators. |
| `Action::Censor` | none | Masks the words, one mask per character. |
| `Action::Replace` | the replacement, up to 200 characters, empty allowed | Puts the replacement in place of the words. |
| `Action::Link` | an absolute http or https address, normalised by `phil/url` | Makes the words a link to the address. |
| `Action::Tag` | a tag of 1 to 64 letters, digits, spaces, `_` or `-` | Gives the text the tag. |

`Action::takesArgument()` says whether an entry of the action carries an argument; an entry refuses an argument its
action does not take, and needs one its action takes. `Action::rewrites()` is true for censor, replace and link.

## The outcome of a text

`ScanResult::outcome()` gives one `Outcome` for the whole text:

1. `Outcome::Block` when a block entry matched;
2. otherwise `Outcome::Hold` when a hold entry matched or the scan is incomplete;
3. otherwise `Outcome::Publish`, rewritten when censor, replace or link entries matched.

A scan is incomplete — `isIncomplete()` — when a regular expression gave up on the text (its entry is listed in
`failed`), when the text held more hits than the scanner keeps (`truncated`, 1,000 hits by default), or when its words
could not be read. An incomplete scan holds the text: whatever was not checked waits for a person.

Flags and tags apply whatever the outcome: `isFlagged()` tells the site to notify its moderators, and `tags()` lists
each tag once, in the order of the text. `isClean()` is true when nothing matched and nothing failed.

## Hits

`ScanResult::$hits` lists every `Hit` in the order of the text; hits starting at the same place come longest first,
then in the order of the list. A hit carries its entry's identifier, action and argument, the byte offset and length
of the match, and the matched text as typed. `hitsFor(Action::Block)` keeps the hits of one action, for instance to tell
an author which words to change.

A settings page's test button shows the hits of `Scanner::test($entry, $sample)`.

## Rewriting

`ScanResult::segments()` cuts the text into `Segment` values: plain text, and text to show as a link with its
normalised address. Censored words are masked with one `■` per user-perceived character — pass another mask of 1 to 4
characters, `segments('*')` — and replaced words give way to their replacement. `rewritten()` joins the segments into
plain text, links kept as their words.

When rewrites overlap, the one that starts first wins, then the longest, then censor before replace before link, then
the first entry of the list; the others are skipped.

A segment is never escaped: the renderer escapes it for its output. In Twig:

```twig
{% for segment in result.segments %}
    {%- if segment.link -%}
        <a href="{{ segment.link }}" rel="nofollow ugc">{{ segment.text }}</a>
    {%- else -%}
        {{ segment.text }}
    {%- endif -%}
{% endfor %}
```

A link entry's address went through `phil/url` when the entry was built, so it is always an absolute http or https
address, never `javascript:` nor a relative path.

## Where to scan

Scan the text an author wrote — the source of a post, a comment, a message, a profile field — before it is stored or
published, and keep the source as written: rewrite it when it is shown, so a change to the list applies to old texts
too, and a moderator still sees what the author typed. Store the outcome, flags and tags with the text.

Scanning markup — HTML, Markdown — works, since tags and their attributes are mostly not words; scan the text the
markup shows when it holds words of its own, such as link addresses, that should not be watched.
