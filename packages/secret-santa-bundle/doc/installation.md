# Installation

```sh
composer require phil/secret-santa-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\SecretSantaBundle\PhilSecretSantaBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with ext-sodium and ext-mbstring, Symfony 8.2 or later and Doctrine DBAL 4.6 or
later.

## The sealing secret

The bundle seals what it stores with a key derived from `phil_secret_santa.secret`, `%kernel.secret%` by default. Give
it a secret of its own, of 32 bytes or more, kept as long as the exchanges: a changed secret leaves every stored draw,
address, question and answer unreadable.

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # then SECRET_SANTA_SECRET=... in your secrets
```

The Flex recipe reads the secret from `SECRET_SANTA_SECRET` and adds that variable to `.env`, empty: set it in
`.env.local` or the secrets vault with the deployment. Until then, the exchanges stop, and so do all the access and
erasure requests of `phil/privacy-bundle`, which calls every module.

## The tables

With `doctrine/orm` installed, the three tables join the schema the ORM generates for their connection, and
`doctrine:migrations:diff` writes the migration that creates them:

| Table | What it keeps |
|---|---|
| `phil_secret_santa_exchange` | Each exchange: its organizer, how gifts travel, when addresses are shown, its sealed draw. |
| `phil_secret_santa_participant` | Each participant of an exchange, with their sealed address. |
| `phil_secret_santa_question` | Each question: its giver, its order, the sealed text and the sealed answer. |

On MySQL and MariaDB, the identifiers are stored in `utf8mb4_bin`: `Noel` and `noel` are two exchanges, as on the other
platforms.

Without the ORM, create them from `SecretSantaTables::configure()`, which gives back a new DBAL `Schema` with the tables:

```php
$schema = SecretSantaTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```
