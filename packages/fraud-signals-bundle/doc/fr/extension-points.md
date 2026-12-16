<!-- phil-dev source-sha256=3a09ea2b85ed7ef105c44592f168f1c3ea55551fcd9e44e35057495aafa99dd7 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Ajouter un signal propre à l'application | Implémenter `SignalInterface` de phil/fraud-signals : l'autoconfiguration lui met l'étiquette `phil_fraud_signals.signal`, ou mettez-la vous-même |
| Compter ailleurs que dans un pool de cache | Implémenter `CounterStoreInterface` de phil/fraud-signals, avec un incrément atomique, et nommer le service dans `store` |
| Télécharger les listes avec un autre client | Nommer le service dans `http_client` |

## Un signal propre à l'application

```php
use Phil\FraudSignals\{Finding, Submission};
use Phil\FraudSignals\Contract\SignalInterface;

final readonly class FirstOrderAboveLimit implements SignalInterface
{
    public function name(): string { return 'app.first-order'; }

    public function inspect(Submission $submission): ?Finding { /* a Finding with its reason, or null */ }
}
```

Son nom est unique parmi les signaux et peut être nommé dans `policy.observing`. Un signal ne garde rien entre deux
appels que ce qu'il compte dans son magasin.
