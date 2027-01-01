# Installation

## Requirements

| Package | Version | Used for |
|---|---|---|
| PHP | 8.5 or later | |
| `phil/migration` | ^0.2 | The announcements, the channels, the decorators |
| `doctrine/doctrine-migrations-bundle` | ^4.0 | The migrations, and the dependency factory the bundle wraps |
| `doctrine/migrations` | ^3.9 | The migration factory and the migrator |
| `doctrine/dbal` | ^4.6 | The connection of the migrations, beside which the announcements of a failed run wait |
| `symfony/notifier` | ^8.2 | The chatter transports the channels are sent through |
| `symfony/config`, `symfony/dependency-injection` | ^8.2 | The configuration and the services |

## Registering

```php
// config/bundles.php
return [
    // ...
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Phil\MigrationBundle\PhilMigrationBundle::class => ['all' => true],
];
```

## The chatter transports

Each channel names a chatter transport of the notifier:

```yaml
# config/packages/notifier.yaml
framework:
    notifier:
        chatter_transports:
            discord_releases: '%env(DISCORD_RELEASES_DSN)%'
            discord_news: '%env(DISCORD_NEWS_DSN)%'
```

Without any channel, the migrations still announce — `note()` and `news()` keep working — and nothing is sent, so
the chatter is not needed.

The messages go straight to these transports, never through a message bus: on MySQL, a migration that changes a table
closes the open transaction without saying so, and a default bus with the `doctrine_transaction` middleware would then
refuse each message. `framework.notifier.message_bus` and the Messenger routing of `ChatMessage` have no effect on the
announcements.

## When the service asks to slow down

Discord answers 429, too many requests, to a long announcement sent in one go. The HTTP client of Symfony waits as long
as the answer asks, then tries again, once told to:

```yaml
# config/packages/http_client.yaml
framework:
    http_client:
        default_options:
            retry_failed:
                http_codes: [429]
                max_retries: 3
```

This applies to every request of the application's default client. Only 429 is listed: the service did not take the
message, so sending it again never posts it twice. Without it, a message refused this way is missing from the channel; the
next ones are still sent, and the log says how many are missing.
