<!-- phil-dev source-sha256=3f6cd2bcb985a5422d20e31c088385a60772f92811c48149e2017e7603141d0c -->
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

Donnez chaque référence une seule fois : un versement donné deux fois, après une pagination par exemple, est refusé. Le
jour d'un versement est écrit tel qu'il se lit dans le fuseau de sa date, et rien n'est converti : donnez le jour du
relevé bancaire. La commande donne `$from` et `$to` à minuit UTC.

## `JournalFormat`

Un format a un nom de lettres minuscules, de chiffres et de `-`, que demande `--format`, et écrit une liste
d'écritures. Deux formats du même nom sont refusés.
