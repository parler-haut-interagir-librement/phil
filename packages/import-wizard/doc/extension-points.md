# Extension points

The library is in its `0.x` releases: the ports, the value objects and the exceptions may change in a minor release,
said in the changelog. They are meant to be stable from `1.0`.

## Ports

| Port | Implemented by | Does |
|---|---|---|
| `Contract\ImportTarget` | the application or the bundle that owns the records | writes the batches of one type, answers the lookups |
| `Contract\KeyLookup` | the same, through `ImportTarget` | says which natural keys of a type exist |
| `Contract\CurrentValues` | the same, optionally | gives the values of the records the file updates, to show their changes |
| `Contract\RowSource` | `CsvRowSource`, or an adapter | gives the header and the rows of a file, with their lines |
| `Contract\RowRule` | `DateOrder`, or the application | checks the cells of a row together |

## The target

A target writes one importable type. `existing()` returns, among the keys it is given, those of the records of a type
that exist — its own type for the creates and updates, the types of the references for them. `write()` creates and
updates the rows of a batch in their order, and returns the errors of the rows it refused, by line; their words never
repeat a value of the row.

```php
use Phil\ImportWizard\Contract\ImportTarget;
use Phil\ImportWizard\Import\Batch;
use Phil\ImportWizard\Plan\CellError;
use Phil\ImportWizard\Plan\NaturalKey;
use Phil\ImportWizard\Plan\RowAction;

final readonly class UnitTarget implements ImportTarget
{
    public function __construct(private UnitRepository $units)
    {
    }

    public function type(): string
    {
        return 'organisational-unit';
    }

    public function existing(string $type, array $keys): array
    {
        $codes = array_map(static fn (NaturalKey $key): string => $key->parts[0], $keys);
        $found = $this->units->existingCodes($codes); // one query for the chunk

        return array_values(array_filter($keys, static fn (NaturalKey $key): bool => \in_array($key->parts[0], $found, true)));
    }

    public function write(Batch $batch): array
    {
        $errors = [];

        foreach ($batch->rows as $row) {
            if ($this->units->isArchived($row->key->parts[0])) {
                $errors[$row->line] = [CellError::refusedByTarget('code', 'the unit is archived')];

                continue;
            }

            RowAction::Create === $row->action
                ? $this->units->create($row->values)
                : $this->units->update($row->key->parts[0], $row->values); // only the columns $row->has()
        }

        $this->units->flush();

        return $errors;
    }
}
```

A target that also implements `CurrentValues` lets the dry run show the fields each update changes. `current()`
receives keys of its own type, those of the records the file updates, and returns their values by the text of the key,
then by column; a column it leaves out is not compared, a record it leaves out shows no changes.

```php
public function current(string $type, array $keys): array
{
    $values = [];

    foreach ($this->units->byCodes(array_map(static fn (NaturalKey $key): string => $key->parts[0], $keys)) as $unit) {
        $values[new NaturalKey([$unit->code])->toString()] = ['name' => $unit->name, 'parent_code' => $unit->parentCode];
    }

    return $values;
}
```

A target writes a batch in one transaction when it can. The importer calls it from the request or the worker that
confirms the import; a long import is handed to a worker by the application, with the identifier of the stored file
and of the confirmed fingerprint, never the rows.

## An import in a worker

The application hands a long import to Messenger in one message, with the identifier of the stored file and the
confirmed fingerprint. Its handler plans the file again and passes that fingerprint to `Importer::commit()`, which
refuses a plan that changed since the preview.

A target that queues a message for each record it writes — the welcome email of each person created, for instance —
dispatches those of a batch together through Messenger's `BatchDispatcher`, rather than one `dispatch()` per record:
the transports that send several messages at once, Doctrine, Redis, AMQP and Amazon SQS, then make one request per
batch. On Doctrine and SQLite, 2,500 messages take about 50 ms by batches against about 1 s one by one
(`QueueingBench` of `phil/newsletter-bundle`).

```php
use Symfony\Component\Messenger\BatchDispatcher;

public function write(Batch $batch): array
{
    [$created, $errors] = $this->people->write($batch->rows);
    new BatchDispatcher($this->bus)->dispatch(array_map(static fn (string $id): WelcomePerson => new WelcomePerson($id), $created));

    return $errors;
}
```

For the workers:

- Give the imports a transport of their own, apart from the short messages a person waits for: an import of 20,000
  rows holds its worker for minutes.
- To run more imports at once, run several workers on that transport rather than `messenger:consume --concurrency`.
  In Symfony 8.2.0, the parent process of `--concurrency` waits for a busy child at each of its flushes, so a handler
  longer than about 15 seconds freezes it until the handler ends (symfony/symfony#68459); and the messages of a handler
  that works by batches all go to one child, which gains nothing.
- Set `--time-limit` longer than the slowest import: a worker checks it between messages, never during one.

```sh
php bin/console messenger:consume import --time-limit=3600
```

### An import handled twice

Messenger delivers a message at least once. A worker stopped during an import never acknowledges its message, which
goes to another worker: on Doctrine and Redis once `redeliver_timeout` has passed, at once on RabbitMQ. An import longer
than `redeliver_timeout` is even handed to a second worker while the first still writes it. `Importer::commit()` checks
the plan, not whether it was already written, so the handler of the import message guards it:

- set the `redeliver_timeout` of the imports' transport above the longest import;
- take a lock of `symfony/lock` named after the import, without waiting, so that a duplicate running at the same time
  writes nothing, with a lifetime above the longest import;
- mark the import done once committed, and check the mark first, so that a message delivered again afterwards writes
  nothing either; a target that writes each record under an identifier drawn from the row stands the rest.

```php
use Symfony\Component\Lock\LockFactory;

public function __invoke(RunImport $message): void
{
    $lock = $this->locks->createLock('import.'.$message->importId, 3600.0);

    if (!$lock->acquire()) {
        return; // another worker runs this import
    }

    try {
        if ($this->imports->isDone($message->importId)) {
            return;
        }

        $result = $this->importer->commit($this->plans->of($message->importId), $this->target, $message->fingerprint);
        $this->imports->done($message->importId, $result);
    } finally {
        $lock->release();
    }
}
```

## Targets to write

These targets belong to the bundles that own the records, and are written there:

- **Courses** — the people (`LmsProfiles::people()`) and the enrolments (`LmsProfiles::enrolments()`): `existing()`
  answers the `person` and `course` keys; `write()` creates the accounts of the people and their enrolments, with the
  role and the dates.
- **Organisations** — the units (`LmsProfiles::organisationalUnits()`): `existing()` answers the `organisational-unit`
  keys; `write()` creates and moves the units, a parent always written in an earlier batch than its children; the
  `unit_code` of a person is answered by the same keys.

- **Questions** — the questions of an assessment and of a survey: their profiles and targets are written in the
  packages that own them, as [Question files](question-files.md) says.

## Sources

`CsvRowSource` reads CSV, `SpreadsheetRowSource` a sheet of an XLSX or ODS workbook; `StackedRowSource` reads several
sources as one and `PivotedRowSource` a source with a column per group and field. An adapter reads any other format —
rows from an API — by implementing `RowSource`: `headers()` returns the trimmed header cells, `rows()` the `SourceRow`s
after it, each with the physical line the person will look for, blank rows included, in order. The planner reads the
rows once.

## Rules

A rule implements `RowRule`: `check()` receives the values of a row by column — null for an empty cell — and returns
its `CellError`s; `name()`, `toArray()` and `fromArray()` serialise it with the profile. A profile read back with
`ImportProfile::fromArray($data, ruleTypes: [MyRule::class])` knows it.

## Options

- `Column`: type, required, header, aliases, length, choices, reference, unknown marks.
- `ImportProfile`: type, columns, natural key, rules, mapping, pivot, total.
- `CsvDialect`: delimiter, quote, encoding, byte order mark, formula guard.
- `SourceLimits`: bytes, rows, cells a row, cells of the file.
- `Importer`: the size of a batch.
