# Syntax

What a person may type. A document is found when it answers everything asked, and nothing excluded.

## Words and phrases

| Typed | Found |
|---|---|
| `dice solo` | the documents with both words |
| `"solo game"` | the exact phrase |
| `-kids` | the documents without the word |
| `-"solo game"` | the documents without the phrase |

- The marks `“ ”`, `„ “` and `« »`, which phones and word processors put in place of straight ones, work the same.
- An accent typed in one code point or in two is the same: some keyboards, and the file names of macOS, write “é” in
  two. An accent left out is another letter: `des` does not ask for `dés`.
- Within quotation marks, `\"` is a quotation mark and `\\` a backslash.
- A hyphen excludes only when it starts a word: `role-playing` is one word.
- What touches something excluded, without a space, is excluded too: `-"solo"game` asks for neither part.
- After an excluded filter, a comma and a space go on excluding: `-tag:dice, solo` also excludes the word `solo`. A
  filter or a label after the comma is asked for, and `tag:dice, solo` asks for the word.
- Commas, semicolons, question marks, exclamation marks and ellipses at the end of a word are left out, and so is
  punctuation on its own. `C++` and `#dnd` are kept whole.

## Filters

A filter is the name of a field, a colon and a value, without a space.

| Typed | Found |
|---|---|
| `tag:dice` | the documents with this value |
| `tag:dice tag:solo` | with both: all |
| `tag:dice,solo` | with one or the other: at least one |
| `-tag:dice,solo` | with neither: none |
| `tag:"board games"` | a value with a space, a comma or a colon goes between quotation marks |

Only the fields an application declares are filters. Any other name is a word, colon included. When it is one or two
letters away from a field, a remark suggests it, for the first five unknown names.

### Values by kind of field

| Kind | Typed | Read |
|---|---|---|
| Text | `tag:dice` | the text, its case kept |
| Choice | `type:Page` | one of the values declared, whatever its case |
| Flag | `solo:yes`, `solo:no` | also `true`, `on`, `1`, `oui`, `vrai`, `false`, `off`, `0`, `non`, `faux` |
| Number | `price:5`, `price:>5`, `price:5..10`, `price:5..` | a range; decimals after a point, six at most |
| Date | `date:2026-12-24`, `date:2026-12`, `date:2026` | the days of the period |
| Path | `in:guides/setup` | the place, and what is under it |

A comma always separates values: `price:5,50` asks for 5 or 50, and five and a half is `price:5.5`.

Dates take the same comparisons as numbers, on whole periods: `date:>2026` starts on January 1, 2027, and
`date:<=2026-03` ends on March 31. `today`, `yesterday` and `tomorrow` are dates too, as `aujourd'hui`, `hier` and
`demain` are.

A flag has one value, and so has an option such as `sort:date`, which is given once and never excluded.

## Labels

When an application turns them on, labels go between brackets. Their names are free.

| Typed | Found |
|---|---|
| `[draft]` | the documents with this label |
| `[status=ready]`, `[status!=ready]` | its value is this one, or another |
| `[level>5]`, `[level<=5]` | its value compared as a number |
| `[author~phil]` | its value holds this text |
| `[=ready]` | the documents with any label of this value |
| `-[draft]` | the documents without it |

## Mistakes

| Typed | Read |
|---|---|
| `"solo type:page` | the mark never closed is ignored: the word `solo` and the filter `type:page` |
| `tag:« solo` | the mark never closed is ignored, and the space after it: the filter `tag:solo` |
| `type:pge dice` | the filter is left out: the word `dice` |
| `type:page,pge` | the value is left out: `type:page` |
| `type: page` | the filter has no value: the word `page` |

Each of them is reported with its place. A text past a limit is read up to it; punctuation alone past the last
word counts for nothing.
