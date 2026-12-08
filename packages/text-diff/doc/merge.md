# Merging three texts

Two people edit the same text from the same version: `TextDiff::merge()` takes that version, the base, and both edits,
and returns a `Merge`. What only one side changed is taken; the same change made on both sides is taken once; a stretch
of the base that each side changed differently is a conflict, kept with the base and both proposals for the caller to
settle.

```php
use Phil\TextDiff\MergeChunk;
use Phil\TextDiff\TextDiff;

$differ = new TextDiff();
$merge = $differ->merge('The quick brown fox.', 'The slow brown fox.', 'The quick brown dog.');

$merge->isClean(); // true
$merge->text();    // 'The slow brown dog.'

$merge = $differ->merge('The quick brown fox.', 'The slow brown dog.', 'The quick red cat.');

$merge->isClean();                 // false
$merge->conflicts()[0]->base;      // 'fox'
$merge->conflicts()[0]->ours;      // 'dog'
$merge->conflicts()[0]->theirs;    // 'cat'
$merge->resolve(static fn (MergeChunk $conflict): string => '['.$conflict->ours.'|'.$conflict->theirs.']');
// 'The slow red [dog|cat].'
```

## Granularity

The fourth argument is a `Tokenizer`, words by default. Words suit two people editing the same paragraph: each keeps
the other's change to a nearby word. Lines merge as `diff3` and `git merge-file` do, a conflict being a run of lines.
Paragraphs and HTML work the same way; in HTML, a tag is a token and is never cut.

## Chunks

`Merge::$chunks` lists the stretches in reading order. Each `MergeChunk` holds the text of the base and of each side
for that stretch, and its `MergeChunkKind`:

| Kind | The stretch | `merged()` |
|---|---|---|
| `Unchanged` | kept by both sides | the base |
| `Ours` | changed by the first side only | the first side |
| `Theirs` | changed by the second side only | the second side |
| `Both` | changed the same way by both sides | that change |
| `Conflict` | changed differently by each side, or inserted differently at the same place | `null` |

Put end to end, the chunks give each of the three texts back: the `base` of every chunk is the base, the `ours` the
first side, the `theirs` the second side.

## Reading the result

- `isClean()` says whether there is no conflict; `conflicts()` lists the conflict chunks.
- `text()` gives the merged text, and throws `UnresolvedConflict` when there is a conflict left.
- `resolve($resolver)` gives the merged text, each conflict replaced by what the callable writes for it: one side,
  both, or conflict markers in lines.

```php
$text = $merge->resolve(static fn (MergeChunk $conflict): string => "<<<<<<< ours\n".$conflict->ours
    ."=======\n".$conflict->theirs.">>>>>>> theirs\n");
```

## How it works

Each side is compared with the base by the same Myers' algorithm as `compare()`, and the tokens each comparison keeps
are paired with their place in the side. The merge then walks the base: tokens that both sides keep, at the place the
walk has reached in each, are an unchanged chunk; what lies between two of them is settled by which side changed it.
This is the diff3 of Khanna, Kunal and Pierce, « A Formal Investigation of Diff3 » (2007).

The bound of edits applies to each comparison: past it, a side is seen as replacing the middle of the base whole, so
the merge has wider conflicts, never a wrong text.
