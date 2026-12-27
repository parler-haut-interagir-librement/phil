<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels as ProtectionLevels;
use Phil\PageProtection\ProtectionDecider;
use Phil\Rules\Condition\Leaf;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Contract\PageUrlsInterface;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Linking\TitleLinker;
use Phil\WikiBundle\Application\Linking\WikiLinkRenderer;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\Revisions;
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
use Phil\WikiBundle\PhilWikiBundle;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\FakePageUrls;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilWikiBundle::class)]
final class PhilWikiBundleTest extends TestCase
{
    use AssertsThrown;

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_wiki.enabled'));

        foreach ([Pages::class, WikiPages::class, Revisions::class, TitleLinker::class, WikiMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_wiki.enabled'));
        self::assertFalse($container->hasDefinition(Pages::class));
        self::assertFalse($container->hasAlias(WikiRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_wiki', $this->extension()->getAlias());
    }

    public function testDoctrineAndTheOpenPolicyByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineWikiRepository::class, (string) $container->getAlias(WikiRepositoryInterface::class));
        self::assertTrue($container->getAlias(WikiRepositoryInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineWikiRepository::class)->getArguments());
        self::assertSame(OpenWikiPolicy::class, (string) $container->getAlias(WikiPolicyInterface::class));
        self::assertTrue($container->getAlias(WikiPolicyInterface::class)->isPublic());
        self::assertSame([[]], $container->getDefinition(OpenWikiPolicy::class)->getArguments());
        self::assertSame([[], Levels::DEFAULT_DEPTH], $container->getDefinition(Levels::class)->getArguments());
        self::assertSame(Pages::DEFAULT_COALESCE_SECONDS, $container->getDefinition(Pages::class)->getArgument(5));
        self::assertEquals(new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), $container->getDefinition(Pages::class)->getArgument(4));
        self::assertSame(Content::SKIPPED_TYPES, $container->getDefinition(Content::class)->getArgument(1));
        self::assertSame(WikiMaintenance::STAND_IN, $container->getDefinition(WikiMaintenance::class)->getArgument(1));
        self::assertFalse($container->hasDefinition(WikiLinkRenderer::class));
        self::assertFalse($container->hasAlias(PageUrlsInterface::class));
        self::assertFalse($container->hasDefinition(WikiBlockStore::class));
        self::assertFalse($container->hasDefinition(InMemoryWikiRepository::class));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertFalse($container->hasDefinition(ProtectedWikiPolicy::class));
        self::assertFalse($container->hasAlias(WikiViewersInterface::class));
    }

    public function testEveryOption(): void
    {
        $container = $this->load([[
            'store' => 'memory',
            'policy' => 'app.policy',
            'levels' => ['names' => ['book', 'chapter'], 'max_depth' => 1],
            'coalesce_seconds' => 0,
            'skipped_block_types' => ['code'],
            'stand_in' => 'ghost',
        ]]);

        self::assertSame(InMemoryWikiRepository::class, (string) $container->getAlias(WikiRepositoryInterface::class));
        self::assertTrue($container->getAlias(WikiRepositoryInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DoctrineWikiRepository::class));
        self::assertFalse($container->hasDefinition(BinaryKeysListener::class));
        self::assertSame('app.policy', (string) $container->getAlias(WikiPolicyInterface::class));
        self::assertTrue($container->getAlias(WikiPolicyInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(OpenWikiPolicy::class));
        self::assertSame([['book', 'chapter'], 1], $container->getDefinition(Levels::class)->getArguments());
        self::assertSame(0, $container->getDefinition(Pages::class)->getArgument(5));
        self::assertSame(['code'], $container->getDefinition(Content::class)->getArgument(1));
        self::assertSame('ghost', $container->getDefinition(WikiMaintenance::class)->getArgument(1));
    }

    public function testAnotherEntityManagerAndModerators(): void
    {
        $container = $this->load([['entity_manager' => 'wiki', 'moderators' => ['mod']]]);

        self::assertEquals([new Reference('doctrine.orm.wiki_entity_manager')], $container->getDefinition(DoctrineWikiRepository::class)->getArguments());
        self::assertSame([['mod']], $container->getDefinition(OpenWikiPolicy::class)->getArguments());
    }

    public function testBadLevelsAndWindows(): void
    {
        self::assertThrown(InvalidConfigurationException::class, 'The level names are no more than the depths a page may sit at', fn (): ContainerBuilder => $this->load([['levels' => ['names' => ['a', 'b', 'c'], 'max_depth' => 1]]]));
        self::assertInstanceOf(ContainerBuilder::class, $this->load([['levels' => ['names' => ['a', 'b'], 'max_depth' => 1]]]));
        self::assertSame([[], 0], $this->load([['levels' => ['max_depth' => 0]]])->getDefinition(Levels::class)->getArguments());
        self::assertSame(DoctrineWikiRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(WikiRepositoryInterface::class));
        self::assertThrown(InvalidConfigurationException::class, 'max_depth', fn (): ContainerBuilder => $this->load([['levels' => ['max_depth' => 33]]]));
        self::assertThrown(InvalidConfigurationException::class, 'max_depth', fn (): ContainerBuilder => $this->load([['levels' => ['max_depth' => -1]]]));
        self::assertThrown(InvalidConfigurationException::class, 'coalesce_seconds', fn (): ContainerBuilder => $this->load([['coalesce_seconds' => 3_601]]));
        self::assertThrown(InvalidConfigurationException::class, 'coalesce_seconds', fn (): ContainerBuilder => $this->load([['coalesce_seconds' => -1]]));
        self::assertThrown(InvalidConfigurationException::class, 'store', fn (): ContainerBuilder => $this->load([['store' => 'files']]));
    }

    public function testTheRoutesGiveTheLinkRenderer(): void
    {
        $container = $this->load([['routes' => ['page' => 'wiki_page', 'create' => 'wiki_create']]]);

        self::assertSame(RouterPageUrls::class, (string) $container->getAlias(PageUrlsInterface::class));
        self::assertTrue($container->getAlias(PageUrlsInterface::class)->isPublic());
        self::assertEquals([new Reference('router'), 'wiki_page', 'wiki_create'], $container->getDefinition(RouterPageUrls::class)->getArguments());
        self::assertEquals([new Reference(WikiRepositoryInterface::class), new Reference(PageUrlsInterface::class)], $container->getDefinition(WikiLinkRenderer::class)->getArguments());
        self::assertTrue($container->getDefinition(WikiLinkRenderer::class)->isPublic());
        self::assertThrown(InvalidConfigurationException::class, 'The page route and the creation route are named together.', fn (): ContainerBuilder => $this->load([['routes' => ['page' => 'wiki_page']]]));
        self::assertThrown(InvalidConfigurationException::class, 'The page route and the creation route are named together.', fn (): ContainerBuilder => $this->load([['routes' => ['create' => 'wiki_create']]]));
    }

    public function testAServiceOfAddresses(): void
    {
        $container = $this->load([['page_urls' => 'app.urls', 'routes' => ['page' => 'a', 'create' => 'b']]]);

        self::assertSame('app.urls', (string) $container->getAlias(PageUrlsInterface::class));
        self::assertTrue($container->getAlias(PageUrlsInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(RouterPageUrls::class));
        self::assertTrue($container->hasDefinition(WikiLinkRenderer::class));
    }

    public function testTheBlockStore(): void
    {
        $container = $this->load([['edit_lock' => ['enabled' => true]]]);

        self::assertEquals([new Reference(Pages::class), WikiBlockStore::PREFIX, null], $container->getDefinition(WikiBlockStore::class)->getArguments());
        self::assertTrue($container->getDefinition(WikiBlockStore::class)->isPublic());

        $container = $this->load([['edit_lock' => ['enabled' => true, 'prefix' => 'wiki:', 'next' => 'app.blocks']]]);
        self::assertEquals([new Reference(Pages::class), 'wiki:', new Reference('app.blocks')], $container->getDefinition(WikiBlockStore::class)->getArguments());
    }

    public function testTheErasureIntegrations(): void
    {
        $container = $this->load([[]]);
        self::assertFalse($container->hasDefinition(AuditRevisionErasures::class));
        self::assertFalse($container->hasDefinition(WikiPrivacy::class));

        $container = $this->load([['audit' => ['enabled' => true], 'privacy' => ['enabled' => true]]]);
        $audit = $container->getDefinition(AuditRevisionErasures::class);
        self::assertEquals([new Reference(AuditTrail::class), 'wiki'], $audit->getArguments());
        self::assertSame([['event' => PageRevisionErased::class]], $audit->getTag('kernel.event_listener'));
        $privacy = $container->getDefinition(WikiPrivacy::class);
        self::assertEquals([new Reference(WikiMaintenance::class)], $privacy->getArguments());
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));

        self::assertSame('pages', $this->load([['audit' => ['enabled' => true, 'segment' => 'pages']]])->getDefinition(AuditRevisionErasures::class)->getArgument(1));
        self::assertThrown(InvalidConfigurationException::class, 'segment', fn (): ContainerBuilder => $this->load([['audit' => ['segment' => '']]]));
    }

    public function testTheProtectionsComeBeforeThePolicy(): void
    {
        $container = $this->load([['page_protection' => ['enabled' => true]]]);

        self::assertSame(ProtectedWikiPolicy::class, (string) $container->getAlias(WikiPolicyInterface::class));
        self::assertTrue($container->getAlias(WikiPolicyInterface::class)->isPublic());
        self::assertEquals([new Reference(OpenWikiPolicy::class), new Reference(ProtectionDecider::class), new Reference(WikiViewersInterface::class)], $container->getDefinition(ProtectedWikiPolicy::class)->getArguments());
        self::assertSame(MemberViewers::class, (string) $container->getAlias(WikiViewersInterface::class));
        self::assertTrue($container->getAlias(WikiViewersInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(OpenWikiPolicy::class));

        $container = $this->load([['policy' => 'app.policy', 'page_protection' => ['enabled' => true, 'decider' => 'app.decider', 'viewers' => 'app.viewers']]]);
        self::assertEquals([new Reference('app.policy'), new Reference('app.decider'), new Reference(WikiViewersInterface::class)], $container->getDefinition(ProtectedWikiPolicy::class)->getArguments());
        self::assertSame('app.viewers', (string) $container->getAlias(WikiViewersInterface::class));
        self::assertTrue($container->getAlias(WikiViewersInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(MemberViewers::class));

        self::assertThrown(InvalidConfigurationException::class, 'decider', fn (): ContainerBuilder => $this->load([['page_protection' => ['decider' => '']]]));
        self::assertSame('app.policy', (string) $this->load([['policy' => 'app.policy', 'page_protection' => ['decider' => 'app.decider']]])->getAlias(WikiPolicyInterface::class));
    }

    public function testTheProtectedPolicyWorks(): void
    {
        $container = $this->load([['store' => 'memory', 'page_protection' => ['enabled' => true]]]);
        $container->register(ProtectionDecider::class)->setSynthetic(true);
        $container->compile(true);
        $container->set(ProtectionDecider::class, new ProtectionDecider(
            new InMemoryProtectionStore(),
            new ProtectionLevels(Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']]))),
            new InMemoryEntitlements(),
            new MockClock(),
        ));

        $pages = $container->get(Pages::class);
        self::assertInstanceOf(Pages::class, $pages);
        self::assertSame('page', $pages->create(World::WIKI, 'alice', 'Page', World::doc('x'))->slug());
        self::assertInstanceOf(ProtectedWikiPolicy::class, $container->get(WikiPolicyInterface::class));
        self::assertInstanceOf(MemberViewers::class, $container->get(WikiViewersInterface::class));
    }

    public function testTheDoctrineMappingIsPrepended(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilWikiBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\WikiBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([['store' => 'memory', 'edit_lock' => ['enabled' => true], 'page_urls' => 'app.urls']]);
        $container->register('app.urls', FakePageUrls::class);
        $container->compile(true);

        $pages = $container->get(Pages::class);
        self::assertInstanceOf(Pages::class, $pages);
        $page = $pages->create(World::WIKI, 'alice', 'Page', World::doc('[[Other]]'));
        $wiki = $container->get(WikiPages::class);
        self::assertInstanceOf(WikiPages::class, $wiki);
        self::assertSame($page, $wiki->open(World::WIKI, 'page')->page);
        self::assertInstanceOf(WikiBlockStore::class, $container->get(WikiBlockStore::class));
        $renderer = $container->get(WikiLinkRenderer::class);
        self::assertInstanceOf(WikiLinkRenderer::class, $renderer);
        self::assertStringContainsString('is-wanted', $renderer->render('[[Other]]', World::WIKI));
        self::assertInstanceOf(Revisions::class, $container->get(Revisions::class));
        self::assertInstanceOf(TitleLinker::class, $container->get(TitleLinker::class));
        self::assertInstanceOf(WikiMaintenance::class, $container->get(WikiMaintenance::class));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilWikiBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
