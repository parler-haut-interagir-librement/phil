<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The tables of the bundle. An address may be 2048 characters long, which not every database indexes: each is searched
 * by its SHA-256, in a column of its own. On MySQL and MariaDB those columns take the `utf8mb4_bin` collation, so that
 * they compare byte by byte as PostgreSQL and SQLite compare them.
 */
final class FederationTables
{
    public const string FOLLOWERS = 'phil_activitypub_followers';

    public const string FOLLOW_REQUESTS = 'phil_activitypub_follow_requests';

    public const string FOLLOWING = 'phil_activitypub_following';

    public const string OBJECTS = 'phil_activitypub_objects';

    public const string SERVER_FAILURES = 'phil_activitypub_server_failures';

    public const string KEYS = 'phil_activitypub_keys';

    public const string SIGNATURE_VERSIONS = 'phil_activitypub_signature_versions';

    public const string SEEN_SIGNATURES = 'phil_activitypub_seen_signatures';

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $tables = [
            self::FOLLOWERS => self::table(self::FOLLOWERS, [
                self::hash('actor_hash', $binary),
                self::hash('follower_hash', $binary),
                self::text('actor'),
                self::text('follower'),
                self::text('inbox'),
                self::text('shared_inbox', false),
            ], ['actor_hash', 'follower_hash'], ['idx_phil_activitypub_follower' => ['follower_hash']]),
            self::FOLLOW_REQUESTS => self::table(self::FOLLOW_REQUESTS, [
                self::hash('actor_hash', $binary),
                self::hash('follower_hash', $binary),
                self::text('actor'),
                self::text('follower'),
                self::text('inbox'),
                self::text('shared_inbox', false),
                self::text('follow_id'),
                self::moment('asked_at'),
            ], ['actor_hash', 'follower_hash'], [
                'idx_phil_activitypub_requester' => ['follower_hash'],
                'idx_phil_activitypub_asked' => ['actor_hash', 'asked_at'],
            ]),
            self::FOLLOWING => self::table(self::FOLLOWING, [
                self::hash('actor_hash', $binary),
                self::hash('remote_hash', $binary),
                self::hash('follow_hash', $binary),
                self::text('actor'),
                self::text('remote'),
                self::text('inbox'),
                self::text('follow_id'),
                self::number('accepted'),
            ], ['actor_hash', 'remote_hash'], [
                'idx_phil_activitypub_remote' => ['remote_hash'],
                'idx_phil_activitypub_follow' => ['follow_hash'],
            ]),
            self::OBJECTS => self::table(self::OBJECTS, [
                self::hash('id_hash', $binary),
                self::hash('actor_hash', $binary),
                self::text('object_id'),
                self::text('actor'),
                self::text('document'),
                self::number('listed'),
                self::number('is_public'),
                self::moment('published_at'),
                self::moment('deleted_at', false),
            ], ['id_hash'], ['idx_phil_activitypub_listed' => ['actor_hash', 'listed', 'published_at']]),
            self::SERVER_FAILURES => self::table(self::SERVER_FAILURES, [
                self::hash('host_hash', $binary),
                self::text('host'),
                self::moment('since'),
                self::moment('last_try'),
            ], ['host_hash']),
            self::SIGNATURE_VERSIONS => self::table(self::SIGNATURE_VERSIONS, [
                self::hash('host_hash', $binary),
                self::text('host'),
                self::text('version'),
            ], ['host_hash']),
            self::SEEN_SIGNATURES => self::table(self::SEEN_SIGNATURES, [
                self::hash('signature_hash', $binary),
                self::moment('valid_until'),
            ], ['signature_hash'], ['idx_phil_activitypub_valid' => ['valid_until']]),
            self::KEYS => self::table(self::KEYS, [
                self::hash('actor_hash', $binary),
                self::number('key_number'),
                self::text('actor'),
                self::text('public_pem'),
                self::text('sealed_private_pem'),
            ], ['actor_hash', 'key_number']),
        ];

        foreach ($tables as $name => $table) {
            if (!$schema->hasTable($name)) {
                $schema = $schema->edit()->addTable($table)->create();
            }
        }

        return $schema;
    }

    public static function hashOf(string $value): string
    {
        return hash('sha256', $value);
    }

    /**
     * @param non-empty-string                                          $name
     * @param non-empty-list<Column>                                    $columns
     * @param non-empty-list<non-empty-string>                          $key
     * @param array<non-empty-string, non-empty-list<non-empty-string>> $indexes
     */
    private static function table(string $name, array $columns, array $key, array $indexes = []): Table
    {
        $editor = Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$key)->create());

        foreach ($indexes as $index => $names) {
            $editor->addIndex(Index::editor()->setUnquotedName($index)->setUnquotedColumnNames(...$names)->create());
        }

        return $editor->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function hash(string $name, bool $binary): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(64);

        if ($binary) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function text(string $name, bool $notNull = true): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull($notNull)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function number(string $name): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function moment(string $name, bool $notNull = true): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull($notNull)->create();
    }
}
