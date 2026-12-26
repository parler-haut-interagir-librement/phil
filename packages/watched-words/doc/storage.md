# Storage

## Columns of an entry

An entry maps to six columns, all values fit for a database:

| Column | Type | Values |
|---|---|---|
| `id` | text | 1 to 128 ASCII letters, digits, `_`, `.`, `:` or `-`, starting with a letter or a digit |
| `pattern` | text | 1 to 200 characters for words, 1 to 500 bytes for a regular expression |
| `kind` | text | `words` or `regex` (`PatternKind`) |
| `action` | text | `block`, `hold`, `flag`, `censor`, `replace`, `link` or `tag` (`Action`) |
| `argument` | text, nullable | the replacement, address or tag, by action |
| `case_sensitive` | boolean | false by default |

Allowed words are a list of words patterns, and the evasion settings four booleans. A list holds up to 10,000 entries
and 10,000 allowed words.

## The JSON codec

`JsonCodec` encodes a whole list — entries, allowed words, evasion settings — to a versioned JSON object, for a
settings column, a file, or an export from one site to another:

```json
{"v":1,"evasion":{"leetspeak":true,"repeats":true,"lookalikes":true},"allowed":["scunthorpe"],
 "entries":[{"id":"12","pattern":"fuck","kind":"words","action":"block","argument":null,"caseSensitive":false}]}
```

`"spacedLetters":true` joins the evasion settings when that setting is on, and is left out otherwise.

```php
use Phil\WatchedWords\JsonCodec;

$codec = new JsonCodec();
$settings->watchList = $codec->encode($list);
$list = $codec->decode($settings->watchList);
```

Encoding writes every field, defaults included, so a stored list reads the same after an upgrade. Decoding refuses
anything but a list of version 1: a missing or unknown field, a field of the wrong type, an entry the library would
refuse, JSON nested deeper than a list. It reads at most 4 MB by default — `new JsonCodec($maxBytes)` takes 64 bytes to
64 MB — and throws `Exception\InvalidEncoding`, whose previous exception says what was wrong.

## Keeping a compiled scanner

Compiling a list of a thousand entries takes a few milliseconds. In a long-running worker, keep the `Scanner` in a
service and build it again when the list changes — on an event the settings page sends, or by comparing a version
number stored with the list. Under PHP-FPM, building it on each request costs those few milliseconds; cache the
encoded list, and build the scanner from it.
