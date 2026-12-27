<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit;

use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Http\GroupsController;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy;
use Phil\GroupsBundle\Infrastructure\Privacy\GroupsPrivacy;
use Phil\GroupsBundle\PhilGroupsBundle;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilGroupsBundle::class)]
final class PhilGroupsBundleTest extends TestCase
{
    use AssertsThrown;

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_groups.enabled'));
        self::assertTrue($container->hasDefinition(Groups::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_groups.enabled'));
        self::assertFalse($container->hasDefinition(Groups::class));
        self::assertFalse($container->hasAlias(GroupRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_groups', $this->extension()->getAlias());
    }

    public function testDoctrineByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineGroupRepository::class, (string) $container->getAlias(GroupRepositoryInterface::class));
        self::assertSame(DoctrineMeetingRepository::class, (string) $container->getAlias(MeetingRepositoryInterface::class));
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineGroupRepository::class)->getArguments());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineMeetingRepository::class)->getArguments());
        self::assertTrue($container->getAlias(GroupRepositoryInterface::class)->isPublic());
        self::assertTrue($container->getAlias(MeetingRepositoryInterface::class)->isPublic());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
    }

    public function testDoctrineWhenAskedFor(): void
    {
        $container = $this->load([['store' => 'doctrine']]);

        self::assertSame(DoctrineGroupRepository::class, (string) $container->getAlias(GroupRepositoryInterface::class));
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(GroupsPrivacy::class);

        self::assertEquals([new Reference(Groups::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testAnotherEntityManager(): void
    {
        $container = $this->load([['entity_manager' => 'community']]);

        self::assertEquals([new Reference('doctrine.orm.community_entity_manager')], $container->getDefinition(DoctrineGroupRepository::class)->getArguments());
    }

    public function testTheTrustLevelDecidesByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(TrustLevelCreationPolicy::class, (string) $container->getAlias(GroupCreationPolicyInterface::class));
        self::assertEquals([new Reference(TrustLevels::class), 'create_group'], $container->getDefinition(TrustLevelCreationPolicy::class)->getArguments());
        self::assertTrue($container->getAlias(GroupCreationPolicyInterface::class)->isPublic());
    }

    public function testAnotherPrivilegeAndTrustService(): void
    {
        $container = $this->load([['creation' => ['privilege' => 'host_groups', 'trust_levels' => 'app.trust']]]);

        self::assertEquals([new Reference('app.trust'), 'host_groups'], $container->getDefinition(TrustLevelCreationPolicy::class)->getArguments());
    }

    public function testNoPrivilegeOpensTheCreation(): void
    {
        $container = $this->load([['creation' => ['privilege' => null]]]);

        self::assertSame(OpenCreationPolicy::class, (string) $container->getAlias(GroupCreationPolicyInterface::class));
        self::assertTrue($container->hasDefinition(OpenCreationPolicy::class));
        self::assertFalse($container->hasDefinition(TrustLevelCreationPolicy::class));
        self::assertTrue($container->getAlias(GroupCreationPolicyInterface::class)->isPublic());
    }

    public function testAPolicyOfTheApplication(): void
    {
        $container = $this->load([['creation' => ['policy' => 'app.policy']]]);

        self::assertSame('app.policy', (string) $container->getAlias(GroupCreationPolicyInterface::class));
        self::assertFalse($container->hasDefinition(TrustLevelCreationPolicy::class));
        self::assertFalse($container->hasDefinition(OpenCreationPolicy::class));
        self::assertTrue($container->getAlias(GroupCreationPolicyInterface::class)->isPublic());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'a bad privilege' => [['creation' => ['privilege' => 'Create group']]];
        yield 'a privilege that is no text' => [['creation' => ['privilege' => 12]]];
        yield 'a bad module' => [['default_modules' => ['Meetings']]];
        yield 'a module that is no text' => [['default_modules' => [true]]];
        yield 'an unknown store' => [['store' => 'redis']];
        yield 'no entity manager' => [['entity_manager' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheServicesWorkOverMemory(): void
    {
        $container = $this->load([['store' => 'memory', 'default_modules' => [GroupModules::MEETINGS], 'spaces' => 'app.spaces']]);
        $levels = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new MockClock());
        $levels->grant('ana', 'member', 'staff', 'Known.');

        $container->set(TrustLevels::class, $levels);
        $container->set('app.spaces', new Spaces(new ModuleRegistry([GroupModules::meetings()]), new InMemorySpaceStore()));
        $container->register('event_dispatcher')->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events = new RecordingDispatcher());

        self::assertInstanceOf(InMemoryGroupRepository::class, $container->get(GroupRepositoryInterface::class));
        self::assertInstanceOf(InMemoryMeetingRepository::class, $container->get(MeetingRepositoryInterface::class));
        self::assertFalse($container->has(BinaryKeysListener::class));
        $groups = $container->get(Groups::class);
        self::assertInstanceOf(Groups::class, $groups);
        $group = $groups->create('ana', 'chess', 'Chess');
        self::assertTrue($groups->allows($group->id(), 'ana', GroupModules::MANAGE_MEETINGS));
        self::assertCount(1, $events->all());
        self::assertInstanceOf(Meetings::class, $container->get(Meetings::class));
        $pages = $container->get(GroupPages::class);
        self::assertInstanceOf(GroupPages::class, $pages);
        self::assertSame($group, $pages->page('chess', null)->group);

        self::assertThrown(ActionNotAllowed::class, 'Creating a group opens at the trust level "member".', static fn (): Group => $groups->create('bo', 'go', 'Go'));
    }

    public function testThePagesAreServedWithTwigAndSecurity(): void
    {
        $container = $this->load([], ['TwigBundle' => 'Twig', 'SecurityBundle' => 'Security', 'FrameworkBundle' => 'Framework']);
        $controller = $container->getDefinition(GroupsController::class);

        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(Groups::class),
            new Reference(GroupPages::class),
            new Reference('twig'),
            new Reference('security.token_storage'),
            new Reference('security.csrf.token_manager'),
            new Reference('router'),
            PhilGroupsBundle::DEFAULT_LAYOUT,
        ], $controller->getArguments());
        self::assertSame('app/layout.html.twig', $this->load([['pages' => ['layout' => 'app/layout.html.twig']]], ['TwigBundle' => 'Twig', 'SecurityBundle' => 'Security'])->getDefinition(GroupsController::class)->getArgument(6));
    }

    public function testThePagesNeedBothBundlesAndCanBeDisabled(): void
    {
        self::assertFalse($this->load([])->hasDefinition(GroupsController::class));
        self::assertFalse($this->load([], ['TwigBundle' => 'Twig'])->hasDefinition(GroupsController::class));
        self::assertFalse($this->load([], ['SecurityBundle' => 'Security'])->hasDefinition(GroupsController::class));
        self::assertFalse($this->load([['pages' => false]], ['TwigBundle' => 'Twig', 'SecurityBundle' => 'Security'])->hasDefinition(GroupsController::class));
        self::assertTrue($this->load([['pages' => true]], ['TwigBundle' => 'Twig', 'SecurityBundle' => 'Security'])->hasDefinition(GroupsController::class));
    }

    public function testThePagesHaveALayout(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['pages' => ['layout' => '']]]);
    }

    public function testTheEventsAreOptional(): void
    {
        $container = $this->load([['store' => 'memory', 'creation' => ['privilege' => null]]]);
        $container->set(Spaces::class, new Spaces(new ModuleRegistry([]), new InMemorySpaceStore()));
        $container->compile(true);

        $groups = $container->get(Groups::class);
        self::assertInstanceOf(Groups::class, $groups);
        self::assertSame('ana', $groups->create('ana', 'chess', 'Chess')->createdBy());
    }

    public function testTheMappingIsPrependedForDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $bundle = new PhilGroupsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilGroupsBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\GroupsBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testNothingIsPrependedWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = new PhilGroupsBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    public function testTheServices(): void
    {
        $container = $this->load([['default_modules' => ['forum', 'meetings']]]);
        $groups = $container->getDefinition(Groups::class);

        self::assertTrue($groups->isPublic());
        self::assertTrue($container->getDefinition(Meetings::class)->isPublic());
        self::assertTrue($container->getDefinition(GroupPages::class)->isPublic());
        self::assertSame(['forum', 'meetings'], $groups->getArgument(6));
        self::assertEquals(new Reference(Spaces::class), $groups->getArgument(2));
        self::assertEquals(new Reference(Spaces::class), $container->getDefinition(GroupPages::class)->getArgument(1));
        self::assertInstanceOf(Definition::class, $container->getDefinition('phil_groups.clock'));
        self::assertEquals(new Reference(Groups::class), $container->getDefinition(Meetings::class)->getArgument(2));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>|null $bundles the kernel.bundles parameter, absent when null
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilGroupsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
