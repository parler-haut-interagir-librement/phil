# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a signal of the application's own | Implement `SignalInterface` of phil/fraud-signals: autoconfiguration tags it `phil_fraud_signals.signal`, or tag it yourself |
| Count elsewhere than in a cache pool | Implement `CounterStoreInterface` of phil/fraud-signals, with an atomic increment, and name the service in `store` |
| Download the lists with another client | Name the service in `http_client` |

## A signal of the application's own

```php
use Phil\FraudSignals\{Finding, Submission};
use Phil\FraudSignals\Contract\SignalInterface;

final readonly class FirstOrderAboveLimit implements SignalInterface
{
    public function name(): string { return 'app.first-order'; }

    public function inspect(Submission $submission): ?Finding { /* a Finding with its reason, or null */ }
}
```

Its name is unique among the signals and may be named in `policy.observing`. A signal keeps nothing between two calls
but what it counts in its store.
