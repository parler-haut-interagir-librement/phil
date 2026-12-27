# Storage

`Dbal\DbalExpiryStore` keeps one row per content and language in the table `phil_content_expiry`; the name is its second
argument. A Doctrine Migrations migration adds it:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;

public function up(Schema $schema): void
{
    foreach ($this->platform->getAlterSchemaSQL($this->connection->createSchemaManager()->createComparator()->compareSchemas($schema, new DbalExpiryStore($this->connection)->configureSchema($schema))) as $sql) {
        $this->addSql($sql);
    }
}
```

| Columns | Hold |
|---|---|
| `kind`, `content_id`, `locale` | The content and its language: the primary key |
| `revision` | Moves at each write: a request that read an older one is refused |
| `tracked_at` | Since when the content is followed; empty before its first publication |
| `reviewer`, `review_every_days` | Who answers for it, and a delay of its own |
| `verified_at`, `verified_by`, `verified_version` | The last verification |
| `remind_at`, `next_review_at`, `reminded` | Its end, and the last reminder sent |
| `visible_from`, `expires_at` | The end of the embargo, and the expiry date |
| `expiry_action`, `expiry_target`, `expired_at` | The action, what it needs, and when it was applied |
| `closed_at`, `closure` | When and why nothing more is planned |

Instants are in UTC. `Store\InMemoryExpiryStore` keeps the records for the time of a process.
