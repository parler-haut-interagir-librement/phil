<!-- phil-dev source-sha256=8c0e60bb6e147c63690c3c41d6682ca362511d0502b2682726ae1af95e0095e4 -->
# Migrations

## Une migration qui annonce

```php
use Phil\Migration\AnnouncingMigration;
use Phil\Migration\News;

final class Version20261104120000 extends AnnouncingMigration
{
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Nouveau calendrier.', 'en' => '* A new calendar.']);
        $this->news(['fr' => new News('Le calendrier', ['Tous les événements, au même endroit.'], 'https://example.com/calendrier')]);

        $this->addSql('...');
    }
}
```

Les notes et les nouvelles de chaque migration d'une exécution sont envoyées ensemble une fois l'exécution réussie :
rien avec `--dry-run`, et rien quand une exécution échoue. Une migration sautée n'annonce rien. Une note qu'apportent
deux migrations de l'exécution, comme celle qu'un outil de l'application ajoute chaque fois que les librairies sont mises
à jour, n'est annoncée qu'une fois sur chaque canal, à sa première place.

Une migration qui annonce depuis un outil qui lui est propre, avec un traducteur ou le routeur, le fait comme la
fabrique de l'application les lui donne ; le bundle ne fait qu'ajouter les annonces.

## Quand un déploiement échoue

Les annonces des migrations qu'une exécution échouée laisse en place attendent dans la base de données, dans la table
`phil_migration_pending`, et partent avec le prochain `doctrine:migrations:migrate` qui réussit : une seule annonce pour
les deux, dans l'ordre des versions. La table n'existe que pendant que quelque chose attend. Une migration annulée depuis
n'est plus annoncée, et une exécution vers le bas n'envoie rien de ce qui attend.

Quand il ne reste aucune migration à exécuter, Doctrine Migrations s'arrête avant le bundle, avec ou sans
`--allow-no-migration` : ce qui attend reste pour la prochaine exécution qui exécute une migration. Le comportement complet
est dans la [référence de `phil/migration`](https://github.com/parler-haut-interagir-librement/migration/blob/main/doc/fr/reference.md#ce-qui-attend-après-une-exécution-échouée).

## Changer une table sur MySQL

Sur MySQL et MariaDB, une migration qui crée, change ou supprime une table dit qu'elle n'est pas transactionnelle :

```php
final class Version20261104130000 extends AnnouncingMigration
{
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Les événements ont un lieu.', 'en' => '* Events have a place.']);
        $this->addSql('ALTER TABLE event ADD place VARCHAR(100) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
```

Ils valident la transaction ouverte au premier `CREATE`, `ALTER` ou `DROP TABLE`, alors que DBAL la compte toujours
comme ouverte. La migration suivante qui passe par l'EntityManager demande alors un point de sauvegarde dans une
transaction qui n'existe plus, et échoue : `SAVEPOINT DOCTRINE_2 does not exist`.

Une telle migration s'en tient à ses tables, et une autre déplace les données : sans transaction, ce qui a été exécuté
avant une erreur reste. Doctrine Migrations refuse `--all-or-nothing` pour une exécution qui en contient une.

## Votre propre classe de base

```php
use Doctrine\Migrations\AbstractMigration;
use Phil\Migration\Announces;
use Phil\Migration\Announcing;

abstract class SiteMigration extends AbstractMigration implements Announcing
{
    use Announces;
}
```

## Votre propre fabrique

Une fabrique que l'application donne à DoctrineMigrationsBundle reste celle qui fabrique les migrations ; le bundle la
décore :

```yaml
doctrine_migrations:
    services:
        'Doctrine\Migrations\Version\MigrationFactory': 'App\Doctrine\Migrations\MigrationFactory'
```

Il en va de même pour un `Doctrine\Migrations\Migrator` donné à cet endroit.

La décoration du bundle vient après les autres décorations du même service : DoctrineMigrationsBundle décore sa propre
fabrique pour rendre les migrations du conteneur, et les annonces sont données à ce que rend cette fabrique.

## Migrations du conteneur

Avec `enable_service_migrations`, DoctrineMigrationsBundle prend des migrations dans le conteneur, étiquetées
`doctrine_migrations.migration`, et celles qu'aucun dossier ne liste ne passent jamais par une fabrique. Chacune qui est
`Announcing` reçoit les annonces au moment où le conteneur la construit, par un appel à `announceWith()` :

```yaml
doctrine_migrations:
    enable_service_migrations: true

services:
    App\Migrations\Version20261104000200:
        autoconfigure: true
```

Une migration dont la définition appelle déjà `announceWith()` garde cet appel.

## Un processus, une exécution

Doctrine Migrations fige une migration une fois qu'elle a été exécutée, exécution à blanc comprise. Chaque
`doctrine:migrations:migrate` s'exécute dans son propre processus, comme le fait la console ; un test qui exécute les
migrations deux fois redémarre son noyau entre les deux.
