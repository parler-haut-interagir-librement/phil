<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\DataTableExport\Csv\CsvWriter;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\Event\ListCreated;
use Phil\UserLists\Exception\MemberRefused;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\AllMembershipRules;
use Phil\UserListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;
use Phil\UserListsBundle\Application\FollowedPolicy;
use Phil\UserListsBundle\Application\ListChoices;
use Phil\UserListsBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Doctrine\UserListsSchemaListener;
use Phil\UserListsBundle\Infrastructure\Http\AddToListsController;
use Phil\UserListsBundle\Infrastructure\Http\ExportController;
use Phil\UserListsBundle\Infrastructure\Http\ListController;
use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;
use Phil\UserListsBundle\Infrastructure\Http\ListsController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Infrastructure\Policy\NotBlockedPolicy;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use Phil\UserListsBundle\Infrastructure\Security\CurrentMember;
use Phil\UserListsBundle\Infrastructure\Twig\UserListsExtension;
use Phil\UserListsBundle\PhilUserListsBundle;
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

use function Phil\UserListsBundle\hidden_classes;

require_once __DIR__.'/Fixture/class_exists.php';

#[CoversClass(PhilUserListsBundle::class)]
#[CoversClass(RequirementsPass::class)]
final class PhilUserListsBundleTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        hidden_classes([]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_user_lists', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_user_lists.enabled'));
        self::assertFalse($container->hasDefinition(UserLists::class));
        self::assertFalse($container->hasAlias(UserListsStoreInterface::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_user_lists.enabled'));
        self::assertTrue($container->getDefinition(UserLists::class)->isPublic());
        self::assertSame(DbalUserListsStore::class, (string) $container->getAlias(UserListsStoreInterface::class));
        self::assertTrue($container->getAlias(UserListsStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), DbalUserListsStore::TABLE], $container->getDefinition(DbalUserListsStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(UserListsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), new Reference(DbalUserListsStore::class)], $container->getDefinition(UserListsSchemaListener::class)->getArguments());
        self::assertEquals(new Reference(MembershipPolicyInterface::class), $container->getDefinition(UserLists::class)->getArgument(3));
        self::assertSame([['rule' => 'not_blocked', 'service' => UserBlocks::class, 'package' => 'phil/user-blocks-bundle', 'optional' => true]], $container->getDefinition(NotBlockedPolicy::class)->getTag(RequirementsPass::RULE_TAG));

        $privacy = $container->getDefinition(UserListsPrivacy::class);
        self::assertEquals([new Reference(UserLists::class), DbalUserListsStore::TABLE, new Reference(ListPresence::class)], $privacy->getArguments());
        self::assertTrue($privacy->hasTag('phil_privacy.exporter'));
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), DbalUserListsStore::TABLE], $container->getDefinition(ListPresence::class)->getArguments());

        $twig = $container->getDefinition(UserListsExtension::class);
        self::assertEquals([new Reference(UserLists::class)], $twig->getArguments());
        self::assertSame(['twig.attribute_extension', 'twig.runtime'], array_keys($twig->getTags()));

        foreach ([Pages::class, CurrentMemberInterface::class, ListsController::class, 'phil_user_lists.csv_writer'] as $page) {
            self::assertFalse($container->has($page), 'The pages are off until the application turns them on.');
        }
    }

    public function testThePagesOnTheirOwn(): void
    {
        $container = $this->load([['pages' => true]]);

        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(CurrentMember::class)->getArguments());
        self::assertSame(CurrentMember::class, (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertEquals([new Reference(UserLists::class), new Reference(CurrentMemberInterface::class), new Reference('security.csrf.token_manager'), new Reference('twig'), new Reference('router'), '@PhilUserLists/layout.html.twig', null], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([new Reference(UserLists::class)], $container->getDefinition(ListChoices::class)->getArguments());

        $lists = new Reference(UserLists::class);
        $pages = new Reference(Pages::class);
        $csv = new Reference('phil_user_lists.csv_writer');
        self::assertSame(CsvWriter::class, $container->getDefinition('phil_user_lists.csv_writer')->getClass());
        $this->assertControllers([
            ListsController::class => [$lists, $pages, false],
            ListController::class => [$lists, $pages, false, true, 50],
            AddToListsController::class => [$lists, new Reference(ListChoices::class), $pages],
            ListFeedController::class => [$lists, $pages, 50, null],
            ExportController::class => [$lists, $pages, $csv],
        ], $container);
    }

    public function testThePagesWithTheServicesOfTheApplication(): void
    {
        hidden_classes([CsvWriter::class]);
        $container = $this->load([['pages' => ['layout' => 'base.html.twig', 'current_member' => 'app.member', 'directory' => 'app.directory', 'feed' => 'app.feed', 'per_page' => 200]]]);

        self::assertFalse($container->hasDefinition(CurrentMember::class));
        self::assertSame('app.member', (string) $container->getAlias(CurrentMemberInterface::class));
        self::assertSame('base.html.twig', $container->getDefinition(Pages::class)->getArgument(5));
        self::assertEquals(new Reference('app.directory'), $container->getDefinition(Pages::class)->getArgument(6));
        self::assertFalse($container->hasDefinition('phil_user_lists.csv_writer'));

        $lists = new Reference(UserLists::class);
        $pages = new Reference(Pages::class);
        $this->assertControllers([
            ListsController::class => [$lists, $pages, true],
            ListController::class => [$lists, $pages, true, false, 200],
            ListFeedController::class => [$lists, $pages, 200, new Reference('app.feed')],
            ExportController::class => [$lists, $pages, null],
        ], $container);
    }

    public function testAPageOfOneMember(): void
    {
        self::assertSame(1, $this->load([['pages' => ['per_page' => 1]]])->getDefinition(ListController::class)->getArgument(4));
    }

    /**
     * @param class-string $missing
     */
    #[DataProvider('componentsOfThePages')]
    public function testThePagesStopTheBuildWithoutAComponentTheyNeed(string $missing): void
    {
        hidden_classes([$missing]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('symfony/security-csrf, symfony/translation and symfony/twig-bundle: install them, or turn "phil_user_lists.pages" off.');

        $this->load([['pages' => true]]);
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

    public function testWithoutTheOptionalPackagesTheListsRemain(): void
    {
        hidden_classes([AsTwigFunction::class, GenerateSchemaEventArgs::class, PersonalDataEraser::class, Translator::class]);
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition(UserLists::class));

        foreach ([UserListsExtension::class, UserListsSchemaListener::class, UserListsPrivacy::class, ListPresence::class] as $optional) {
            self::assertFalse($container->hasDefinition($optional));
        }
    }

    public function testTheDoctrineStoreCanBeNamed(): void
    {
        self::assertSame(DbalUserListsStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(UserListsStoreInterface::class));
    }

    public function testTheConnectionAndTheTable(): void
    {
        $container = $this->load([['connection' => 'community', 'table' => 'club_list']]);

        self::assertEquals([new Reference('doctrine.dbal.community_connection'), 'club_list'], $container->getDefinition(DbalUserListsStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'community']], $container->getDefinition(UserListsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('club_list', $container->getDefinition(UserListsPrivacy::class)->getArgument(1));
        self::assertEquals([new Reference('doctrine.dbal.community_connection'), 'club_list'], $container->getDefinition(ListPresence::class)->getArguments());
    }

    public function testTheStoreInMemoryForTests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryUserListsStore::class, (string) $container->getAlias(UserListsStoreInterface::class));
        self::assertTrue($container->getAlias(UserListsStoreInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DbalUserListsStore::class));
        self::assertFalse($container->hasDefinition(UserListsSchemaListener::class));
        self::assertFalse($container->hasDefinition(UserListsPrivacy::class), 'The privacy requests name the tables of the Doctrine store.');
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => false]])->hasDefinition(UserListsPrivacy::class));
    }

    public function testTheRulesAreReadTogether(): void
    {
        $container = $this->load([['membership' => ['rules' => ['not_blocked', 'not_blocked']]]]);

        self::assertEquals(new Reference(MembershipPolicyInterface::class), $container->getDefinition(UserLists::class)->getArgument(3));
        self::assertSame(AllMembershipRules::class, (string) $container->getAlias(MembershipPolicyInterface::class));
        self::assertEquals([new Reference(NotBlockedPolicy::class)], $container->getDefinition(AllMembershipRules::class)->getArguments(), 'A rule named twice is read once.');
        self::assertEquals([new Reference(UserBlocks::class)], $container->getDefinition(NotBlockedPolicy::class)->getArguments());
        self::assertSame([['rule' => 'not_blocked', 'service' => UserBlocks::class, 'package' => 'phil/user-blocks-bundle', 'optional' => false]], $container->getDefinition(NotBlockedPolicy::class)->getTag(RequirementsPass::RULE_TAG));
    }

    public function testThePolicyOfTheApplicationReplacesTheRules(): void
    {
        $container = $this->load([['membership' => ['rules' => ['not_blocked'], 'policy' => 'app.list_policy']]]);

        self::assertSame('app.list_policy', (string) $container->getAlias(MembershipPolicyInterface::class));
        self::assertEquals(new Reference(MembershipPolicyInterface::class), $container->getDefinition(UserLists::class)->getArgument(3));
        self::assertFalse($container->hasDefinition(NotBlockedPolicy::class));
        self::assertFalse($container->hasDefinition(AllMembershipRules::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'unknown store' => [['store' => 'redis'], 'phil_user_lists.store'];
        yield 'empty connection' => [['connection' => ''], 'phil_user_lists.connection'];
        yield 'table with a capital' => [['table' => 'Lists'], 'A table name is up to 40'];
        yield 'table starting with a digit' => [['table' => '1lists'], 'A table name is up to 40'];
        yield 'table too long' => [['table' => str_repeat('a', 41)], 'A table name is up to 40'];
        yield 'table not a string' => [['table' => 12], 'A table name is up to 40'];
        yield 'table on two lines' => [['table' => "lists\n"], 'A table name is up to 40'];
        yield 'the rule "followed" without its service' => [['membership' => ['rules' => ['default', 'followed']]], 'The rule "followed" reads a service: name it in "followed_members"'];
        yield 'no member a page' => [['pages' => ['per_page' => 0]], 'phil_user_lists.pages.per_page'];
        yield 'too many members a page' => [['pages' => ['per_page' => 201]], 'phil_user_lists.pages.per_page'];
        yield 'empty layout' => [['pages' => ['layout' => '']], 'phil_user_lists.pages.layout'];
        yield 'unknown rule' => [['membership' => ['rules' => ['friends']]], 'phil_user_lists.membership.rules'];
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

        self::assertSame($table, $this->load([['table' => $table]])->getDefinition(DbalUserListsStore::class)->getArgument(1));
    }

    public function testAnyoneWithoutARule(): void
    {
        $container = $this->load([['membership' => ['rules' => []]]]);

        self::assertNull($container->getDefinition(UserLists::class)->getArgument(3));
        self::assertFalse($container->hasAlias(MembershipPolicyInterface::class));
    }

    public function testTheServiceOfARuleNobodyNamedIsLeftAlone(): void
    {
        $container = $this->load([['membership' => ['followed_members' => 'app.followed']]]);

        self::assertFalse($container->hasDefinition(FollowedPolicy::class));
        self::assertEquals([new Reference(NotBlockedPolicy::class)], $container->getDefinition(AllMembershipRules::class)->getArguments());
    }

    public function testAPolicyNeedsNoServiceForTheRulesItReplaces(): void
    {
        $container = $this->load([['membership' => ['rules' => ['followed'], 'policy' => 'app.list_policy']]]);

        self::assertSame('app.list_policy', (string) $container->getAlias(MembershipPolicyInterface::class));
    }

    public function testTheDefaultRuleLeavesWithoutItsBundleAndTheOthersStay(): void
    {
        $container = $this->container(['store' => 'memory', 'membership' => ['rules' => ['default', 'followed'], 'followed_members' => 'app.followed']]);
        $container->register('app.followed', FollowedMembersInterface::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('app.followed', $this->following('bob'));

        $lists = $this->lists($container);
        $list = $lists->create('ada', new ListDefinition('Friends'));
        self::assertTrue($lists->add('ada', $list->id, 'bob'));

        $this->expectException(MemberRefused::class);
        $lists->add('ada', $list->id, 'cleo');
    }

    public function testTheDefaultRuleAloneLetsAnyoneInWithoutItsBundle(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);

        $lists = $this->lists($container);

        self::assertTrue($lists->add('ada', $lists->create('ada', new ListDefinition('Friends'))->id, 'anyone'));
    }

    public function testEveryRuleNamedIsReadInItsOrder(): void
    {
        $container = $this->container(['store' => 'memory', 'membership' => ['rules' => ['default', 'followed'], 'followed_members' => 'app.followed']]);
        self::assertEquals([new Reference(NotBlockedPolicy::class), new Reference(FollowedPolicy::class)], $this->load([['membership' => ['rules' => ['default', 'followed'], 'followed_members' => 'app.followed']]])->getDefinition(AllMembershipRules::class)->getArguments());

        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock());
        $blocks->block('foe', 'ada');
        $container->register(UserBlocks::class)->setSynthetic(true);
        $container->register('app.followed', FollowedMembersInterface::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set(UserBlocks::class, $blocks);
        $container->set('app.followed', $this->following('bob', 'foe'));

        $lists = $this->lists($container);
        $list = $lists->create('ada', new ListDefinition('Friends'));
        self::assertTrue($lists->add('ada', $list->id, 'bob'));

        $this->expectException(MemberRefused::class);
        $lists->add('ada', $list->id, 'foe');
    }

    /**
     * @param list<string> $rules
     */
    #[TestWith([['not_blocked']])]
    #[TestWith([['default', 'not_blocked']])]
    #[TestWith([['not_blocked', 'default']])]
    public function testARuleWithoutItsBundleStopsTheBuild(array $rules): void
    {
        $container = $this->container(['store' => 'memory', 'membership' => ['rules' => $rules]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The membership rule "not_blocked" of phil/user-lists-bundle reads Phil\UserBlocks\UserBlocks: install and enable phil/user-blocks-bundle, or take the rule out of "phil_user_lists.membership.rules".');

        $container->compile(true);
    }

    public function testTheRuleRefusesWhomItRefuses(): void
    {
        $container = $this->container(['store' => 'memory', 'membership' => ['rules' => ['not_blocked']]]);
        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock());
        $container->register(UserBlocks::class)->setSynthetic(true);
        $container->compile(true);
        $container->set(UserBlocks::class, $blocks);

        $lists = $container->get(UserLists::class);
        self::assertInstanceOf(UserLists::class, $lists);
        $list = $lists->create('owner', new ListDefinition('Table'));
        $blocks->block('foe', 'owner');

        self::assertTrue($lists->add('owner', $list->id, 'friend'));

        $this->expectException(MemberRefused::class);
        $lists->add('owner', $list->id, 'foe');
    }

    public function testTheServiceKeepsItsListsInTheTablesOfTheConnectionAndTellsTheEventDispatcher(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalUserListsStore($connection, 'club_list');

        foreach ($store->configureSchema($connection->createSchemaManager()->introspectSchema())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $events = new EventDispatcher();
        $created = [];
        $events->addListener(ListCreated::class, static function (ListCreated $event) use (&$created): void {
            $created[] = $event;
        });

        $container = $this->container(['connection' => 'community', 'table' => 'club_list', 'privacy' => false]);
        $container->set('doctrine.dbal.community_connection', $connection);
        // A service of the application, so that the optional reference finds it once the container is compiled.
        $container->register('event_dispatcher', EventDispatcher::class)->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events);

        $lists = $container->get(UserLists::class);
        self::assertInstanceOf(UserLists::class, $lists);
        $list = $lists->create('member-1', new ListDefinition('Players'));
        $lists->add('member-1', $list->id, 'member-2');

        self::assertSame(['member-2'], $lists->members('member-1', $list->id));
        self::assertSame('Players', $connection->fetchOne('SELECT title FROM club_list'));
        self::assertSame('member-2', $connection->fetchOne('SELECT member_id FROM club_list_member'));
        self::assertCount(1, $created);
        self::assertSame($list->id, $created[0]->list);
    }

    public function testTheServiceRunsWithoutAnEventDispatcher(): void
    {
        $container = $this->container(['store' => 'memory']);
        $container->compile(true);

        $lists = $container->get(UserLists::class);
        self::assertInstanceOf(UserLists::class, $lists);
        $list = $lists->create('member-1', new ListDefinition('Quiet'));

        self::assertSame([$list->id], array_map(static fn (UserList $found): string => $found->id, $lists->listsOf('member-1')));
    }

    public function testEveryServiceARuleReadsIsLookedFor(): void
    {
        $container = new ContainerBuilder();
        $container->register('here');
        $container->register('rule')
            ->addTag(RequirementsPass::RULE_TAG, ['rule' => 'first', 'service' => 'here', 'package' => 'phil/here', 'optional' => false])
            ->addTag(RequirementsPass::RULE_TAG, ['rule' => 'second', 'service' => 'away', 'package' => 'phil/away', 'optional' => false]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The membership rule "second" of phil/user-lists-bundle reads away: install and enable phil/away');

        new RequirementsPass()->process($container);
    }

    public function testTheDefaultRuleIsRemovedWithItsReference(): void
    {
        $container = $this->load([]);
        new RequirementsPass()->process($container);

        self::assertFalse($container->hasDefinition(NotBlockedPolicy::class));
        self::assertSame([], $container->getDefinition(AllMembershipRules::class)->getArguments());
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

    private function following(string ...$members): FollowedMembersInterface
    {
        $followed = self::createStub(FollowedMembersInterface::class);
        $followed->method('follows')->willReturnCallback(static fn (string $follower, string $member): bool => 'ada' === $follower && \in_array($member, $members, true));

        return $followed;
    }

    private function lists(ContainerBuilder $container): UserLists
    {
        $lists = $container->get(UserLists::class);
        self::assertInstanceOf(UserLists::class, $lists);

        return $lists;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $bundle = new PhilUserListsBundle();
        $container = new ContainerBuilder();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $container->registerExtension($extension);
        $container->loadFromExtension('phil_user_lists', $config);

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
        $extension = new PhilUserListsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
