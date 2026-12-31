# Installation

## Requirements

PHP 8.5 or later with `ext-sodium` and `ext-mbstring`, Symfony 8.2.2 or later with its KeyManagement component, and
Doctrine DBAL 4 with DoctrineBundle; and the blocks between members: phil/user-blocks-bundle, which keeps them in
tables of its own, or [another service](configuration.md#user_blocks). For the pages: Twig, Symfony UX Twig Component,
Routing, Symfony Security's CSRF protection, and the recipes `Button`, `Badge` and `Textarea` of the kit. Optional: the Doctrine ORM, for the tables
added to the schema it generates; the console, for the rotation command; Symfony Security, for the current participant;
`phil/notifications-bundle`, MercureBundle and `phil/privacy-bundle`.

## Enabling the bundle

```sh
composer require phil/conversation-bundle phil/user-blocks-bundle
```

```php
// config/bundles.php
return [
    // …
    Symfony\Component\KeyManagement\KeyManagementBundle::class => ['all' => true],
    Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
    Phil\ConversationBundle\PhilConversationBundle::class => ['all' => true],
];
```

## The recipe

The Flex recipe of the bundle registers it in `config/bundles.php`, writes `config/packages/phil_conversation.yaml`,
which names the master key `%env(PHIL_CONVERSATION_KEY)%`, adds `PHIL_CONVERSATION_KEY=conversations` to `.env`, and
imports the pages under `/messages` in `config/routes/phil_conversation.yaml`. The key management service must then
hold a master key of that name, as below. The recipe lives in the recipes repository of PHIL, read once the application
lists that repository in `extra.symfony.endpoint`; without it, register the bundle and write the configuration by hand.

## The key management service

The conversations are never kept in the clear: `phil_conversation.encryption.key` is required, and names a master key
of a client of the KeyManagement component. A local client holds its keys itself, from the environment:

```yaml
# config/packages/key_management.yaml
key_management:
    clients:
        local: 'sodium://?keys[conversations]=%env(CONVERSATIONS_MASTER_KEY)%'
```

```sh
# 32 random bytes in base64url, kept in the secrets of the application, never in the repository
php -r 'echo rtrim(strtr(base64_encode(random_bytes(32)), "+/", "-_"), "="), PHP_EOL;'
```

A client of a cloud key management service names its key there instead; see the component's documentation. The bundle
uses the component's default client, or the one `phil_conversation.encryption.kms` names. When that client is not
defined, the container stops and says what to change. See [Encryption at rest](encryption.md).

## The tables

The bundle keeps four tables through DBAL, on the connection `phil_conversation.connection` names. With the Doctrine
ORM, they are added to the schema it generates for that connection, so that the application's migrations create them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, `ConversationTables::configure()` adds them to a `Schema`, from which a migration or a script writes the
SQL:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;

$platform = $connection->getDatabasePlatform();

foreach (ConversationTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
    $connection->executeStatement($sql);
}
```

| Table | Holds |
|---|---|
| `phil_conversation` | A conversation: its UUID, its kind, its sealed subject and the name of its master key, when it started, the moment and sequence of its last message, and, for a direct conversation, the hash of its two participants, unique |
| `phil_conversation_participant` | A participant of a conversation: their identifier, when they joined, the sequence of the last message they read, whether they muted it, when they left it |
| `phil_conversation_message` | A message: its sequence, its UUID, its conversation, its author, its sealed body and the name of its master key, when it was sent |
| `phil_conversation_reception` | Whom a participant lets start a conversation with them, when it is not everyone |

Moments are kept in UTC. The bundle runs on MySQL 8.4, PostgreSQL 17 and SQLite.

Participants compare byte by byte: `Ada` and `ada` are two. On MySQL and MariaDB, whose default collations ignore case
and accents, their columns take `utf8mb4_bin`, from the platform given to `configure()`.

### Upgrading from 0.2

The blocks between members are required. Install phil/user-blocks-bundle, or alias
[`ParticipantInteractions` and `BlockList`](extension-points.md#participantinteractions-and-blocklist) to the service of
your own blocks; the container stops and says so until then. `Reception` takes the `ParticipantInteractions` as its
second argument, without a default, and the contacts after it.

#### Copying the blocks before their table goes

**The migration drops `phil_conversation_block`, and the blocks between members with it: nothing brings them back but a
backup.** Whoever was blocked could then write again to the member who blocked them. Back up the database, then keep
this order:

1. Install phil/user-blocks-bundle, upgrade this bundle and run `doctrine:migrations:diff`. Do not run the migration
   yet: it creates `phil_user_blocks_restriction` and drops `phil_conversation_block` with nothing in between.
2. In its `up()`, put the two queries of your database after `CREATE TABLE phil_user_blocks_restriction` and right
   before `DROP TABLE phil_conversation_block`, each in its own `$this->addSql()`. If an earlier migration created the
   first table, only the second line counts.
3. Run `doctrine:migrations:migrate`.

The first query turns a mute, an ignore or a block with an end that a member already holds on the same person into a
block for good, as the old one was; the second copies the others. The table did not keep when a block was taken: they
are dated from the copy.

```sql
-- MySQL and MariaDB
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND CONCAT('member:', b.blocked) = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, CONCAT('member:', b.blocked), 'block', UTC_TIMESTAMP(), NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = CONCAT('member:', b.blocked)
);
```

```sql
-- PostgreSQL
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND 'member:' || b.blocked = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP AT TIME ZONE 'UTC', NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
);
```

```sql
-- SQLite
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND 'member:' || b.blocked = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP, NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
);
```

The queries name the default tables, on one connection: change `phil_user_blocks_` if you set `table_prefix`. With the
two bundles on two connections, or your own blocks behind `ParticipantInteractions`, copy each pair `participant`,
`blocked` with your code, and drop the table only in a later migration.

#### The collation of the participants

On MySQL and MariaDB, run `doctrine:migrations:diff`, or change the three columns yourself:

```sql
ALTER TABLE phil_conversation_participant
    MODIFY participant VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE phil_conversation_message
    MODIFY author VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
ALTER TABLE phil_conversation_reception
    MODIFY participant VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
```

Until then, `Conversations` gives a participant nothing of another spelling, but erasing `Ada` still erases the messages
and the participations of `ada`: migrate before the next erasure.

#### The subjects of the people already erased

An erasure of an earlier version left the subject the person had written. This query, the same on MySQL, MariaDB,
PostgreSQL and SQLite, wipes the subject of each conversation whose first message has no author any more; add it to the
migration:

```sql
UPDATE phil_conversation SET subject = NULL, subject_key = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_message m
    WHERE m.conversation_id = phil_conversation.id AND m.author IS NULL
        AND NOT EXISTS (
            SELECT 1 FROM phil_conversation_message e
            WHERE e.conversation_id = m.conversation_id AND e.seq < m.seq
        )
);
```

## The routes

```yaml
# config/routes/phil_conversation.yaml
phil_conversation:
    resource: '@PhilConversationBundle/config/routes.php'
    prefix: /messages
```

Put the prefix behind the application's firewall: without a signed-in participant, the pages are denied.

## The recipes of the kit

The pages draw their buttons, counts and text areas with the recipes `Button`, `Badge` and `Textarea` of the kit,
installed by the Symfony UX Toolkit and used as they are:

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in button badge textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

The bundle reads the components subdirectory of the Toolkit's configuration; `phil_conversation.kit_subdirectory`
names another.

## The assets

With AssetMapper and the Stimulus bundle, the controller that loads the new messages of an open conversation is served
without a build step under `@phil/conversation-bundle`. It is used only when [the real time](integrations.md#real-time)
is enabled.
