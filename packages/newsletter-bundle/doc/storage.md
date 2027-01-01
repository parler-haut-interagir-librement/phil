# Storage

The bundle keeps its data in tables of a Doctrine DBAL connection, on PostgreSQL, MySQL, MariaDB or SQLite. Instants
are Unix timestamps.

| Table | Holds |
|---|---|
| `phil_newsletter_list` | The lists, by site and key |
| `phil_newsletter_subscriber` | The subscribers: address, external id, state, dates, soft bounces, last action and the message that asked them to stay |
| `phil_newsletter_membership` | Each subscriber's place on each list |
| `phil_newsletter_campaign` | The campaigns, with their author and approval |
| `phil_newsletter_campaign_editor` | Who edited each campaign: one row per campaign and user identifier |
| `phil_newsletter_link` | The links each campaign tracks, by index |
| `phil_newsletter_delivery` | One row per message to one subscriber, with the send run that queued it |
| `phil_newsletter_template` | The templates of administrators and members; a shared one has an empty site |
| `phil_newsletter_click` | The clicks of each link, in a total |
| `phil_newsletter_recipient_click` | The clicks per recipient, for the campaigns that chose them |
| `phil_newsletter_unsubscribe_reason` | The reasons to leave, a total per site, list, reason and day |
| `phil_newsletter_suppression` | The suppressed addresses, as keyed hashes |
| `phil_newsletter_send_run` | One row per attempt at sending a campaign: its sender profile, its layout, its state, its counts and its dates |
| `phil_newsletter_soft_bounce` | The soft bounces already counted: the subscriber, and a hash of the message each is about |
| `phil_newsletter_consent` | The proof of the consents: one row per change, the address as a keyed hash |

```php
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;

$schema = NewsletterSchema::configure($schema);
```

`configure()` adds the tables a schema lacks, and the columns and indexes its tables of the newsletter lack. With
DoctrineBundle and the ORM, `NewsletterSchemaListener` adds them to the schema the ORM generates for the bundle's
connection, and `doctrine:migrations:diff` writes the migration. Without the ORM, a migration compares the schema
introspected with the same schema configured:

```php
$manager = $connection->createSchemaManager();
$manager->migrateSchema(NewsletterSchema::configure($manager->introspectSchema(), $connection->getDatabasePlatform()));
```

A column that a version adds to an existing table accepts a null, so that it is added to a table that holds rows.

## Collation of the keys

**Keys compare byte by byte**, as PHP compares them. An address is case-insensitive by its key: `Subscriber::keyOf()`
trims and lowercases it before it is stored or looked up, so that `Ann@Example.com` and `ann@example.com` are one
subscriber. Accents are another matter: `muller@example.com` and `müller@example.com` are two mailboxes, and a
collation that folds accents would make them one. The sites, keys and identifiers are compared as they are written:
the site `Acme` is not `acme`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_newsletter_list` | `id`, `site`, `list_key` |
| `phil_newsletter_subscriber` | `id`, `site`, `email_key`, `external_id` |
| `phil_newsletter_membership` | `subscriber_id`, `list_id`, `pending_external_id` |
| `phil_newsletter_campaign` | `id`, `site`, `list_id` |
| `phil_newsletter_campaign_editor` | `campaign_id`, `editor` |
| `phil_newsletter_link` | `campaign_id`, `url_hash` |
| `phil_newsletter_delivery` | `id`, `subscriber_id`, `campaign_id`, `run_id` |
| `phil_newsletter_template` | `site`, `template_key` |
| `phil_newsletter_click` | `campaign_id` |
| `phil_newsletter_recipient_click` | `subscriber_id`, `campaign_id` |
| `phil_newsletter_unsubscribe_reason` | `site`, `list_id` |
| `phil_newsletter_suppression` | `site`, `email_hash` |
| `phil_newsletter_send_run` | `id`, `campaign_id` |
| `phil_newsletter_soft_bounce` | `subscriber_id`, `notice_hash` |
| `phil_newsletter_consent` | `id`, `site`, `email_hash`, `list_id` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation, given the
connection's platform: the default collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL's
default collations are deterministic, equal only when the bytes are, and SQLite compares bytes: their columns keep the
default.

### Upgrading from 0.10

The tables `phil_newsletter_membership`, `phil_newsletter_delivery` and `phil_newsletter_recipient_click` gain an index
each, by which what expires is found. `phil_newsletter_delivery` also gains the column `claimed_at`, when a worker took
the message, and the index `phil_newsletter_delivery_i4` (`status`, `claimed_at`). `phil_newsletter_consent` gains
`list_name`, the name of the list at the time of each proof, null for the proofs already there.
`phil_newsletter_subscriber` gains `acted_at`, when the person last did something themselves, null for those already
there, `stay_asked_at`, and the index `phil_newsletter_subscriber_i1` (`stay_asked_at`).
`doctrine:migrations:diff` writes the migration; no row changes. **Migrate before the new version runs**, on the web
servers as in the workers: both read and write the new columns. A delivery left `sending` by an older worker is closed a day after it was created. On a
large table of PostgreSQL, `CREATE INDEX` holds the writes: choose a quiet moment, or write it with `CONCURRENTLY`,
outside a transaction.

**The first purge deletes every subscription asked for more than 30 days ago and never confirmed, and
the messages and clicks of each person older than 13 months.** To keep them, set `confirmation.expire_after: null` and
`retention.recipients: null` before you update.

### Upgrading from 0.9

Until 0.10, the tables that `doctrine:migrations:diff` created on MySQL and MariaDB kept the default collation of the
connection, since the schema listener did not give the platform: the keys folded case and accents.
`doctrine:migrations:diff` now writes the migration that brings the columns above to `utf8mb4_bin`; run it with
`doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8. MySQL rewrites the tables and holds the
writes meanwhile: choose a quiet moment for large ones. Values only become more distinct: every row is kept. On
PostgreSQL and SQLite the diff has nothing to write for the collation.

Without the ORM, bring each table to its new columns in a migration of the application:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;

$manager = $connection->createSchemaManager();
$tables = NewsletterSchema::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**What the collation had already confused stays to be repaired.** Someone who subscribed as `muller@example.com` after
`müller@example.com` was taken for that subscriber: nothing was written for their address, no error was raised, and
nothing in the tables tells it. Look for them in the forms or the logs of the application, and ask them to subscribe
again. An account whose identifier differed from another's by case or accents only may have been linked to the other's
subscription: check the `external_id` of those accounts. Under `approval.four_eyes`, the second of two such editors was
not kept, and could approve the campaign they had edited: look again at the campaigns approved before the migration.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the external ids with their length, and counts two
editors that differ by these spaces only as one. If a campaign holds both, the migration stops on `Duplicate entry`
without losing a row of the table; find them before it, delete the one with the spaces, then run it again:

```sql
SELECT campaign_id, RTRIM(editor) FROM phil_newsletter_campaign_editor
GROUP BY campaign_id, BINARY RTRIM(editor), RTRIM(editor) HAVING COUNT(*) > 1;
```

### Upgrading from 0.8

Version 0.9 adds the tables `phil_newsletter_consent`, `phil_newsletter_soft_bounce` and
`phil_newsletter_campaign_editor`, empty, and the columns `sender_profile`, `layout` and `asked_at` of
`phil_newsletter_send_run`, `approved_layout` of `phil_newsletter_campaign` and `pending_external_id` of
`phil_newsletter_membership`, which accept a null. With the ORM, `doctrine:migrations:diff` writes
the migration; without it, `migrateSchema()` above does.

The runs already there keep no profile: they count under the one their campaign or their list names today, as before.
To give them theirs, run this after the migration and **before a list or a campaign changes of profile**:

```sql
UPDATE phil_newsletter_send_run SET sender_profile = (
    SELECT COALESCE(c.sender_profile, l.sender_profile)
    FROM phil_newsletter_campaign c LEFT JOIN phil_newsletter_list l ON l.id = c.list_id
    WHERE c.id = phil_newsletter_send_run.campaign_id
) WHERE sender_profile IS NULL;
```

### Upgrading from 0.2

Version 0.3 adds the table `phil_newsletter_send_run`, the columns `author`, `approved_by` and `approved_at` of
`phil_newsletter_campaign`, and the column `run_id` of `phil_newsletter_delivery` with the index
`phil_newsletter_delivery_i2` (`run_id`, `status`, `id`). Each new column accepts a null: the rows already there keep
theirs, as campaigns of no author nor approval and deliveries of no send run. With the ORM, `doctrine:migrations:diff`
writes the migration; without it, `migrateSchema()` above does, on MySQL, MariaDB, PostgreSQL and SQLite alike. Both
are tested on MySQL 8.4 and PostgreSQL 17 from the tables of 0.2 holding rows.

A campaign of 0.2 that is a draft or scheduled awaits its approval under `approval.required`, on by default: approve
it, or set `approval.required: false` to send without one. See [Upgrading to 0.3](campaigns.md#upgrading-to-03).

### Upgrading from 0.1

The tables of a 0.1 install on MySQL or MariaDB kept the connection's collation, and no version before 0.10 wrote the
migration that changes it: see [Upgrading from 0.9](#upgrading-from-09).

A delivery and a send run are each created by an insert that leaves a row of the same id alone — `ON CONFLICT DO
NOTHING` on PostgreSQL, `INSERT IGNORE` on MySQL and MariaDB, `INSERT OR IGNORE` on SQLite —, so that one campaign
queues one message per subscriber and keeps one run of each number. A count of a send run is one `UPDATE` that adds to
its column, and its state changes by an `UPDATE` that names the state it changes from. A count of clicks or reasons is
an insert of a zero row unless it is there, then one `UPDATE` that adds one, so that no click is lost to another at the
same moment.

The tables hold no IP address and no user agent; the reasons to leave and the clicks in a total name nobody. The
author, the editors and the approver of a campaign are user identifiers of the team, not of subscribers.
