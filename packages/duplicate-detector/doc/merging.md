# Merging

## The plan

`MergePlanner` plans the merge of records into one that stays, the **survivor**. The library never applies it:

```php
use Phil\DuplicateDetector\Merge\MergePlanner;

$plan = new MergePlanner()->plan($survivor, [$duplicate]);
```

For each field any record has, the survivor's first:

- a value the records share, or that only one holds, is kept, with the record it comes from;
- where they hold different values, the field is a **conflict**: the survivor's value is proposed, or the first one
  given when the survivor has none, until a person chooses;
- a field none of them fills stays null;
- a field a record **emptied on purpose** stays empty, and is a conflict when another record still holds a value.

Each `FieldDecision` gives the value, the record it comes from, and every record's value, to show side by side.

## A field emptied on purpose

An address withdrawn and an address never given are both null, and the older record often still holds the one withdrawn.
Name the fields someone emptied, in the third argument of `Record`:

```php
$survivor = new Record('a', ['name' => 'Ana', 'email' => null], cleared: ['email']);
```

The plan then proposes no address, and waits for a person: it never takes the old value by itself, whichever record
survives. `FieldDecision::$clearedBy` names the records that emptied the field, to show "removed" rather than "not
given", and `$plan->record()->cleared` names the fields to keep as emptied, for the next merge.

## Choices

The person who merges chooses, for a field, the record whose value wins:

```php
$plan = $planner->plan($survivor, [$duplicate], ['city' => $duplicate->id]);

$plan->conflicts();  // the fields where the records differ
$plan->unresolved(); // the conflicts nobody chose yet
$plan->isResolved(); // whether every conflict was chosen
$plan->record();     // the survivor as it becomes
```

A choice may also empty a field: choose a record that does not fill it. A choice that names a field no record has, or a
record outside the merge, is refused.

A merge takes 1 to 20 records into the survivor; `Limits::$merge` changes the bound.

## What the application applies

The plan keeps the **original records** whole in `$plan->originals`, the survivor first. The application, once a person
approved the plan:

1. writes the fields of `$plan->record()` on the survivor, and which of them were emptied;
2. rewrites the references to the merged records — comments, registrations, orders — onto the survivor;
3. redirects the addresses of the merged records to the survivor's, through `phil/redirects-bundle`;
4. records the originals in its journal, through `phil/audit-bundle`, so that the merge can be undone;
5. forgets the pairs of the merged records in the dismissed pairs.

The plan holds every value of every record, those withdrawn included: keep it out of the logs, and give the originals in
the journal the same retention and the same erasure as the records themselves.

The plan holds no history and no permission: who may merge is the application's rule.
