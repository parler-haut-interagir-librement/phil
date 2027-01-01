<!-- phil-dev source-sha256=a5964df872927895fc5f36f7d2d18ddf71509326e3324e582653605a5774e76f -->
# Points d'extension

Ce qu'une application configure, remplace ou utilise. Les types sont ceux de `phil/migration`.

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `channels` | Où et comment chaque version est annoncée : un canal par transport et par locale, notes ou nouvelles, titres, message le plus long ; voir [Configuration](configuration.md) |

## Services

| Service | Comment une application l'utilise |
|---|---|
| `Phil\Migration\Publisher` | Remplacé par un service propre à l'application pour envoyer ailleurs qu'à un transport de chatter ; `ChatterPublisher` par défaut, enregistré quand un canal est configuré |
| `Phil\Migration\Contract\PendingAnnouncements` | Remplacé par un service propre à l'application pour garder les annonces d'une exécution échouée ailleurs que dans la base de données migrée |
| `Doctrine\Migrations\Version\MigrationFactory`, `Doctrine\Migrations\Migrator` | Ceux de l'application, donnés à DoctrineMigrationsBundle, restent ceux qui font le travail : le bundle les décore ; voir [Migrations](migrations.md#votre-propre-fabrique) |

## Migrations

Une migration annonce en étendant `AnnouncingMigration`, ou une classe de base propre à l'application qui implémente
`Announcing` et utilise le trait `Announces` ; voir [Migrations](migrations.md#votre-propre-classe-de-base).
