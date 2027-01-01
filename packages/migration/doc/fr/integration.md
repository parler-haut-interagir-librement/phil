<!-- phil-dev source-sha256=9fb3fcfa0f312401324c7cbbb64c2c704116c9591778ef57b408903f24724928 -->
# Intégration

Les décorateurs se branchent dans le `DependencyFactory` de Doctrine Migrations. À l'intérieur d'une définition,
demander à la fabrique le service en cours de définition donne celui que fabrique Doctrine Migrations, que le décorateur
enveloppe :

```php
$announcements = new Announcements();
$announcer = new Announcer([new Channel('discord_releases', 'en')], new ChatterPublisher($chatter), $logger);

$dependencyFactory->setDefinition(
    MigrationFactory::class,
    static fn (DependencyFactory $factory): MigrationFactory => new AnnouncingMigrationFactory($factory->getMigrationFactory(), $announcements),
);
$dependencyFactory->setDefinition(
    Migrator::class,
    static fn (DependencyFactory $factory): Migrator => new AnnouncingMigrator(
        $factory->getMigrator(),
        $announcements,
        $announcer,
        DbalPendingAnnouncements::beside($factory->getConnection()),
        $logger,
        $factory->getVersionComparator(),
    ),
);
```

Une application qui fournit déjà son propre `MigrationFactory` enveloppe plutôt celui-là, au lieu de le demander à la
fabrique de dépendances.

`DbalPendingAnnouncements::beside()` garde les annonces d'une exécution échouée dans la base de données migrée, sur une
connexion à elle : voir [Ce qui attend après une exécution échouée](reference.md#ce-qui-attend-après-une-exécution-échouée).
Le comparateur de versions n'est nécessaire que si l'application a donné le sien à Doctrine Migrations.

Les deux décorateurs partagent le même `Announcements`. La bibliothèque n'écoute aucun événement de Doctrine
Migrations : sans l'ORM, Doctrine Migrations les répartit vers un gestionnaire d'événements que personne ne peut
atteindre, alors que le migrateur voit chaque exécution, quelle que soit l'application.

Un `Publisher` propre à l'application remplace `ChatterPublisher` pour envoyer n'importe où ailleurs.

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
