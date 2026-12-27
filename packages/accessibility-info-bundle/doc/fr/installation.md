<!-- phil-dev source-sha256=a6279c5d25dcd805807bd125f15245d162bb99c1b120c6438ad5990b17b5fc7b -->
# Installation

```sh
composer require phil/accessibility-info-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` et importez ses routes :

```php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

Le paquet demande PHP 8.5 ou plus récent et Symfony 8.2 ou plus récent. Le magasin `doctrine`, par défaut, demande
Doctrine : `composer require doctrine/orm` ; la prochaine migration de l'application crée ses deux tables. La page des
organisateurs demande Symfony Security (`symfony/security-bundle`), les besoins d'accès scellés Symfony KeyManagement
(`symfony/key-management`), et les pages en français le traducteur (`symfony/translation`).

## Les tables

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les besoins d'accès d'`ann` ne remplacent jamais ceux
d'`Ann`.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_accessibility_info` | `info_key` |
| `phil_accessibility_info_access_need` | `info_key`, `participant` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.2

Avant la 0.3, les tables que `doctrine:migrations:diff` créait sur MySQL et MariaDB gardaient la collation par défaut de
la connexion : les clés ignoraient la casse et les accents. `doctrine:migrations:diff` écrit maintenant la migration qui
amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec `doctrine:migrations:migrate`. Elle a été essayée sur
MySQL 8.4 et MariaDB 11.8. MySQL réécrit les tables et retient les écritures pendant ce temps : choisissez un moment
calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

Sans l'ORM, amenez chaque table à ses nouvelles colonnes dans une migration de l'application :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;

$manager = $connection->createSchemaManager();
$tables = AccessibilityInfoTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` déclarait ses besoins d'accès après `Ann` pour
le même lieu ou événement, ils remplaçaient ceux d'`Ann`, qui sont perdus, et restaient sur la ligne d'`Ann`. Scellés
pour `ann`, ils ne s'y ouvrent pas : `AccessNeedsVault::everythingOf('Ann')` donne null pour ce lieu ou cet événement,
et `all()` lève `UnreadableAccessNeeds`. Après la migration, appelez `everythingOf()` pour chaque participant ; là où il
donne null alors que la clé du scellement existe toujours, appelez `withdraw()`, puis demandez à cette personne, et à
celles dont l'identifiant ne diffère que par la casse ou les accents, de déclarer leurs besoins de nouveau. Un retrait
ou un effacement a aussi pu enlever les besoins de l'autre : demandez-les-lui aussi.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les participants avec leur longueur, pour
qu'`ann` suivi d'une espace ne lise, ne remplace ni ne retire jamais les besoins d'`ann` ; la table garde un seul des
deux, et déclarer pour le second lève `InvalidAccessNeeds`. Si la table contient déjà les deux, la migration s'arrête
sur `Duplicate entry` sans perdre une ligne ; trouvez-les avant, retirez les besoins de celui qui a les espaces, puis
relancez-la :

```sql
SELECT info_key, RTRIM(participant) FROM phil_accessibility_info_access_need
GROUP BY info_key, BINARY RTRIM(participant), RTRIM(participant) HAVING COUNT(*) > 1;
```
