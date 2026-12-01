# Doctrine

With DoctrineBundle, the bundle registers the column type `phil_opening_hours`: `OpeningHours` in one JSON column,
as `phil/opening-hours`'s `OpeningHoursArray` writes them.

```php
#[ORM\Column(nullable: true)]
private ?OpeningHours $hours = null;
```

The column names no type: the bundle maps a property typed `OpeningHours` to `phil_opening_hours`, after the typed field
mapper of the application, and a column that names its `type` keeps it.

A value that is not `OpeningHours` is refused on writing; a stored text that is no JSON, nested more than 6 levels,
or no hours, on reading.
