<!-- phil-dev source-sha256=c2307aefd864ec0c937f75c500d363de4d7975c60e688aef9e3ccc879d89576f -->
# Installation

```sh
composer require phil/reputation
```

Le paquet exige PHP 8.5 ou une version plus récente, avec `ext-mbstring`, et installe `psr/clock`,
`psr/event-dispatcher`, `symfony/uid` et `phil/trust-levels`.

## Construire le service

`Reputation` reçoit les règles, un magasin, une horloge PSR-20 et, facultativement, un répartiteur d'événements
PSR-14 :

```php
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Yaml\Yaml;

$reputation = new Reputation(
    ReputationRules::fromArray(Yaml::parseFile(__DIR__.'/config/reputation.yaml')),
    $store,                 // an implementation of Contract\ReputationStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ReputationChanged and SerialVotingDetected
);
```

- **Les règles** sont la configuration : les types de reconnaissance et leurs points, le plancher, le plafond
  quotidien et le seuil du vote en série. `ReputationRules::default()` donne des règles pour les questions et
  réponses ; [Règles](rules.md) décrit le format.
- **Le magasin** garde le registre. `InMemoryReputationStore` sert aux tests et aux scripts ; une application garde
  les entrées dans sa base de données en implémentant `Contract\ReputationStoreInterface`.
- **L'horloge** donne chaque moment, et le jour auquel chaque entrée appartient : une horloge figée dans les tests.
- **Le répartiteur** reçoit un `ReputationChanged` après chaque changement de points, et un `SerialVotingDetected`
  quand les reconnaissances d'une journée entre deux membres sont annulées.

Le service ne garde aucun état entre les appels : une seule instance sert toutes les requêtes d'un *worker*.
