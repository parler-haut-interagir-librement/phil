<?php

declare(strict_types=1);

namespace Phil\WikiBundle;

use LogicException;
use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\EditLockBundle\Application\BlockStore;
use Phil\PageProtection\ProtectionDecider;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TextDiff\TextDiff;
use Phil\Ujo\Ujo;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Contract\PageUrlsInterface;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Linking\TitleLinker;
use Phil\WikiBundle\Application\Linking\WikiLinkRenderer;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Application\WikiMaintenance;
use Phil\WikiBundle\Application\WikiPages;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Event\PageRevisionErased;
use Phil\WikiBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Infrastructure\Policy\OpenWikiPolicy;
use Phil\WikiBundle\Infrastructure\Routing\RouterPageUrls;
use Phil\WikiBundle\Integration\Audit\AuditRevisionErasures;
use Phil\WikiBundle\Integration\EditLock\WikiBlockStore;
use Phil\WikiBundle\Integration\PageProtection\MemberViewers;
use Phil\WikiBundle\Integration\PageProtection\ProtectedWikiPolicy;
use Phil\WikiBundle\Integration\PageProtection\WikiViewersInterface;
use Phil\WikiBundle\Integration\Privacy\WikiPrivacy;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A wiki in a Symfony application: pages and their full revisions in Doctrine, compared by phil/text-diff, `[[ ]]`
 * links indexed for backlinks, wanted pages and orphans, redirects left by renames, categories, the titles of other
 * pages linked on demand, a free tree with optional level names, the protections of phil/page-protection and the
 * block leases of phil/edit-lock-bundle when they are installed; the erasure of one revision written to the trail of
 * phil/audit-bundle, and the wiki's part of the erasure requests of phil/privacy-bundle.
 *
 * ```yaml
 * phil_wiki:
 *     policy: App\Wiki\CoursePolicy
 *     levels:
 *         names: [book, chapter, page]
 *         max_depth: 4
 *     routes:
 *         page: app_wiki_page
 *         create: app_wiki_create
 *     page_protection:
 *         enabled: true
 *         viewers: App\Wiki\Viewers
 *     edit_lock:
 *         enabled: true
 *     audit:
 *         enabled: true
 *     privacy:
 *         enabled: true
 * ```
 */
final class PhilWikiBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_wiki';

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
                    ->info('Where the pages are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a WikiPolicyInterface, that decides who reads, creates, edits, moves, deletes and protects; when null, everyone reads, members create and edit, and the moderators below do the rest.')
                    ->defaultNull()
                ->end()
                ->arrayNode('moderators')
                    ->info('The members who edit protected pages, move, delete and protect pages when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('levels')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('names')
                            ->info('The name of each depth from the top — a book, a chapter, a page —; none by default.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                        ->end()
                        ->integerNode('max_depth')
                            ->info('The deepest a page sits, 0 for a flat wiki.')
                            ->defaultValue(Levels::DEFAULT_DEPTH)
                            ->min(0)
                            ->max(Levels::MAX_DEPTH)
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $levels): bool => \is_array($levels['names']) && \is_int($levels['max_depth']) && \count($levels['names']) > $levels['max_depth'] + 1)
                        ->thenInvalid('The level names are no more than the depths a page may sit at, max_depth + 1.')
                    ->end()
                ->end()
                ->integerNode('coalesce_seconds')
                    ->info("The window after an author's latest revision in which that author's autosaves amend it; 0 adds a revision at every autosave.")
                    ->defaultValue(Pages::DEFAULT_COALESCE_SECONDS)
                    ->min(0)
                    ->max(Pages::MAX_COALESCE_SECONDS)
                ->end()
                ->arrayNode('skipped_block_types')
                    ->info('The block types whose text holds no link and is never linked.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(Content::SKIPPED_TYPES)
                ->end()
                ->scalarNode('page_urls')
                    ->info('The service, a PageUrlsInterface, that gives the addresses of the pages to the link renderer; the routes below when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('routes')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('page')
                            ->info('The route of a page, with the parameters "wiki" and "slug".')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('create')
                            ->info('The route where a missing page is created, with the parameters "wiki" and "title".')
                            ->defaultNull()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $routes): bool => (null === $routes['page']) !== (null === $routes['create']))
                        ->thenInvalid('The page route and the creation route are named together.')
                    ->end()
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the revisions of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(WikiMaintenance::STAND_IN)
                ->end()
                ->arrayNode('page_protection')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Passes editing, moving, deleting and creating a page through the protections of phil/page-protection, before the policy.')
                            ->defaultFalse()
                        ->end()
                        ->scalarNode('decider')
                            ->info('The service, a ProtectionDecider of phil/page-protection, that decides.')
                            ->cannotBeEmpty()
                            ->defaultValue(ProtectionDecider::class)
                        ->end()
                        ->scalarNode('viewers')
                            ->info('The service, a WikiViewersInterface, that gives the roles of a member to the levels; when null, a member has no role.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('edit_lock')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Registers the block store of phil/edit-lock-bundle that writes the blocks saved under a lease into the pages.')
                            ->defaultFalse()
                        ->end()
                        ->scalarNode('prefix')
                            ->info('The prefix of the resources of the pages, before their identifier.')
                            ->cannotBeEmpty()
                            ->defaultValue(WikiBlockStore::PREFIX)
                        ->end()
                        ->scalarNode('next')
                            ->info('The block store, a BlockStore, of the other resources of the application; none when null.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('audit')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Writes each erased revision to the trail of phil/audit-bundle, without what was erased.')
                            ->defaultFalse()
                        ->end()
                        ->scalarNode('segment')
                            ->info('The segment of the trail the erasures are written to.')
                            ->cannotBeEmpty()
                            ->defaultValue('wiki')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info("Registers the wiki's part of the erasure requests of phil/privacy-bundle: the revisions of the member go to the stand-in.")
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilWikiBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\WikiBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, moderators: list<string>, levels: array{names: list<string>, max_depth: int}, coalesce_seconds: int, skipped_block_types: list<string>, page_urls: ?string, routes: array{page: ?string, create: ?string}, stand_in: string, page_protection: array{enabled: bool, decider: string, viewers: ?string}, edit_lock: array{enabled: bool, prefix: string, next: ?string}, audit: array{enabled: bool, segment: string}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_wiki.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryWikiRepository::class);
            $services->alias(WikiRepositoryInterface::class, InMemoryWikiRepository::class)->public();
        } else {
            $services->set(DoctrineWikiRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(WikiRepositoryInterface::class, DoctrineWikiRepository::class)->public();
        }

        if (null === $config['policy']) {
            $services->set(OpenWikiPolicy::class)->args([$config['moderators']]);
        }

        $services->alias(WikiPolicyInterface::class, $this->loadPageProtection($config['page_protection'], $config['policy'] ?? OpenWikiPolicy::class, $container))->public();

        $repository = new Reference(WikiRepositoryInterface::class);
        $access = new Reference(WikiAccess::class);
        $content = new Reference(Content::class);
        $levels = new Reference(Levels::class);
        $clock = new Reference('phil_wiki.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_wiki.clock', Clock::class)->factory(Clock::get(...));
        $services->set(WikiAccess::class)->args([$repository, new Reference(WikiPolicyInterface::class)]);
        $services->set(Content::class)->args([new Reference(Ujo::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['skipped_block_types']]);
        $services->set(Levels::class)->args([$config['levels']['names'], $config['levels']['max_depth']]);
        $services->set(Pages::class)->args([$access, $content, $levels, $clock, $events, $config['coalesce_seconds']])->public();
        $services->set(WikiPages::class)->args([$access, $levels])->public();
        $services->set(Revisions::class)->args([$access, $content, new Reference(TextDiff::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])->public();
        $services->set(TitleLinker::class)->args([$access, $content, new Reference(Pages::class)])->public();
        $services->set(WikiMaintenance::class)->args([$repository, $config['stand_in']])->public();

        $this->loadLinks($config['page_urls'], $config['routes'], $container, $repository);
        $this->loadEditLock($config['edit_lock'], $container);
        $this->loadErasure($config['audit'], $config['privacy']['enabled'], $container);
    }

    /**
     * @param array{enabled: bool, segment: string} $audit
     */
    private function loadErasure(array $audit, bool $privacy, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ($audit['enabled']) {
            if (!class_exists(AuditTrail::class)) {
                throw new LogicException('phil_wiki.audit needs phil/audit-bundle: composer require phil/audit-bundle.');
            }

            $services->set(AuditRevisionErasures::class)
                ->args([new Reference(AuditTrail::class), $audit['segment']])
                ->tag('kernel.event_listener', ['event' => PageRevisionErased::class]);
        }

        if ($privacy) {
            if (!interface_exists(PersonalDataEraser::class)) {
                throw new LogicException('phil_wiki.privacy needs phil/privacy-bundle: composer require phil/privacy-bundle.');
            }

            $services->set(WikiPrivacy::class)->args([new Reference(WikiMaintenance::class)])->tag('phil_privacy.eraser');
        }
    }

    /**
     * @param array{page: ?string, create: ?string} $routes
     */
    private function loadLinks(?string $pageUrls, array $routes, ContainerConfigurator $container, Reference $repository): void
    {
        $services = $container->services();

        if (null !== $pageUrls) {
            $services->alias(PageUrlsInterface::class, $pageUrls)->public();
        } elseif (null !== $routes['page'] && null !== $routes['create']) {
            $services->set(RouterPageUrls::class)->args([new Reference('router'), $routes['page'], $routes['create']]);
            $services->alias(PageUrlsInterface::class, RouterPageUrls::class)->public();
        } else {
            return;
        }

        $services->set(WikiLinkRenderer::class)->args([$repository, new Reference(PageUrlsInterface::class)])->public();
    }

    /**
     * The policy the services ask: the application's own, or the protections before it.
     *
     * @param array{enabled: bool, decider: string, viewers: ?string} $protection
     */
    private function loadPageProtection(array $protection, string $policy, ContainerConfigurator $container): string
    {
        if (!$protection['enabled']) {
            return $policy;
        }

        if (!class_exists(ProtectionDecider::class)) {
            throw new LogicException('phil_wiki.page_protection needs phil/page-protection: composer require phil/page-protection.');
        }

        $services = $container->services();

        if (null === $protection['viewers']) {
            $services->set(MemberViewers::class);
            $services->alias(WikiViewersInterface::class, MemberViewers::class)->public();
        } else {
            $services->alias(WikiViewersInterface::class, $protection['viewers'])->public();
        }

        $services->set(ProtectedWikiPolicy::class)->args([new Reference($policy), new Reference($protection['decider']), new Reference(WikiViewersInterface::class)]);

        return ProtectedWikiPolicy::class;
    }

    /**
     * @param array{enabled: bool, prefix: string, next: ?string} $editLock
     */
    private function loadEditLock(array $editLock, ContainerConfigurator $container): void
    {
        if (!$editLock['enabled']) {
            return;
        }

        if (!interface_exists(BlockStore::class)) {
            throw new LogicException('phil_wiki.edit_lock needs phil/edit-lock-bundle: composer require phil/edit-lock-bundle.');
        }

        $container->services()->set(WikiBlockStore::class)->args([
            new Reference(Pages::class),
            $editLock['prefix'],
            null === $editLock['next'] ? null : new Reference($editLock['next']),
        ])->public();
    }
}
