<!-- phil-dev source-sha256=701f82fd89b8d062535527e5a5ae779983b460c57003d0d6fcc2684240b268a2 -->
# Installation

```sh
composer require phil/secret-santa-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\SecretSantaBundle\PhilSecretSantaBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec ext-sodium et ext-mbstring, Symfony 8.2 ou plus récent et Doctrine DBAL
4.6 ou plus récent.

## Le secret de scellement

Le bundle scelle ce qu'il garde avec une clé dérivée de `phil_secret_santa.secret`, `%kernel.secret%` par défaut.
Donnez-lui un secret à lui, de 32 octets ou plus, gardé aussi longtemps que les échanges : un secret changé rend
illisibles chaque tirage, adresse, question et réponse gardés.

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # puis SECRET_SANTA_SECRET=... dans vos secrets
```

## Les tables

Avec `doctrine/orm` installé, les trois tables rejoignent le schéma que génère l'ORM pour leur connexion, et
`doctrine:migrations:diff` écrit la migration qui les crée :

| Table | Ce qu'elle garde |
|---|---|
| `phil_secret_santa_exchange` | Chaque échange : son organisateur, le trajet des cadeaux, le moment des adresses, son tirage scellé. |
| `phil_secret_santa_participant` | Chaque participant d'un échange, avec son adresse scellée. |
| `phil_secret_santa_question` | Chaque question : son donneur, son rang, le texte scellé et la réponse scellée. |

Sur MySQL et MariaDB, les identifiants sont gardés en `utf8mb4_bin` : `Noel` et `noel` sont deux échanges, comme sur les
autres plateformes.

Sans l'ORM, créez-les à partir de `SecretSantaTables::configure()`, qui rend un nouveau `Schema` DBAL avec les tables :

```php
$schema = SecretSantaTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```
