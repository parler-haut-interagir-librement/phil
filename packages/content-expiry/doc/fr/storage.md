<!-- phil-dev source-sha256=d464cff459ca6ba7d485e392c7f5028bbec10d664b957f2ca9bda5d2bcf1dabe -->
# Stockage

`Dbal\DbalExpiryStore` garde une ligne par contenu et par langue dans la table `phil_content_expiry` ; ce nom est son
deuxième argument. Une migration de Doctrine Migrations l'ajoute :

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

| Colonnes | Contiennent |
|---|---|
| `kind`, `content_id`, `locale` | Le contenu et sa langue : la clé primaire |
| `revision` | Change à chaque écriture : une requête qui en a lu une plus ancienne est refusée |
| `tracked_at` | Depuis quand le contenu est suivi ; vide avant sa première publication |
| `reviewer`, `review_every_days` | Qui en répond, et un délai qui lui est propre |
| `verified_at`, `verified_by`, `verified_version` | La dernière vérification |
| `remind_at`, `next_review_at`, `reminded` | Sa fin, et le dernier rappel envoyé |
| `visible_from`, `expires_at` | La fin de l'embargo, et la date d'expiration |
| `expiry_action`, `expiry_target`, `expired_at` | L'action, ce qu'elle demande, et quand elle a été appliquée |
| `blocked_reason` | Pourquoi le dernier essai de l'action a échoué |
| `closed_at`, `closure` | Quand et pourquoi plus rien n'est planifié |

Sur MySQL et MariaDB, les textes sont en `utf8mb4_bin` : deux identifiants qui diffèrent par une majuscule ou un accent
sont deux identifiants.

Les instants sont en UTC. `Store\InMemoryExpiryStore` garde les fiches le temps d'un processus.
