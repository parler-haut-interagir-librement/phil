<?php

declare(strict_types=1);

namespace Phil\BackupBundle;

use Override;
use Phil\Backup\Backups;
use Phil\Backup\Database\DatabaseClient;
use Phil\Backup\Encryption\BackupCipher;
use Phil\Backup\Encryption\BackupKey;
use Phil\Backup\Exception\InvalidBackupValue;
use Phil\Backup\Media\MediaArchive;
use Phil\Backup\Restore\RestoreGuard;
use Phil\Backup\Rotation\RotationPolicy;
use Phil\Backup\Storage\BackupDirectory;
use Phil\BackupBundle\Infrastructure\Console\CreateBackupCommand;
use Phil\BackupBundle\Infrastructure\Console\MonitorBackupCommand;
use Phil\BackupBundle\Infrastructure\Console\RestoreBackupCommand;
use Phil\BackupBundle\Infrastructure\Console\VerifyBackupCommand;
use Phil\BackupBundle\Infrastructure\Doctrine\DatabaseClients;
use Phil\BackupBundle\Infrastructure\Lock\BackupLock;
use Phil\BackupBundle\Infrastructure\Process\ProcessCommandRunner;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

/**
 * Backups of the application's database and media files, from its configuration:
 *
 * ```yaml
 * phil_backup:
 *     key: '%env(PHIL_BACKUP_KEY)%'
 *     media: { uploads: '%kernel.project_dir%/public/uploads' }
 *     rotation: { last: 3, daily: 7, weekly: 4, monthly: 12 }
 * ```
 *
 * A key is required unless `allow_unencrypted: true` says the backups may be written in clear. With a key, a backup
 * in clear is refused when restored or tested, unless `allow_unencrypted: true` accepts those written before the key.
 *
 * It registers `Backups` over the client of the Doctrine DBAL connection, the backup directory, the cipher, the media
 * archive and the rotation, the `RestoreGuard`, the `BackupLock` the commands that write or read sets hold, and the
 * commands `phil:backup:create`, `phil:backup:restore`, `phil:backup:verify` and `phil:backup:monitor`.
 */
final class PhilBackupBundle extends AbstractBundle
{
    public const string DATABASE_CLIENT = 'phil_backup.database_client';

    public const string LOCK_FACTORY = 'phil_backup.lock_factory';

    #[Override]
    protected string $extensionAlias = 'phil_backup';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('connection')
                    ->info('Service id of the Doctrine DBAL connection that is backed up and restored.')
                    ->defaultValue('database_connection')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('directory')
                    ->info('Where backups are written and found.')
                    ->defaultValue('%kernel.project_dir%/var/backup')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('binaries')
                    ->info('Paths of client tools that are not on the PATH, by tool name, such as { pg_dump: /usr/lib/postgresql/17/bin/pg_dump }.')
                    ->useAttributeAsKey('tool')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->floatNode('timeout')
                    ->info('Seconds a client tool may run before it is stopped and the backup fails; null or 0, no limit.')
                    ->defaultNull()
                    ->min(0)
                ->end()
                ->floatNode('warn_after')
                    ->info('Seconds after which a client tool still running is logged as a warning and announced by a BackupToolRunningLong event, once; null or 0, never.')
                    ->defaultValue(3600.0)
                    ->treatNullLike(0.0)
                    ->min(0)
                ->end()
                ->floatNode('grace_period')
                    ->info('Seconds a client tool past its timeout is given to stop after SIGTERM before it is sent SIGKILL.')
                    ->defaultValue(10.0)
                    ->min(0)
                ->end()
                ->scalarNode('key')
                    ->info('The backup key, 32 random bytes in base64, such as "%env(PHIL_BACKUP_KEY)%"; null is refused unless allow_unencrypted is true.')
                    ->defaultNull()
                ->end()
                ->booleanNode('allow_unencrypted')
                    ->info("Whether backups may be written in clear when no key is given, and, with a key, whether the backups in clear written before it may still be restored and tested; a backup holds every person's data.")
                    ->defaultFalse()
                ->end()
                ->arrayNode('media')
                    ->info('Media directories to back up beside the database, each by a name of letters, digits, "-" and "_", such as { uploads: "%kernel.project_dir%/public/uploads" }.')
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([])
                ->end()
                ->integerNode('max_media_entries')
                    ->info('The most files and directories a media archive holds: each costs memory to verify, and an archive over it is neither written, verified nor restored.')
                    ->min(1)
                    ->defaultValue(1_000_000)
                ->end()
                ->booleanNode('require_media_manifest')
                    ->info('Whether phil:backup:restore and phil:backup:verify refuse a media archive written before manifests, by phil/backup 0.1: without one, a file replaced or removed since cannot be told.')
                    ->defaultFalse()
                ->end()
                ->booleanNode('require_set_manifest')
                    ->info('Whether phil:backup:restore and phil:backup:verify refuse an encrypted backup without the manifest of its set, written before phil/backup 0.3: nothing then tells a file of another set renamed beside it.')
                    ->defaultTrue()
                ->end()
                ->arrayNode('rotation')
                    ->info('How many backups to keep by each rule, after each phil:backup:create; all zero, every backup is kept.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('last')->info('The most recent backups.')->defaultValue(0)->min(0)->end()
                        ->integerNode('daily')->info('The most recent backup of each of the latest days.')->defaultValue(0)->min(0)->end()
                        ->integerNode('weekly')->info('The most recent backup of each of the latest ISO weeks.')->defaultValue(0)->min(0)->end()
                        ->integerNode('monthly')->info('The most recent backup of each of the latest months.')->defaultValue(0)->min(0)->end()
                    ->end()
                ->end()
                ->arrayNode('restore')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('production_environments')
                            ->info('Kernel environments in which a restore needs PHIL_BACKUP_ALLOW_PRODUCTION_RESTORE set to the name of the database.')
                            ->scalarPrototype()->end()
                            ->defaultValue(['prod'])
                        ->end()
                        ->integerNode('keep_before_restore')
                            ->info('How many of the backups taken before a restore, labelled before-restore, are kept once a restore succeeds.')
                            ->defaultValue(3)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('lock')
                    ->info('The exclusive lock that phil:backup:create, phil:backup:restore and phil:backup:verify hold, so that a rotation never removes a set another command is writing or testing.')
                    ->addDefaultsIfNotSet()
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('factory')
                            ->info('Service id of the Symfony Lock factory, such as "lock.factory" for a store shared by several machines; null, a flock store in the system temporary directory, for the commands of one machine.')
                            ->defaultNull()
                        ->end()
                        ->floatNode('ttl')
                            ->info('Seconds the lock lives at most in a store whose locks expire: longer than the longest backup, restore or test. The flock store ignores it.')
                            ->defaultValue(86400.0)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('monitor')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_age_hours')
                            ->info('Hours the most recent backup without a label may be old before phil:backup:monitor fails.')
                            ->defaultValue(MonitorBackupCommand::DEFAULT_MAX_AGE_HOURS)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('verify')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('database')
                            ->info('The scratch database, on the same server, into which phil:backup:verify restores a MySQL, MariaDB or PostgreSQL backup; null, it is not restored.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => null === $config['key'] && true !== $config['allow_unencrypted'])
                ->thenInvalid('Backups are encrypted: give phil_backup.key, or set phil_backup.allow_unencrypted to true to write them in clear.')
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{connection: string, directory: string, binaries: array<string, string>, timeout: ?float, warn_after: float, grace_period: float, key: ?string, allow_unencrypted: bool, media: array<string, string>, require_media_manifest: bool, max_media_entries: int, require_set_manifest: bool, rotation: array{last: int, daily: int, weekly: int, monthly: int}, restore: array{production_environments: list<string>, keep_before_restore: int}, lock: array{enabled: bool, factory: ?string, ttl: float}, monitor: array{max_age_hours: int}, verify: array{database: ?string}} $config */
        $rotation = $config['rotation'];

        // Built once here so that a bad media name fails the container build rather than the first backup.
        try {
            new MediaArchive($config['media']);
        } catch (InvalidBackupValue $invalidBackupValue) {
            throw new InvalidConfigurationException('phil_backup.media: '.$invalidBackupValue->getMessage(), 0, $invalidBackupValue);
        }

        $services = $container->services();
        $services->set(ProcessCommandRunner::class)
            ->args([$config['binaries'], $config['timeout'], $config['warn_after'], $config['grace_period'], new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->tag('monolog.logger', ['channel' => 'backup']);
        $services->set(self::DATABASE_CLIENT, DatabaseClient::class)
            ->factory(DatabaseClients::forConnection(...))
            ->args([new Reference($config['connection']), new Reference(ProcessCommandRunner::class)]);
        $services->set(BackupDirectory::class)->args([$config['directory']]);
        $services->set(MediaArchive::class)->args([$config['media'], $config['require_media_manifest'], $config['max_media_entries']]);
        $services->set(RestoreGuard::class)->args(['%kernel.environment%', $config['restore']['production_environments']]);

        $cipher = null;

        if (null !== $config['key']) {
            $services->set(BackupKey::class)->factory([BackupKey::class, 'fromBase64'])->args([$config['key']]);
            $services->set(BackupCipher::class)->args([new Reference(BackupKey::class)]);
            $cipher = new Reference(BackupCipher::class);
        }

        $policy = null;

        if (0 !== array_sum($rotation)) {
            $services->set(RotationPolicy::class)->args([$rotation['last'], $rotation['daily'], $rotation['weekly'], $rotation['monthly']]);
            $policy = new Reference(RotationPolicy::class);
        }

        $services->set(Backups::class)
            ->args([new Reference(self::DATABASE_CLIENT), new Reference(BackupDirectory::class), $cipher, new Reference(MediaArchive::class), $policy, $config['allow_unencrypted'], $config['require_set_manifest']])
            ->public();

        $lock = null;

        if ($config['lock']['enabled']) {
            $factory = $config['lock']['factory'];

            if (null === $factory) {
                $services->set(self::LOCK_FACTORY, LockFactory::class)->args([new Definition(FlockStore::class)]);
                $factory = self::LOCK_FACTORY;
            }

            $services->set(BackupLock::class)->args([new Reference($factory), $config['directory'], $config['lock']['ttl']]);
            $lock = new Reference(BackupLock::class);
        }

        $services->set(CreateBackupCommand::class)->args([new Reference(Backups::class), $lock, new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE)])->tag('console.command');
        $services->set(RestoreBackupCommand::class)->args([new Reference(Backups::class), new Reference(RestoreGuard::class), $config['restore']['keep_before_restore'], $lock, new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE)])->tag('console.command');
        $services->set(VerifyBackupCommand::class)->args([new Reference(Backups::class), $config['verify']['database'], $lock])->tag('console.command');
        $services->set(MonitorBackupCommand::class)->args([new Reference(Backups::class), $config['monitor']['max_age_hours'], new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE)])->tag('console.command');
    }
}
