<!-- phil-dev source-sha256=af24927508f8e7cee879ae4e53801bb330f55fd17356e6bedff929017d0b1cf1 -->
# Référence

Chaque type public et chaque service du paquet, avec son rôle.

| Type ou service | Rôle |
|---|---|
| `Phil\FraudSignalsBundle\PhilFraudSignalsBundle` | Le bundle : sa configuration `phil_fraud_signals`, ses services et l'autoconfiguration des signaux. |
| `Phil\FraudSignals\FraudAssessor` (service, public) | L'évaluateur de chaque signal étiqueté `phil_fraud_signals.signal`, avec la politique configurée. |
| `Phil\FraudSignals\Policy` (service) | Les scores d'une revue et d'une retenue, et ce qui est observé. |
| `Phil\FraudSignals\Contract\CounterStoreInterface` (alias) | Le magasin de compteurs des signaux de vélocité. |
| `phil_fraud_signals.signal.<name>` (services) | Un signal configuré chacun, comme `phil_fraud_signals.signal.velocity.email`. |
| `Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore` | Les compteurs dans un pool de cache, chaque clé sous son verrou quand il y a une fabrique de verrous, qui expire avec sa fenêtre. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles` | Lit une liste depuis son fichier, vide avec un avertissement quand le fichier manque ; remplace un fichier d'un bloc. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource` | Une liste de la configuration : son signal, son fichier, son adresse et sa borne. |
| `Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand` | `phil:fraud-signals:fetch-lists` : télécharge, vérifie et remplace les listes. |
