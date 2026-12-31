<!-- phil-dev source-sha256=ff0af656736a54e59fb2428e8c81e69357941964ae0cd777912f4e641c67c162 -->
# Installation

## Prérequis

| Paquet | Version | Utilisé pour |
|---|---|---|
| PHP | 8.5 ou plus récent | |
| `phil/migration` | ^0.2 | Les annonces, les canaux, les décorateurs |
| `doctrine/doctrine-migrations-bundle` | ^4.0 | Les migrations, et la fabrique de dépendances qu'enveloppe le bundle |
| `doctrine/migrations` | ^3.9 | La fabrique de migrations et le migrateur |
| `doctrine/dbal` | ^4.6 | La connexion des migrations, à côté de laquelle attendent les annonces d'une exécution échouée |
| `symfony/notifier` | ^8.2 | Les transports de chatter par lesquels les canaux sont envoyés |
| `symfony/config`, `symfony/dependency-injection` | ^8.2 | La configuration et les services |

## Enregistrer

```php
// config/bundles.php
return [
    // ...
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Phil\MigrationBundle\PhilMigrationBundle::class => ['all' => true],
];
```

## Les transports de chatter

Chaque canal nomme un transport de chatter du notifier :

```yaml
# config/packages/notifier.yaml
framework:
    notifier:
        chatter_transports:
            discord_releases: '%env(DISCORD_RELEASES_DSN)%'
            discord_news: '%env(DISCORD_NEWS_DSN)%'
```

Sans aucun canal, les migrations annoncent quand même (`note()` et `news()` fonctionnent toujours) et rien n'est envoyé,
de sorte que le chatter n'est pas nécessaire.

Les messages vont directement à ces transports, jamais par un bus de messages : avec MySQL, une migration qui change une
table ferme la transaction ouverte sans le dire, et un bus par défaut muni du middleware `doctrine_transaction` refuserait
alors chaque message. `framework.notifier.message_bus` et le routage Messenger de `ChatMessage` n'ont aucun effet sur les
annonces.

## Quand le service demande de ralentir

Discord répond 429, trop de requêtes, à une longue annonce envoyée d'un coup. Le client HTTP de Symfony attend le temps
que demande la réponse, puis réessaie, si on le lui dit :

```yaml
# config/packages/http_client.yaml
framework:
    http_client:
        default_options:
            retry_failed:
                http_codes: [429]
                max_retries: 3
```

Ce réglage vaut pour toutes les requêtes du client par défaut de l'application. Seul 429 y figure : le service n'a pas
pris le message, et le renvoyer ne le publie donc jamais deux fois. Sans ce réglage, un message refusé ainsi manque au
canal ; les suivants partent quand même, et le journal dit combien manquent.
