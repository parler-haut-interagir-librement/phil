# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the payouts of your processor | Implement `Phil\AccountingExportBundle\Application\Port\PayoutSource` and name it in `source` |
| Write another format | Implement `Phil\AccountingExportBundle\Application\Contract\JournalFormat`; autoconfiguration tags it `phil_accounting_export.format` |

## `PayoutSource`

```php
use Phil\AccountingExportBundle\Application\Port\PayoutSource;

final class ProcessorPayouts implements PayoutSource
{
    public function payouts(DateTimeImmutable $from, DateTimeImmutable $to): iterable
    {
        // The payouts deposited from $from to $to, both included, the oldest first.
        return [];
    }
}
```

Give each reference once: a payout given twice, after a pagination for instance, is refused. The day of a payout is
written as it reads in the date's own timezone, and nothing is converted: give the day of the bank statement. The
command gives `$from` and `$to` at midnight UTC.

## `JournalFormat`

A format has a name of lowercase letters, digits and `-`, which `--format` asks for, and writes a list of entries.
Two formats of one name are refused.
