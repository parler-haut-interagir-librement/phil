<!-- phil-dev source-sha256=4882b7c23129397b088694f97bfd4c8b16851f8d5958f2937685210cc5b43bd0 -->
# Installation

```sh
composer require phil/commerce-payment-plans-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_commerce_payment_plans.yaml` ;
aucun plan offert tant que ses conditions n'y sont pas écrites. Sans Flex, enregistrez le bundle dans `config/bundles.php`, après `PhilCommerceBundle` :

```php
Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension mbstring, Symfony 8.2 ou une version plus
récente, `phil/commerce-bundle` et Doctrine DBAL 4.6 ou une version plus récente.

## Les tables

Les plans vivent dans deux tables de la connexion DBAL `phil_commerce_payment_plans.connection`, `default` sauf
configuration contraire : `phil_commerce_payment_plan` et `phil_commerce_payment_plan_instalment`. Avec l'ORM installé,
le bundle les ajoute au schéma qu'il génère, si bien que `doctrine:migrations:diff` écrit la migration qui les crée.
Sans l'ORM, créez-les à partir de `PaymentPlanTables::configure()` :

```php
$platform = $connection->getDatabasePlatform();

foreach (PaymentPlanTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
    $connection->executeStatement($sql);
}
```

Les ventes différées qu'ouvrent les plans vivent dans la table de `phil/commerce-bundle`, `phil_commerce_deferred_sale`.

### Collation des clés

**Les numéros de commande se comparent octet par octet**, comme PHP les compare : le plan d'`A-1` n'est jamais trouvé
pour `a-1`.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_commerce_payment_plan` | `order_number` |
| `phil_commerce_payment_plan_instalment` | `order_number` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.1

Avant la 0.2, les tables que `doctrine:migrations:diff` créait sur MySQL et MariaDB gardaient la collation par défaut de
la connexion : les clés ignoraient la casse et les accents. `doctrine:migrations:diff` écrit maintenant la migration qui
amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec `doctrine:migrations:migrate`. MySQL réécrit les tables
et retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

Sans l'ORM, amenez chaque table à ses nouvelles colonnes dans une migration de l'application :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;

$manager = $connection->createSchemaManager();
$tables = PaymentPlanTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**Ce que la collation avait déjà confondu.** Chaque plan a gardé son numéro de commande et son échéancier : aucune ligne
n'a été mêlée. Une commande dont le numéro ne diffère d'un autre que par la casse ou les accents était refusée comme
déjà payée en versements, et rien n'était écrit pour elle : ouvrez son plan après la migration. Demandé avec l'autre
casse, `find()` échouait sur un plan sans versement ; il rend maintenant null.
