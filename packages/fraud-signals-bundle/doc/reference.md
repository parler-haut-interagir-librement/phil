# Reference

Every public type and service of the package, with its role.

| Type or service | Role |
|---|---|
| `Phil\FraudSignalsBundle\PhilFraudSignalsBundle` | The bundle: its configuration `phil_fraud_signals`, its services and the autoconfiguration of the signals. |
| `Phil\FraudSignals\FraudAssessor` (service, public) | The assessor over every signal tagged `phil_fraud_signals.signal`, with the configured policy. |
| `Phil\FraudSignals\Policy` (service) | The scores of a review and of a hold, and what is observed. |
| `Phil\FraudSignals\Contract\CounterStoreInterface` (alias) | The counter store of the velocity signals. |
| `phil_fraud_signals.signal.<name>` (services) | One configured signal each, such as `phil_fraud_signals.signal.velocity.email`. |
| `Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore` | The counters in a cache pool, each key under its lock when there is a lock factory, expiring with its window. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles` | Reads a list from its file again when the file changes, once per version for every worker through `cache.system`, empty with a warning when the file is missing; replaces a file whole. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListedSignal` | The signal `ip.<name>` or `email.<name>` of a list, over the version of its file current at each submission. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource` | One list of the configuration: its signal, its file, its address and its bound. |
| `Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand` | `phil:fraud-signals:fetch-lists`: downloads, checks and replaces the lists. |
