# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep entries in a table, a file or a settings column | Build `WatchedWord` values from your rows, or use `JsonCodec` for a whole list |
| Choose the tricks to see through | Pass an `Evasion` to `WatchList` |
| Keep innocent words out of wildcard and regex hits | List them as allowed words |
| Read longer texts, or keep more hits | Pass `maxBytes` and `maxHits` to `Scanner` |
| Try an entry before saving it | Call `Scanner::test()` |
| Render rewritten text | Read `ScanResult::segments()` and escape each segment for your output |
| Act on a text | Read `outcome()`, `isFlagged()`, `tags()` and `hitsFor()`, then hold, refuse, notify or tag in your application |
| Add a check the list cannot express — a link count, a language, a classifier | Run it beside the scan and combine the outcomes |

## What is stable

- The values of `Action`, `PatternKind` and `Outcome`, fit for database columns.
- The JSON shape of version 1 of `JsonCodec`: a later shape takes another version.
- The folding of words: changing it would change which texts an existing list catches, so it changes only with a minor
  version, said in the CHANGELOG.

## Exceptions

Every exception implements `Exception\WatchedWordsExceptionInterface`:

- `Exception\InvalidInput`: an entry out of bounds, two entries with one identifier, a list too long, limits out of
  bounds, a text that is not UTF-8 or too long, a mask out of bounds; its `entry` property names the entry at fault,
  when there is one;
- `Exception\InvalidEncoding`: a stored list that the codec refuses.
