# Evasion

Before comparing a words entry, the scanner folds each word of the text and of the pattern the same way, so that a
pattern written plainly catches the spellings people use to slip past a filter.

## Always folded

- **Case**, by Unicode case folding: `Straße` reads as `strasse`.
- **Compatibility forms**: fullwidth `Ｆｕｃｋ`, mathematical `𝐟𝐮𝐜𝐤` and ligatures such as `ﬁ` read as plain letters.
- **Accents and combining marks**: `fück` reads as `fuck`.
- **Invisible format characters**: a zero-width space or a soft hyphen inside a word is dropped, so `f​uck` reads as
  `fuck`.

## Settings

`Evasion` holds three settings, all on by default; `Evasion::none()` turns them off.

| Setting | Reads | As |
|---|---|---|
| `leetspeak` | `0` `1` `!` `3` `4` `@` `5` `$` `7` | `o` `i` `i` `e` `a` `a` `s` `s` `t` |
| `repeats` | a letter repeated in a row | one run of that letter |
| `lookalikes` | Cyrillic and Greek letters drawn like Latin ones | the Latin letter |

With `repeats`, each letter of a pattern needs at least as many copies in a row as the pattern has: `fuck` matches
`fuuuuck`, and `cool` matches `cooool` but not `col`. With a wildcard between two copies of one letter, a run of that
letter is read as one unit: `s*s` needs two separate runs of `s`.

```php
use Phil\WatchedWords\Evasion;

new WatchList($entries, $allowed, new Evasion(leetspeak: true, repeats: true, lookalikes: false));
```

Turn `lookalikes` off on a site that writes in Cyrillic or Greek and watches words in those scripts with Latin
patterns rarely: the folding applies to the text and the patterns alike, so a Russian pattern still matches Russian
text either way, but a Latin pattern could then match a Russian word drawn the same.

## What is not seen through

- **Letters spaced or dotted apart**: `f u c k` and `f.u.c.k` are four words. Watch them with a phrase, `f u c k`, or a
  regular expression.
- **Words glued to others**: `fuckface` is one word; watch it with a wildcard, `fuck*`.
- **Meaning**: the scanner compares letters, not intent. It neither knows synonyms nor tells a slur from its discussion;
  hold entries leave that judgement to a person.
- **Images and links**: only the text given is scanned.

Regular expressions are matched on the text as typed and fold nothing: an expression handles its own variants.
