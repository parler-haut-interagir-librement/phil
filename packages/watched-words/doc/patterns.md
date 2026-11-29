# Patterns

An entry's pattern is read as words, the default, or as a regular expression.

## Words and phrases

A words pattern is a word or a phrase of up to eight words, compared whole, after both the pattern and the text are
folded the same way ([Evasion](evasion.md)).

- **Whole words**: `ass` matches `ass`, `Ass` and `@ss`, never `class`, `assassin` or `passing`.
- **Phrases**: `free crypto` matches the two words in a row, whatever separates them — spaces, line breaks,
  punctuation: `free -- crypto!` matches.
- **Wildcards**: `*` stands for any letters inside a word, none included. `*spam*` matches `spam`, `spammers` and
  `antispam`; `spoil*` matches `spoiler` and `spoilers`. A word holds at most four stars.
- **Any word**: a lone `*` stands for any one word of a phrase: `kill * now` matches `kill them now`.

A word of the text is a run of letters, digits and combining marks. `@` and `$` may start a word and `@`, `$` and `!`
may join two runs, so that `$hit`, `@ss` and `sh!t` stay one word while `hello!` ends before its `!`. Invisible format
characters, such as a zero-width space or a soft hyphen, stay inside the word they split. Other characters separate
words, so `f*ck` typed in a post is the two words `f` and `ck`.

A hit of a words entry covers whole words, from the first letter of its first word to the last letter of its last: a
censored `*spam*` masks all of `spammers`.

A pattern holds 1 to 200 characters, at least one letter or digit besides its stars, and no control or format
characters. Its surrounding spaces are dropped.

### Scripts without spaces

Words are runs of letters, so a text in a script written without spaces between words — Chinese, Japanese, Thai — is
one long word per run. Watch those words with wildcards, `*词*`, or with a regular expression.

## Regular expressions

An entry of kind `PatternKind::Regex` is a PCRE expression written without delimiters or flags, of 1 to 500 bytes. It
is matched on the text as typed — not folded — in Unicode mode, and case-insensitively unless the entry is
case-sensitive. Inline options such as `(?-i)` work as usual.

```php
new WatchedWord('phone', '\b\d{3}[-. ]\d{4}\b', Action::Hold, null, PatternKind::Regex);
```

An expression is checked when the entry is built: one that does not compile is refused with PCRE's message, and one
that matches an empty text is refused, since it would match everywhere. Empty matches inside a text — a lookahead
alone — are skipped.

PCRE stops an expression that backtracks too long, as `(a+)+$` does on a long run of `a`. When that happens during a
scan, the entry is listed in `ScanResult::$failed` and the text is held for a moderator, unless a block entry matched:
a text crafted to tire an expression never slips through.

## Case

A words entry ignores case by default. A case-sensitive entry compares the word as typed, in its composed Unicode form
and without its invisible format characters, with no other folding: `NASA` case-sensitive matches `NASA` only, not
`nasa` nor `N4SA`.

## Allowed words

The second argument of `WatchList` lists allowed words and phrases, written as words patterns. A hit that lies entirely
inside an allowed word or phrase is dropped, whatever entry made it:

```php
new WatchList([new WatchedWord('c', '*cunt*', Action::Censor)], allowed: ['scunthorpe']);
```

Whole-word matching already keeps most entries out of longer words; allowed words are for wildcards and regular
expressions, the cases where an innocent word holds a watched one. A hit that runs past the edge of an allowed word
stays.
