# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Scanner` | Compiles a watch list once and scans texts against it; tries a draft entry on a sample. |
| `WatchList` | The entries of a site, its allowed words and its evasion settings. |
| `WatchedWord` | One entry: identifier, pattern, kind, action, argument and case. |
| `PatternKind` | Words or a regular expression. |
| `Action` | Block, hold, flag, censor, replace, link or tag. |
| `Evasion` | The tricks seen through: leetspeak, repeated letters, lookalike letters and, on request, spaced letters. |
| `ScanResult` | The hits of a scan, the outcome of the text, its tags and its rewritten segments. |
| `Hit` | One match: its entry, action, argument, bytes and text. |
| `Outcome` | Publish, hold or block. |
| `Segment` | A piece of rewritten text, plain or a link. |
| `JsonCodec` | Watch lists to and from versioned JSON, every field checked. |
| `Exception\WatchedWordsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidInput` | A value never accepted, with the entry at fault. |
| `Exception\InvalidEncoding` | A stored list the codec refuses. |

The classes under `Internal\` fold, split and match words for the scanner; they are not part of the public API.
