<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle;

use Override;
use Phil\BookmarksBundle\Application\BookmarkFiles;
use Phil\BookmarksBundle\Application\BookmarkLists;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Application\Reminders;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Infrastructure\Console\RemindCommand;
use Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use Phil\BookmarksBundle\Infrastructure\Links\LinkTargets;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy;
use Phil\BookmarksBundle\Infrastructure\Privacy\BookmarksPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Members' bookmarks in a Symfony application: private bookmarks on any target the application names, one per member
 * and target, with a note, a label kept when the target is renamed or removed, named lists shared by a secret link,
 * dated reminders sent by `phil:bookmarks:remind`, the import and export of the Netscape bookmark files of browsers,
 * and the export and erasure a member's privacy rights ask for, through phil/privacy-bundle when it is installed.
 *
 * ```yaml
 * phil_bookmarks:
 *     policy: App\Bookmarks\CoursePolicy
 *     links: App\Bookmarks\CourseLinks
 *     target_types: [lesson, forum.thread, wiki.page]
 *     max_bookmarks_per_member: 5000
 *     max_lists_per_member: 100
 * ```
 */
final class PhilBookmarksBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_bookmarks';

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
                    ->info('Where the bookmarks are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a TargetPolicyInterface, that says who bookmarks a target and who sees it in a shared list; when null, every target is open to everyone.')
                    ->defaultNull()
                ->end()
                ->scalarNode('links')
                    ->info('The service, a TargetLinksInterface, that leads the addresses of a bookmark file to targets and back; when null, an http or https address is its own target, of the type "link".')
                    ->defaultNull()
                ->end()
                ->arrayNode('target_types')
                    ->info('The target types members bookmark; every type when empty.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $type): bool => !\is_string($type) || 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $type))
                            ->thenInvalid('A target type is 1 to 64 lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter: %s.')
                        ->end()
                    ->end()
                ->end()
                ->integerNode('max_bookmarks_per_member')
                    ->info('The most bookmarks a member keeps.')
                    ->defaultValue(Bookmarks::DEFAULT_MAX_BOOKMARKS)
                    ->min(1)
                    ->max(Bookmarks::MAX_BOOKMARKS)
                ->end()
                ->integerNode('max_lists_per_member')
                    ->info('The most lists a member keeps.')
                    ->defaultValue(BookmarkLists::DEFAULT_MAX_LISTS)
                    ->min(1)
                    ->max(BookmarkLists::MAX_LISTS)
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilBookmarksBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\BookmarksBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, links: ?string, target_types: list<string>, max_bookmarks_per_member: int, max_lists_per_member: int} $config */
        $builder->setParameter('phil_bookmarks.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryBookmarkRepository::class);
            $services->alias(BookmarkRepositoryInterface::class, InMemoryBookmarkRepository::class)->public();
        } else {
            $services->set(DoctrineBookmarkRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->alias(BookmarkRepositoryInterface::class, DoctrineBookmarkRepository::class)->public();
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        }

        if (null === $config['policy']) {
            $services->set(OpenTargetPolicy::class);
            $services->alias(TargetPolicyInterface::class, OpenTargetPolicy::class)->public();
        } else {
            $services->alias(TargetPolicyInterface::class, $config['policy'])->public();
        }

        if (null === $config['links']) {
            $services->set(LinkTargets::class);
            $services->alias(TargetLinksInterface::class, LinkTargets::class)->public();
        } else {
            $services->alias(TargetLinksInterface::class, $config['links'])->public();
        }

        $repository = new Reference(BookmarkRepositoryInterface::class);
        $policy = new Reference(TargetPolicyInterface::class);
        $clock = new Reference('phil_bookmarks.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_bookmarks.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Bookmarks::class)->args([$repository, $policy, $clock, $events, $config['target_types'], $config['max_bookmarks_per_member']])->public();
        $services->set(BookmarkLists::class)->args([$repository, $policy, $clock, $config['max_lists_per_member']])->public();
        $services->set(Reminders::class)->args([$repository, $clock, $events])->public();
        $services->set(BookmarkFiles::class)->args([new Reference(Bookmarks::class), new Reference(BookmarkLists::class), $repository, new Reference(TargetLinksInterface::class)])->public();
        $services->set(BookmarkMaintenance::class)->args([$repository, $clock])->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(BookmarksPrivacy::class)->args([new Reference(BookmarkMaintenance::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        if (class_exists(Command::class)) {
            $services->set(RemindCommand::class)
                ->args([new Reference(Reminders::class)])
                ->tag('console.command', ['command' => RemindCommand::NAME, 'description' => RemindCommand::DESCRIPTION]);
        }
    }
}
