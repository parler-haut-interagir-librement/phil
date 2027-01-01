# The counter

## Preparing

```php
foreach ($counter->toPrepare($tomorrow) as $rental) {
    foreach ($counter->preparation($rental->id) as $line) {
        // $line->name, $line->quantity, $line->available, $line->isShort()
        foreach ($line->sources as $holding) {
            // $stockroom->path($holding->place->reference): Warehouse, Shelf B, Crate 3
        }
    }
}
```

The containers are read from the stockroom as they stand now, each item's home first.

## Handing over

```php
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\PickedPiece;

$counter->handOver($rental->id, [
    new PickedPiece('projector-2', evidence: new Evidence('Scratch on the lid.', ['photo-118'])),
]);
```

`$picked` names the units scanned. For an equipment, pick all its pieces or none: those not picked are taken in the
order of the equipment's items, those still in their turnaround last, never among the pieces set aside. Each piece
leaves the stockroom for the holder named by the rental's identifier, which is also the reference of the movement:
`$stockroom->movementsOf($rental->id)` tells the whole story.

The rental must be confirmed, its span not over, and its deposit held if it asks for one. It may leave before its start
when nobody else has the pieces until then; from the start of the preparation on, this is not checked again.

### A turnaround not finished

Pieces that came back late may be in the stockroom before they are cleaned and checked. The handover is then refused,
unless someone accepts it. Warn before the gesture:

```php
foreach ($counter->turnaroundPending($rental->id) as $refusal) {
    // $refusal->equipment, $refusal->violation->parameters['free'] pieces ready, all of them at $refusal->readyAt
}

$counter->handOver($rental->id, turnaroundAccepted: true);
```

Give `turnaroundPending()` the pieces picked by hand as well: a unit in its turnaround is told even when another one is
ready. Accepting waives the turnaround only: pieces that are not there, or promised to someone else before the start of
the rental, still do not leave.

Photos are identifiers the application gives, 20 at most each time: the library stores no file.

## Taking back

```php
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\PieceCondition;

$counter->takeBack($rental->id, [
    new CountedPiece('chair', 38),
    new CountedPiece('chair', 1, PieceCondition::Damaged, new Evidence('Broken hinge.', ['photo-119'])),
]);
```

Forty chairs left; one is still out, and the rental with it. Count it when it comes back, or write it off.

| Condition | What happens |
|---|---|
| `Good` | Back to the item's home, or to the container named; offered again after the turnaround |
| `Damaged` | Back as well, and not offered: a unit needs a repair, pieces counted as a quantity are set aside |
| `Lost` | Written off in the stockroom |

Give `seen:`, the number of `Rental::$returned` when the count began, and the same form sent twice is refused rather than
taken for the rest.

An early return frees the pieces early, after their turnaround. Everything counted is checked before the first piece
moves.

```php
$counter->writeOff($rental->id, new Evidence('Never came back.')); // all that is still out
```

## Overdue

```php
foreach ($counter->overdue() as $rental) {
    // $rental->holder, $rental->interval->end, $rental->outstanding(), $rental->lateFee($clock->now())
}
```

A late rental holds its pieces until now: nobody rents them this minute. For later, the library counts on their
return, since it cannot know when that will be; watch the overdue rentals before promising the same pieces for
tomorrow.

To remind renters before the end, `Phil\Reservation\ReminderSchedule` gives the moments from an interval that starts
when the rental ends.
