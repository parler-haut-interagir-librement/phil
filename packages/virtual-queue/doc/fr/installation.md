<!-- phil-dev source-sha256=2490ee70ebeefd921f9d6a0bd7b14e9f3eb42686d22d4dc7dc5324ef9675e736 -->
# Installation

```sh
composer require phil/virtual-queue
```

Le paquet demande PHP 8.5 ou une version plus récente, et rien d'autre.

## Une première file

Une file sert un kiosque ou une activité pendant une séance ou une journée. Sa politique tient les règles ; chaque
réglage est vérifié à la construction de la politique, et `InvalidPolicy` nomme celui qui sort de sa plage.

```php
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\QueuePolicy;

$policy = new QueuePolicy(
    capacity: 600,          // tickets given in all
    maxPartySize: 6,        // people per ticket
    returnWindow: 600,      // seconds a called visitor has to come
    maxRequeues: 1,         // second chances after a missed call
    serviceSeconds: 90,     // one party, until the pace is measured
    reminderPositions: 3,   // remind when fewer than 3 parties are ahead
    reminderSeconds: 600,   // or when the wait falls to 10 minutes
);

$line = new Line($policy);
```

| Réglage | Plage | Défaut |
|---|---|---|
| `capacity` | 1 à 20 000 | 1 000 |
| `maxPartySize` | 1 à 1 000 | 8 |
| `returnWindow` | 30 secondes à une journée | 600 |
| `maxRequeues` | 0 à 10 | 1 |
| `serviceSeconds` | 1 seconde à une journée | 120 |
| `throughputWindow` | 60 secondes à une journée | 1 800 |
| `minSamples` | 1 à 1 000 | 3 |
| `reminderSeconds` | 0 (jamais) à une journée | 600 |
| `reminderPositions` | 0 (jamais) à la capacité | 3 |
| `groupSize` | 1 à la capacité, ou null | null |
| `maxStepsBack` | 0 (jamais) à 10 | 1 |

## Les heures

Chaque méthode qui change un billet prend l'heure actuelle, de l'horloge de l'application : la bibliothèque ne lit
aucune horloge à elle, ce qui la garde testable et identique sur chaque serveur. Les heures sont gardées en secondes
entières, en UTC. Une heure antérieure à la dernière heure qu'un billet connaît — un serveur dont l'horloge retarde un
peu — est prise comme cette dernière heure, donc les heures d'un billet ne reculent jamais.

## Une requête

L'application charge la file, la change et l'enregistre dans une seule transaction :

```php
$line = $codec->decode($row->state);
$line->expire($clock->now());
$called = $line->callNext($seats, $clock->now());
$row->save($codec->encode($line), expectedVersion: $loadedVersion);
```

[Stockage](storage.md) explique le codec et comment deux requêtes simultanées restent justes.
