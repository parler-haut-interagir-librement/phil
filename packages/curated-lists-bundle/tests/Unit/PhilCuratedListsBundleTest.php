<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\CuratorsOnlyPolicy;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Event\ListCreated;
use Phil\CuratedLists\Exception\ContributionRefused;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\CuratedListsBundle\Infrastructure\Doctrine\CuratedListsSchemaListener;
use Phil\CuratedListsBundle\Infrastructure\Http\AddToListController;
use Phil\CuratedListsBundle\Infrastructure\Http\EntryController;
use Phil\CuratedListsBundle\Infrastructure\Http\ExportController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Infrastructure\Policy\TrustPrivilegePolicy;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use Phil\CuratedListsBundle\Infrastructure\Security\CurrentMember;
use Phil\CuratedListsBundle\Infrastructure\Twig\CuratedListsExtension;
use Phil\CuratedListsBundle\PhilCuratedListsBundle;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevels\TrustState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Translator;
use Twig\Attribute\AsTwigFunction;

use function Phil\CuratedListsBundle\hidden_classes;

require_once __DIR__.'/Fixture/class_exists.php';

#[CoversClass(PhilCuratedListsBundle::class)]
#[CoversClass(RequirementsPass::class)]
final class PhilCuratedListsBundleTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        hidden_classes([]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_curated_lists', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_curated_lists.enabled'));
        self::assertFalse($container->hasDefinition(CuratedLists::class));
        self::assertFalse($container->hasAlias(CuratedListsStoreInterface::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_curated_lists.enabled'));
        self::assertTrue($container->getDefinition(CuratedLists::class)->isPublic());
        self::assertEquals(new Reference(ContributionPolicyInterface::class), $container->getDefinition(CuratedLists::class)->getArgument(3));
        self::assertSame(CuratorsOnlyPolicy::class, (string) $container->getAlias(ContributionPolicyInterface::class), 'An open list takes nothing from outside its curators until a policy opens it.');
        self::assertSame(DbalCuratedListsStore::class, (string) $container->getAlias(CuratedListsStoreInterface::class));
        self::assertTrue($container->getAlias(CuratedListsStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), DbalCuratedListsStore::TABLE], $container->getDefinition(DbalCuratedListsStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(CuratedListsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), new Reference(DbalCuratedListsStore::class)], $container->getDefinition(CuratedListsSchemaListener::class)->getArguments());
        self::assertFalse($container->hasDefinition(MarkdownExport::class));
        self::assertFalse($container->hasDefinition(OpmlExport::class));

        $privacy = $container->getDefinition(CuratedListsPrivacy::class);
        self::assertEquals([new Reference(CuratedLists::class), DbalCuratedListsStore::TABLE], $privacy->getArguments());
        self::assertTrue($privacy->hasTag('phil_privacy.exporter'));
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));
    }

    public function testTheDoctrineStoreCanBeNamed(): void
    {
        self::assertSame(DbalCuratedListsStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(CuratedListsStoreInterface::class));
    }

    public function testTheConnectionAndTheTable(): void
    {
        $container = $this->load([['connection' => 'community', 'table' => 'club_list']]);

        self::assertEquals([new Reference('doctrine.dbal.community_connection'), 'club_list'], $container->getDefinition(DbalCuratedListsStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'community']], $container->getDefinition(CuratedListsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('club_list', $container->getDefinition(CuratedListsPrivacy::class)->getArgument(1));
    }

    public function testTheStoreInMemoryForTests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryCuratedListsStore::class, (string) $container->getAlias(CuratedListsStoreInterface::class));
        self::assertTrue($container->getAlias(CuratedListsStoreInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DbalCuratedListsStore::class));
        self::assertFalse($container->hasDefinition(CuratedListsSchemaListener::class));
        self::assertFalse($container->hasDefinition(CuratedListsPrivacy::class), 'The privacy requests name the tables of the Doctrine store.');
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => false]])->hasDefinition(CuratedListsPrivacy::class));
    }

    public function testTheCuratorsAloneMayBeNamed(): void
    {
        self::assertSame(CuratorsOnlyPolicy::class, (string) $this->load([['contribution' => ['policy' => 'curators_only']]])->getAlias(ContributionPolicyInterface::class));
    }

    public function testAnyMemberMayContribute(): void
    {
        self::assertSame(AnyMemberPolicy::class, (string) $this->load([['contribution' => ['policy' => 'any_member']]])->getAlias(ContributionPolicyInterface::class));
    }

    public function testATrustPrivilegeOpensTheOpenLists(): void
    {
        $container = $this->load([['contribution' => ['policy' => 'trust_privilege', 'privilege' => 'contribute']]]);

        self::assertSame(TrustPrivilegePolicy::class, (string) $container->getAlias(ContributionPolicyInterface::class));
        self::assertEquals([new Reference(TrustLevels::class), 'contribute'], $container->getDefinition(TrustPrivilegePolicy::class)->getArguments());
        self::assertTrue($container->getDefinition(TrustPrivilegePolicy::class)->hasTag(RequirementsPass::TRUST_TAG));
    }

    public function testThePolicyOfTheApplicationReplacesTheOthers(): void
    {
        $container = $this->load([['contribution' => ['policy' => 'any_member', 'service' => 'app.contribution_policy']]]);

        self::assertSame('app.contribution_policy', (string) $container->getAlias(ContributionPolicyInterface::class));
        self::assertFalse($container->hasDefinition(AnyMemberPolicy::class));
    }

    public function testThePresenterBringsTheExports(): void
    {
        $container = $this->load([['item_presenter' => 'app.item_presenter']]);

        self::assertSame('app.item_presenter', (string) $container->getAlias(ItemPresenterInterface::class));
        self::assertEquals([new Reference(ItemPresenterInterface::class)], $container->getDefinition(MarkdownExport::class)->getArguments());
        self::assertEquals([new Reference(ItemPresenterInterface::class)], $container->getDefinition(OpmlExport::class)->getArguments());
        self::assertTrue($container->getDefinition(MarkdownExport::class)->isPublic());
        self::assertTrue($container->getDefinition(OpmlExport::class)->isPublic());
    }

    public function testThePagesAreOffUntilTheyAreTurnedOn(): void
    {
        $container = $this->load([['item_presenter' => 'app.item_presenter', 'pages' => ['per_page' => 10]]]);

        foreach ([Pages::class, CurrentMember::class, ListAdditions::class, ListController::class] as $service) {
            self::assertFalse($this->load([['item_presenter' => 'app.item_presenter']])->hasDefinition($service));
        }

        self::assertTrue($container->hasDefinition(Pages::class), 'An option of the pages turns them on.');
    }

    public function testThePagesOnTheirOwn(): void
    {
        $container = $this->load([['item_presenter' => 'app.item_presenter', 'pages' => true]]);
        $lists = new Reference(CuratedLists::class);
        $pages = new Reference(Pages::class);

        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(CurrentMember::class)->getArguments());
        self::assertSame(CurrentMember::class, (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertEquals([$lists, new Reference(CurrentMemberInterface::class), new Reference(ItemPresenterInterface::class), new Reference('security.csrf.token_manager'), new Reference('twig'), new Reference('router'), '@PhilCuratedLists/layout.html.twig', false, null], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([$lists], $container->getDefinition(ListAdditions::class)->getArguments());
        $this->assertControllers([
            ListsController::class => [$lists, $pages, false],
            ListController::class => [$lists, $pages, false, 50, null],
            EntryController::class => [$lists, $pages, 50],
            AddToListController::class => [$lists, new Reference(ListAdditions::class), $pages, false],
            ListsOfItemController::class => [$lists, $pages, 50],
            ExportController::class => [$pages, new Reference(MarkdownExport::class), new Reference(OpmlExport::class)],
        ], $container);
    }

    public function testThePagesWithTheServicesOfTheApplication(): void
    {
        $container = $this->load([['item_presenter' => 'app.item_presenter', 'pages' => ['layout' => 'base.html.twig', 'current_member' => 'app.member', 'directory' => 'app.directory', 'member_finder' => 'app.finder', 'indexed' => true, 'per_page' => 200]]]);

        self::assertFalse($container->hasDefinition(CurrentMember::class));
        self::assertSame('app.member', (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertEquals(['base.html.twig', true, new Reference('app.directory')], \array_slice($container->getDefinition(Pages::class)->getArguments(), 6));
        self::assertEquals([200, new Reference('app.finder')], \array_slice($container->getDefinition(ListController::class)->getArguments(), 3));
        self::assertSame(200, $container->getDefinition(EntryController::class)->getArgument(2));
        self::assertSame(200, $container->getDefinition(ListsOfItemController::class)->getArgument(2));
    }

    /**
     * @param array<string, string> $contribution
     */
    #[TestWith([['policy' => 'curators_only'], false])]
    #[TestWith([['policy' => 'any_member'], true])]
    #[TestWith([['policy' => 'trust_privilege', 'privilege' => 'contribute'], true])]
    #[TestWith([['service' => 'app.contribution_policy'], true])]
    public function testThePagesOfferTheOpenListsWhenAPolicyOpensThem(array $contribution, bool $open): void
    {
        $container = $this->load([['item_presenter' => 'app.item_presenter', 'contribution' => $contribution, 'pages' => true]]);

        self::assertSame([$open, $open, $open], [$container->getDefinition(ListsController::class)->getArgument(2), $container->getDefinition(ListController::class)->getArgument(2), $container->getDefinition(AddToListController::class)->getArgument(3)]);
    }

    public function testAPageOfOneEntry(): void
    {
        self::assertSame(1, $this->load([['item_presenter' => 'app.item_presenter', 'pages' => ['per_page' => 1]]])->getDefinition(EntryController::class)->getArgument(2));
    }

    /**
     * @param class-string $missing
     */
    #[DataProvider('componentsOfThePages')]
    public function testThePagesStopTheBuildWithoutAComponentTheyNeed(string $missing): void
    {
        hidden_classes([$missing]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('symfony/security-csrf, symfony/translation and symfony/twig-bundle: install them, or turn "phil_curated_lists.pages" off.');

        $this->load([['item_presenter' => 'app.item_presenter', 'pages' => true]]);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function componentsOfThePages(): iterable
    {
        yield 'symfony/http-foundation' => [Request::class];
        yield 'symfony/http-kernel' => [NotFoundHttpException::class];
        yield 'symfony/routing' => [UrlGeneratorInterface::class];
        yield 'symfony/security-csrf' => [CsrfTokenManagerInterface::class];
        yield 'symfony/security-core' => [TokenStorageInterface::class];
        yield 'twig/twig' => [AsTwigFunction::class];
        yield 'symfony/translation' => [Translator::class];
    }

    public function testTheFunctionsOfTheTemplates(): void
    {
        $extension = $this->load([])->getDefinition(CuratedListsExtension::class);

        self::assertEquals([new Reference(CuratedLists::class)], $extension->getArguments());
        self::assertSame(['twig.attribute_extension', 'twig.runtime'], array_keys($extension->getTags()));
    }

    public function testWithoutTheOptionalPackagesTheListsRemain(): void
    {
        hidden_classes([AsTwigFunction::class, GenerateSchemaEventArgs::class, PersonalDataEraser::class, Translator::class]);
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition(CuratedLists::class));

        foreach ([CuratedListsExtension::class, CuratedListsSchemaListener::class, CuratedListsPrivacy::class] as $optional) {
            self::assertFalse($container->hasDefinition($optional));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'unknown store' => [['store' => 'redis'], 'phil_curated_lists.store'];
        yield 'empty connection' => [['connection' => ''], 'phil_curated_lists.connection'];
        yield 'table with a capital' => [['table' => 'Lists'], 'A table name is up to 40'];
        yield 'table starting with a digit' => [['table' => '1lists'], 'A table name is up to 40'];
        yield 'table too long' => [['table' => str_repeat('a', 41)], 'A table name is up to 40'];
        yield 'table not a string' => [['table' => 12], 'A table name is up to 40'];
        yield 'table on two lines' => [['table' => "lists\n"], 'A table name is up to 40'];
        yield 'unknown policy' => [['contribution' => ['policy' => 'votes']], 'phil_curated_lists.contribution.policy'];
        yield 'trust without privilege' => [['contribution' => ['policy' => 'trust_privilege']], 'set "phil_curated_lists.contribution.privilege"'];
        yield 'blank privilege' => [['contribution' => ['policy' => 'trust_privilege', 'privilege' => ' ']], 'A privilege is a name of the trust ladder'];
        yield 'the pages without the presenter' => [['pages' => true], 'set "phil_curated_lists.item_presenter"'];
        yield 'no entry a page' => [['item_presenter' => 'app.item_presenter', 'pages' => ['per_page' => 0]], 'phil_curated_lists.pages.per_page'];
        yield 'too many entries a page' => [['item_presenter' => 'app.item_presenter', 'pages' => ['per_page' => 201]], 'phil_curated_lists.pages.per_page'];
        yield 'empty layout' => [['item_presenter' => 'app.item_presenter', 'pages' => ['layout' => '']], 'phil_curated_lists.pages.layout'];
        yield 'indexed neither true nor false' => [['item_presenter' => 'app.item_presenter', 'pages' => ['indexed' => 'some']], 'phil_curated_lists.pages.indexed'];
        yield 'privilege not a string' => [['contribution' => ['privilege' => 3]], 'A privilege is a name of the trust ladder'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheLongestTableNameIsOne(): void
    {
        $table = '_'.str_repeat('a', 39);

        self::assertSame($table, $this->load([['table' => $table]])->getDefinition(DbalCuratedListsStore::class)->getArgument(1));
    }

    public function testAPrivilegeWithoutTheOtherPoliciesIsIgnored(): void
    {
        self::assertSame(AnyMemberPolicy::class, (string) $this->load([['contribution' => ['policy' => 'any_member', 'privilege' => 'contribute']]])->getAlias(ContributionPolicyInterface::class));
    }

    public function testTrustLevelsWithoutTheirBundleStopTheBuild(): void
    {
        $container = $this->container(['store' => 'memory', 'contribution' => ['policy' => 'trust_privilege', 'privilege' => 'contribute']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The contribution policy "trust_privilege" of phil/curated-lists-bundle reads Phil\TrustLevels\TrustLevels: install and enable phil/trust-levels-bundle, or pick another "phil_curated_lists.contribution.policy".');

        $container->compile(true);
    }

    public function testTheTrustOfTheContributorIsRead(): void
    {
        $store = new InMemoryTrustStore();
        $clock = new MockClock('2026-12-10 09:30:00 UTC');
        $store->save(new TrustState('regular', 'member', $clock->now()));
        $trust = new TrustLevels(new TrustLadder([new Level('basic'), new Level('member', manual: true)], ['contribute' => 'member']), $store, $clock);

        $container = $this->container(['store' => 'memory', 'contribution' => ['policy' => 'trust_privilege', 'privilege' => 'contribute']]);
        $container->register(TrustLevels::class)->setSynthetic(true);
        $container->compile(true);
        $container->set(TrustLevels::class, $trust);

        $lists = $container->get(CuratedLists::class);
        self::assertInstanceOf(CuratedLists::class, $lists);
        $list = $lists->create('owner', new ListDefinition('Games', '', Access::Open));

        $lists->add('regular', $list->id, new ItemRef('game', 'g-1'));

        $this->expectException(ContributionRefused::class);
        $lists->add('newcomer', $list->id, new ItemRef('game', 'g-2'));
    }

    public function testTheServiceKeepsItsListsInTheTablesOfTheConnectionAndTellsTheEventDispatcher(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalCuratedListsStore($connection, 'club_list');

        foreach ($store->configureSchema($connection->createSchemaManager()->introspectSchema())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $events = new EventDispatcher();
        $created = [];
        $events->addListener(ListCreated::class, static function (ListCreated $event) use (&$created): void {
            $created[] = $event;
        });

        $container = $this->container(['connection' => 'community', 'table' => 'club_list', 'privacy' => false, 'item_presenter' => 'app.item_presenter']);
        $container->set('doctrine.dbal.community_connection', $connection);
        $container->register('app.item_presenter')->setSynthetic(true);
        // A service of the application, so that the optional reference finds it once the container is compiled.
        $container->register('event_dispatcher', EventDispatcher::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events);
        $container->set('app.item_presenter', new class implements ItemPresenterInterface {
            public function present(ItemRef $item): ItemView
            {
                return new ItemView('Game '.$item->id);
            }
        });

        $lists = $container->get(CuratedLists::class);
        self::assertInstanceOf(CuratedLists::class, $lists);
        $list = $lists->create('member-1', new ListDefinition('Games'));
        $lists->add('member-1', $list->id, new ItemRef('game', 'g-1'), 'Short and sharp');

        self::assertSame('Games', $connection->fetchOne('SELECT title FROM club_list'));
        self::assertSame('g-1', $connection->fetchOne('SELECT item_id FROM club_list_entry'));
        self::assertCount(1, $created);
        self::assertSame($list->id, $created[0]->list);

        $markdown = $container->get(MarkdownExport::class);
        self::assertInstanceOf(MarkdownExport::class, $markdown);
        self::assertSame("# Games\n\n- Game g\\-1 — Short and sharp\n", $markdown->render($lists->get('member-1', $list->id), $lists->entries('member-1', $list->id)));
    }

    public function testTheServiceRunsWithoutAnEventDispatcher(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);

        $lists = $container->get(CuratedLists::class);
        self::assertInstanceOf(CuratedLists::class, $lists);
        $list = $lists->create('member-1', new ListDefinition('Quiet'));

        self::assertSame($list->id, $lists->get('member-1', $list->id)->id);
    }

    /**
     * @param array<class-string, list<mixed>> $expected
     */
    private function assertControllers(array $expected, ContainerBuilder $container): void
    {
        foreach ($expected as $controller => $arguments) {
            $definition = $container->getDefinition($controller);
            self::assertEquals($arguments, $definition->getArguments(), $controller);
            self::assertTrue($definition->isPublic(), $controller);
            self::assertTrue($definition->hasTag('controller.service_arguments'), $controller);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $bundle = new PhilCuratedListsBundle();
        $container = new ContainerBuilder();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $container->registerExtension($extension);
        $container->loadFromExtension('phil_curated_lists', $config);

        $bundle->build($container);

        return $container;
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
        $extension = new PhilCuratedListsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
