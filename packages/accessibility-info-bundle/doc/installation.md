# Installation

```sh
composer require phil/accessibility-info-bundle
```

Then register the bundle in `config/bundles.php` and import its routes:

```php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

The package needs PHP 8.5 or later and Symfony 8.2 or later. The default `doctrine` store needs Doctrine:
`composer require doctrine/orm`; the next migration of the application creates its two tables. The organiser page
needs Symfony Security (`symfony/security-bundle`), the sealed access needs Symfony KeyManagement
(`symfony/key-management`), and the pages in French the translator (`symfony/translation`).

## The tables

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the access needs of `ann` never replace those of `Ann`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_accessibility_info` | `info_key` |
| `phil_accessibility_info_access_need` | `info_key`, `participant` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.2

Until 0.3, the tables that `doctrine:migrations:diff` created on MySQL and MariaDB kept the default collation of the
connection: the keys folded case and accents. `doctrine:migrations:diff` now writes the migration that brings the
columns above to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8.
MySQL rewrites the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On
PostgreSQL and SQLite the diff has nothing to write.

Without the ORM, bring each table to its new columns in a migration of the application:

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

**What the collation had already confused stays to be repaired.** When `ann` declared access needs after `Ann` for the
same venue or event, they replaced those of `Ann`, which are lost, and stayed on the row of `Ann`. Sealed for `ann`,
they do not open there: `AccessNeedsVault::everythingOf('Ann')` gives null for that venue or event, and `all()` throws
`UnreadableAccessNeeds`. After the migration, call `everythingOf()` for each participant; where it gives null while the
key of the sealing is still there, call `withdraw()`, then ask that participant, and those whose identifier differs by
case or accents only, to declare their needs again. A withdrawal or an erasure may also have removed the needs of the
other: ask them as well.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the participants with their length, so that `ann`
followed by a space never reads, replaces nor removes the needs of `ann`; the table holds one of the two, and declaring
for the second throws `InvalidAccessNeeds`. If the table already holds both, the migration stops on `Duplicate entry`
without losing a row; find them before it, withdraw the needs of the one with the spaces, then run it again:

```sql
SELECT info_key, RTRIM(participant) FROM phil_accessibility_info_access_need
GROUP BY info_key, BINARY RTRIM(participant), RTRIM(participant) HAVING COUNT(*) > 1;
```
