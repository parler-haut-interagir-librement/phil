<!-- phil-dev source-sha256=74fd993ddd006071d7c3d186d6185e3b95d3290dc980dee3bafc2b45cfaa1a3b -->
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
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles` | Relit une liste depuis son fichier quand le fichier change, une fois par version pour tous les workers par `cache.system`, vide avec un avertissement quand le fichier manque ; remplace un fichier d'un bloc. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListedSignal` | Le signal `ip.<nom>` ou `email.<nom>` d'une liste, sur la version de son fichier courante à chaque soumission. |
| `Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource` | Une liste de la configuration : son signal, son fichier, son adresse et sa borne. |
| `Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand` | `phil:fraud-signals:fetch-lists` : télécharge, vérifie et remplace les listes. |
