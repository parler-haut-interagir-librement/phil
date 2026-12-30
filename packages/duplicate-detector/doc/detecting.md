# Detecting duplicates

## Records

A `Record` is what the detector reads of an entity: the identifier the application gives it, 1 to 255 bytes of UTF-8
without control characters, and its fields, each a UTF-8 text or null. A field name is 1 to 64 ASCII letters, digits,
`_`, `.` or `-`, starting with a letter, so that PHP never turns it into an integer key. The application builds the
record from its entity, with the fields its rules name, already formatted: a telephone number in E.164 through
`phil/phone`, an address through `phil/address`, a date as `YYYY-MM-DD`.

## Rules, levels and weights

A `Rule` says how one field weighs. Its **normalizers** bring both values to the form it compares; its **similarity**
gives a number from 0 to 1; its **levels**, 2 to 8 from the strictest to the loosest, cut that number into degrees of
agreement. The last level starts at 0 and weighs a disagreement.

A `Level` holds, from a similarity of `atLeast`, two chances: `m`, that two records of the same thing agree this much,
and `u`, that two records of different things do. Its weight is log2(m / u) bits. A level common between duplicates and
rare otherwise weighs much; a disagreement usually weighs against. Each bit doubles the odds that both records are the
same thing.

```php
// A name: close enough, rather close, or not.
new Rule('name', new JaroWinkler(), [
    new Level(0.95, 0.90, 0.01),  // +6.5 bits
    new Level(0.85, 0.06, 0.05),  // +0.3 bits
    new Level(0.0, 0.04, 0.94),   // -4.6 bits
], [new Casefold(), new StripAccents()]);

// An e-mail address: the same, or not.
Rule::agreement('email', new Exact(), m: 0.9, u: 0.0001, normalizers: [new Casefold()]);
```

`Rule::agreement()` builds the two levels of a yes or no: agreement from `atLeast`, 1 by default, with m and u, and
disagreement below with 1 - m and 1 - u.

Choose m from what the duplicates already found look like — how often their e-mail addresses are the same — and u from
how often two records picked at random agree: about 1 / 50 for a first name, 1 / 100 000 for an e-mail address. The
weights stay readable: they are what the person who decides sees.

A field that one record or both lack weighs nothing, neither for nor against: a missing e-mail address is no evidence.
A value that is only white space once normalized counts as missing.

## Similarities

| Similarity | Gives | For |
|---|---|---|
| `Exact` | 1 when both values are the same, byte for byte, else 0 | Identifiers, postal codes, dates, e-mail addresses |
| `Levenshtein` | 1 minus the edit distance, in characters, over the longer length | Short values with typing mistakes |
| `JaroWinkler` | Jaro, raised by a common prefix of up to four characters above 0.7 | Names |
| `Trigram` | The share of three-character sequences in common (Jaccard), padded | Longer values: streets, titles |
| `TokenSet` | The share of words in common (Jaccard) | Names of organizations, titles whose words move |

Each counts characters, not bytes, gives the same either way round and 1 for a value with itself.

## Normalizers

| Normalizer | Does |
|---|---|
| `Casefold` | Lower case, white space trimmed, each run of white space one space |
| `StripAccents` | The combining marks removed: "Hélène" is "Helene"; "ß" and "ø" stay |
| `DigitsOnly` | Only the ASCII digits: "+1 (514) 555-0199" is "15145550199" |

They apply in the order the rule lists them.

## Verdicts

`Thresholds` turns the score into a `Verdict`: from `duplicate` (10 bits by default), `Duplicate`; from `review`
(4 bits), `Review`; below, `Distinct`. No verdict merges anything.

```php
$comparison = $detector->compare($left, $right);

$comparison->score;            // the sum of the weights, in bits
$comparison->verdict;          // Verdict::Review
$comparison->fields;           // one FieldScore per rule: outcome, similarity, level, weight
$comparison->agreements();     // the fields for the match, the strongest first
$comparison->contradictions(); // the fields against it, the strongest first
$comparison->probability(0.001); // the chance of a duplicate, when 1 pair in 1 000 is one
```

Show the contradictions beside a proposed duplicate: two people of the same name born ten years apart are what a person
must see before merging.

## Candidates of one record

While a record is written, the application searches a few look-alikes — by `phil/search-bundle`, by SQL — and asks:

```php
$candidates = $detector->candidatesFor($draft, $lookAlikes);
```

It answers the duplicates and the pairs to review, the highest score first, without the record itself and the
dismissed pairs.

## Scans and blocking

A scan finds the duplicates of a set — after an import, once a night:

```php
$result = $detector->scan($records);

$result->duplicates(); // the pairs from the duplicate threshold, the highest score first
$result->toReview();   // the pairs between both thresholds
$result->compared;     // the pairs compared
$result->oversized;    // the blocks left out, by key, with their size
$result->withheld;     // the sensitive fields its blocking keys could not read
$result->isComplete(); // whether every pair the blocking keys asked for was compared
```

Only the records that share a **blocking key** are compared, each pair once. `FieldValue` takes the normalized value of
a field as the key, `FieldPrefix` its first characters; implement `BlockingKeyInterface` for another, such as a phonetic
code. Several keys catch what one misses: a pair that differs by its postal code may share the first letters of its
name. Without a key, every record is in one block.

The bounds of `Limits` keep a scan from holding a worker: 100 000 records read, 500 records in a block, 200 000 pairs
compared, 1 000 characters in a value. A block larger than the bound is left out and named in `oversized`: its key is
too common to tell anything, choose a finer one. When the bound on pairs stops the scan, `truncated` is true.

## Dismissed pairs

When a person says two records are not the same thing, the application dismisses the pair; it is never proposed again,
whatever its score:

```php
$dismissedPairs->dismiss('42', '97');
$dismissedPairs->restore('42', '97'); // proposed again
$dismissedPairs->forget('97');        // every pair of a record merged or erased
```

`InMemoryDismissedPairs` keeps them in memory; an application keeps them in its database by implementing
`DismissedPairsInterface`.

## Sensitive fields

A rule built with `sensitive: true` — a birth date, a health number — is not read unless the call says the caller may:

```php
$detector->compare($left, $right, sensitive: $user->mayReadBirthDates());
```

Unread, its `FieldScore` says `FieldOutcome::Sensitive` and weighs nothing.

A scan takes the same argument, and its blocking keys follow it too: without the permission, each gets the records without
their sensitive fields. A key on a birth date then groups nobody, the scan names the field in `withheld` and is not
complete. `withheld` knows the fields of `FieldValue` and `FieldPrefix`, not those a key of yours reads. Keep a blocking
key on a field anyone may read, or the pairs only the sensitive one brings together are missed.

## Events, for example

Two events are probably the same when they take place at the same venue, start at the same minute, and have close
titles:

```php
$detector = new DuplicateDetector([
    Rule::agreement('venue', new Exact(), 0.95, 0.01),
    Rule::agreement('start', new Exact(), 0.9, 0.001),  // 2026-12-04T19:30
    Rule::agreement('title', new Trigram(), 0.85, 0.02, atLeast: 0.6, normalizers: [new Casefold(), new StripAccents()]),
], new Thresholds(12.0, 6.0), [new FieldValue('start')]);
```
