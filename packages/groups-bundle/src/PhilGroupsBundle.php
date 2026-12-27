<?php

declare(strict_types=1);

namespace Phil\GroupsBundle;

use Override;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Http\GroupsController;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy;
use Phil\GroupsBundle\Infrastructure\Privacy\GroupsPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\Spaces\Spaces;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Member groups in a Symfony application: groups, memberships, meetings and attendance in Doctrine; modules through
 * the space registry; creation behind the member's trust level; with TwigBundle and SecurityBundle, the pages of the
 * groups and their forms, under the routes of `config/routes.php`.
 *
 * ```yaml
 * phil_groups:
 *     creation:
 *         privilege: create_group
 *     default_modules: [meetings]
 * ```
 */
final class PhilGroupsBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    public const string DEFAULT_LAYOUT = '@PhilGroups/layout.html.twig';

    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_groups';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the groups are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('spaces')
                    ->info('The service, a Phil\Spaces\Spaces, that holds the modules of each group.')
                    ->cannotBeEmpty()
                    ->defaultValue(Spaces::class)
                ->end()
                ->arrayNode('creation')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('policy')
                            ->info('The service, a GroupCreationPolicyInterface, that decides who creates a group; the trust level when null.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('privilege')
                            ->info('The privilege of the trust ladder that opens the creation of a group; everyone creates groups when null.')
                            ->defaultValue(Privilege::CREATE_GROUP)
                            ->validate()->ifTrue(static fn (mixed $name): bool => null !== $name && (!\is_string($name) || 1 !== preg_match(self::NAME, $name)))->thenInvalid('A privilege is a lowercase letter then up to 63 lowercase letters, digits or "_"; %s is not.')->end()
                        ->end()
                        ->scalarNode('trust_levels')
                            ->info('The service, a Phil\TrustLevels\TrustLevels, the privilege is asked of.')
                            ->cannotBeEmpty()
                            ->defaultValue(TrustLevels::class)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->info('The directory, the page of a group and its forms, served with TwigBundle and SecurityBundle once the application imports @PhilGroupsBundle/config/routes.php.')
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The Twig layout the pages extend; it defines the "title" and "content" blocks.')
                            ->cannotBeEmpty()
                            ->defaultValue(self::DEFAULT_LAYOUT)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('default_modules')
                    ->info('The modules of the space registry each new group enables, in that order.')
                    ->scalarPrototype()
                        ->validate()->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match(self::NAME, $name))->thenInvalid('A module is a lowercase letter then up to 63 lowercase letters, digits or "_"; %s is not.')->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilGroupsBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\GroupsBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, spaces: string, creation: array{policy: ?string, privilege: ?string, trust_levels: string}, pages: array{enabled: bool, layout: string}, default_modules: list<string>} $config */
        $builder->setParameter('phil_groups.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryGroupRepository::class);
            $services->set(InMemoryMeetingRepository::class);
            $services->alias(GroupRepositoryInterface::class, InMemoryGroupRepository::class)->public();
            $services->alias(MeetingRepositoryInterface::class, InMemoryMeetingRepository::class)->public();
        } else {
            $manager = new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']));
            $services->set(DoctrineGroupRepository::class)->args([$manager]);
            $services->set(DoctrineMeetingRepository::class)->args([$manager]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(GroupRepositoryInterface::class, DoctrineGroupRepository::class)->public();
            $services->alias(MeetingRepositoryInterface::class, DoctrineMeetingRepository::class)->public();
        }

        if (null !== $config['creation']['policy']) {
            $services->alias(GroupCreationPolicyInterface::class, $config['creation']['policy'])->public();
        } elseif (null === $config['creation']['privilege']) {
            $services->set(OpenCreationPolicy::class);
            $services->alias(GroupCreationPolicyInterface::class, OpenCreationPolicy::class)->public();
        } else {
            $services->set(TrustLevelCreationPolicy::class)->args([new Reference($config['creation']['trust_levels']), $config['creation']['privilege']]);
            $services->alias(GroupCreationPolicyInterface::class, TrustLevelCreationPolicy::class)->public();
        }

        $spaces = new Reference($config['spaces']);
        $clock = new Reference('phil_groups.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_groups.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Groups::class)
            ->args([
                new Reference(GroupRepositoryInterface::class),
                new Reference(MeetingRepositoryInterface::class),
                $spaces,
                new Reference(GroupCreationPolicyInterface::class),
                $clock,
                $events,
                $config['default_modules'],
            ])
            ->public();
        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(GroupsPrivacy::class)->args([new Reference(Groups::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $services->set(Meetings::class)
            ->args([
                new Reference(MeetingRepositoryInterface::class),
                new Reference(GroupRepositoryInterface::class),
                new Reference(Groups::class),
                $clock,
                $events,
            ])
            ->public();
        $services->set(GroupPages::class)
            ->args([new Reference(GroupRepositoryInterface::class), $spaces])
            ->public();

        if ($config['pages']['enabled'] && $this->hasBundles($builder, 'TwigBundle', 'SecurityBundle')) {
            $services->set(GroupsController::class)
                ->args([
                    new Reference(Groups::class),
                    new Reference(GroupPages::class),
                    new Reference('twig'),
                    new Reference('security.token_storage'),
                    new Reference('security.csrf.token_manager'),
                    new Reference('router'),
                    $config['pages']['layout'],
                ])
                ->tag('controller.service_arguments')
                ->public();
        }
    }

    private function hasBundles(ContainerBuilder $builder, string ...$names): bool
    {
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && [] === array_diff($names, array_keys($bundles));
    }
}
