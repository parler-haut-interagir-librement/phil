<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle;

use DateInterval;
use DateMalformedIntervalStringException;
use Override;
use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotationBundle\Application\AdvanceSecrets;
use Phil\SecretsRotationBundle\Application\KeyRings;
use Phil\SecretsRotationBundle\Application\SecretsAdvancer;
use Phil\SecretsRotationBundle\Infrastructure\Console\AdvanceCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\CompromiseCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\RotateCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\StatusCommand;
use Phil\SecretsRotationBundle\Infrastructure\DependencyInjection\InventoryFactory;
use Phil\SecretsRotationBundle\Infrastructure\Scheduler\SecretsRotationSchedule;
use Phil\SecretsRotationBundle\Infrastructure\Store\KeyRingDirectory;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The secrets of a Symfony application rotated by `phil/secrets-rotation`: the inventory declared under `secrets`, the
 * key rings kept as files of `directory` or in a store of the application's own, `KeyRings` for the services that sign
 * with them, the commands `phil:secrets-rotation:advance`, `rotate`, `compromise` and `status`, and, with
 * `symfony/scheduler`, the daily schedule `phil_secrets_rotation` that advances every secret.
 *
 * No key material reaches the configuration, the container or the logs: the rings are read from the store when used.
 */
final class PhilSecretsRotationBundle extends AbstractBundle
{
    /**
     * The configuration of symfony/scheduler, also given under `framework.scheduler`.
     */
    private const string SCHEDULER_EXTENSION = 'scheduler';

    private const array RETIREMENTS = ['immediately', 'after', 'after_rewrap', 'forever'];

    #[Override]
    protected string $extensionAlias = 'phil_secrets_rotation';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $secret = $definition->rootNode()
            ->children()
                ->scalarNode('directory')
                    ->info('The directory of the key rings, one file per secret readable by its owner only, created on first use; keep it out of the web root and out of backups others read.')
                    ->defaultValue('%kernel.project_dir%/var/secrets-rotation')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('store')
                    ->info('The id of a service of the application, a KeyRingStoreInterface, that keeps the rings in place of directory; null keeps them in files.')
                    ->defaultNull()
                ->end()
                ->booleanNode('schedule')
                    ->info('Whether the daily schedule phil_secrets_rotation advances every secret, when symfony/scheduler is installed.')
                    ->defaultTrue()
                ->end()
                ->arrayNode('secrets')
                    ->info('The secrets of the application, by name: 1 to 64 lower-case letters, digits, dots, dashes and underscores.')
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->validate()
                        ->ifTrue(static fn (array $secrets): bool => [] !== array_filter(array_keys($secrets), static fn (int|string $name): bool => 1 !== preg_match(SecretDefinition::NAME_PATTERN, (string) $name)))
                        ->thenInvalid('A secret name is 1 to 64 lower-case letters, digits, dots, dashes and underscores, starting with a letter or a digit: %s.')
                    ->end()
                    ->arrayPrototype()
                        ->children();

        $secret
            ->enumNode('retirement')
                ->info('When a previous key leaves the ring: immediately, after retirement_window, after_rewrap once what it encrypted is encrypted again, or forever, for a keyed lookup list.')
                ->values(self::RETIREMENTS)
                ->isRequired()
            ->end();
        $this->duration($secret, 'retirement_window', 'From the demotion of a previous key to its retirement, with after and after_rewrap: at least the life of the longest token it signed.');
        $this->duration($secret, 'max_age', 'The age past which a rotation is due; null rotates on demand or on compromise only.');
        $this->duration($secret, 'propagation', 'How long a staged key takes to reach every instance before it signs; none by default.');
        $secret
            ->enumNode('generator')
                ->info('How the material of a new key is made: random bytes, or random base64url text for a framework that wants text.')
                ->values(['bytes', 'text'])
                ->defaultValue('bytes')
            ->end()
            ->integerNode('length')
                ->info("The bytes, or characters, of a new key; null takes the generator's own, 32 bytes or 43 characters.")
                ->defaultNull()
            ->end()
            ->scalarNode('impact')
                ->info('What a rotation breaks, for the person who runs it.')
                ->defaultValue('')
            ->end()
            ->booleanNode('placement')
                ->info('Whether a created key waits for a person to place it, with a provider or in a vault, before it is staged.')
                ->defaultFalse()
            ->end()
            ->arrayNode('testers')
                ->info('The ids of KeyTesterInterface services that check a staged key before it signs.')
                ->scalarPrototype()->end()
                ->defaultValue([])
            ->end()
            ->scalarNode('rewrap')
                ->info('The id of the RewrapProgressInterface service that reads what remains encrypted under a previous key, with after_rewrap.')
                ->defaultNull()
            ->end()
        ->end()
        ->validate()
            ->ifTrue(static fn (array $secret): bool => 'after' === $secret['retirement'] && null === $secret['retirement_window'])
            ->thenInvalid('A secret retired after a window gives its retirement_window: %s.')
        ->end()
        ->validate()
            ->ifTrue(static fn (array $secret): bool => 'after_rewrap' === $secret['retirement'] && null === $secret['rewrap'])
            ->thenInvalid('A secret retired after a rewrap names its rewrap service: %s.')
        ->end();
    }

    /**
     * With the Scheduler, the schedule `phil_secrets_rotation` is stateful and sends only the last missed run after a
     * stop; the application's own `scheduler.schedules` passes over these defaults.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension(self::SCHEDULER_EXTENSION)) {
            $builder->prependExtensionConfig(self::SCHEDULER_EXTENSION, ['schedules' => [SecretsRotationSchedule::NAME => ['stateful' => true, 'process_only_last_missed_run' => true]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array<string, array{testers: list<string>, rewrap: ?string}> $secrets */
        $secrets = $config['secrets'];
        $services = $container->services();

        if (\is_string($config['store'])) {
            $services->alias(KeyRingStoreInterface::class, $config['store']);
        } else {
            $services->set(KeyRingStoreInterface::class)
                ->factory(KeyRingDirectory::open(...))
                ->args([$config['directory']]);
        }

        $services->set(Inventory::class)
            ->factory(InventoryFactory::create(...))
            ->args([$secrets, new ServiceLocatorArgument($this->applicationServices($secrets))]);
        $services->set(Rotator::class)
            ->args([
                new Reference(Inventory::class),
                new Reference(KeyRingStoreInterface::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);
        $services->set(KeyRings::class)->args([new Reference(Rotator::class)])->public();
        $advancer = $services->set(SecretsAdvancer::class)
            ->args([new Reference(Rotator::class), new Reference(Inventory::class), new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)])
            ->tag('monolog.logger', ['channel' => 'secrets_rotation']);

        if (class_exists(Command::class)) {
            $services->set(AdvanceCommand::class)->args([new Reference(SecretsAdvancer::class)])->tag('console.command');

            $services->set(RotateCommand::class)->args([new Reference(Rotator::class)])->tag('console.command');

            foreach ([CompromiseCommand::class, StatusCommand::class] as $command) {
                $services->set($command)->args([new Reference(Rotator::class), new Reference(Inventory::class)])->tag('console.command');
            }
        }

        if (true === $config['schedule'] && interface_exists(ScheduleProviderInterface::class)) {
            $advancer->tag('messenger.message_handler', ['handles' => AdvanceSecrets::class]);
            $services->set(SecretsRotationSchedule::class)
                ->tag('scheduler.schedule_provider', ['name' => SecretsRotationSchedule::NAME]);
        }
    }

    /**
     * The testers and rewrap progress the secrets name, for the locator the inventory finds them in.
     *
     * @param array<string, array{testers: list<string>, rewrap: ?string}> $secrets
     *
     * @return array<string, Reference>
     */
    private function applicationServices(array $secrets): array
    {
        $references = [];

        foreach ($secrets as $secret) {
            foreach ([...$secret['testers'], ...(null === $secret['rewrap'] ? [] : [$secret['rewrap']])] as $id) {
                $references[$id] = new Reference($id);
            }
        }

        return $references;
    }

    /**
     * An ISO 8601 duration, such as "P90D", checked when the configuration is read; null by default.
     */
    private function duration(NodeBuilder $secret, string $name, string $info): void
    {
        $secret
            ->scalarNode($name)
                ->info($info)
                ->defaultNull()
                ->validate()
                    ->ifTrue(static function (mixed $duration): bool {
                        if (!\is_string($duration)) {
                            return true;
                        }

                        try {
                            new DateInterval($duration);
                        } catch (DateMalformedIntervalStringException) {
                            return true;
                        }

                        return false;
                    })
                    ->thenInvalid('A duration is an ISO 8601 duration, such as "P90D" or "PT10M": %s.')
                ->end()
            ->end();
    }
}
