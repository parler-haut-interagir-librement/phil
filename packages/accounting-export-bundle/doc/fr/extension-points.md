<!-- phil-dev source-sha256=7683f601053fc969cef70fbcac4a34ad2dba2c7e8684c1ca667b7fc4097084f8 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les versements de votre processeur | Implémentez `Phil\AccountingExportBundle\Application\Port\PayoutSource` et nommez-le dans `source` |
| Écrire un autre format | Implémentez `Phil\AccountingExportBundle\Application\Contract\JournalFormat` ; l'autoconfiguration lui donne l'étiquette `phil_accounting_export.format` |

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

## `JournalFormat`

Un format a un nom de lettres minuscules, de chiffres et de `-`, que demande `--format`, et écrit une liste
d'écritures. Deux formats du même nom sont refusés.
