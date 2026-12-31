<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit;

use Phil\DoctrineBehaviours\CorrectionWindow;
use Phil\DoctrineBehaviours\RefuseVersionRestore;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\ReadMarks;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Application\Votes;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Infrastructure\Console\MaintainCommand;
use Phil\ForumBundle\Infrastructure\Defaults\AllInteractions;
use Phil\ForumBundle\Infrastructure\Defaults\NoNewcomers;
use Phil\ForumBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Phil\ForumBundle\Infrastructure\Memory\InMemoryForumRepository;
use Phil\ForumBundle\Infrastructure\Policy\OpenForumPolicy;
use Phil\ForumBundle\Integration\Moderation\ForumPostTarget;
use Phil\ForumBundle\Integration\Moderation\ForumThreadTarget;
use Phil\ForumBundle\Integration\Privacy\ForumPrivacy;
use Phil\ForumBundle\Integration\TrustLevels\TrustLevelsNewcomers;
use Phil\ForumBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\ForumBundle\PhilForumBundle;
use Phil\ForumBundle\Tests\Unit\Fixture\Policy;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilForumBundle::class)]
final class PhilForumBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_forum.enabled'));
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_forum.enabled'));
        self::assertFalse($container->has(Forums::class));
        self::assertFalse($container->has(ForumRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_forum', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineForumRepository::class, (string) $container->getAlias(ForumRepositoryInterface::class));
        self::assertTrue($container->getAlias(ForumRepositoryInterface::class)->isPublic());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame('doctrine.orm.default_entity_manager', $this->reference($container->getDefinition(DoctrineForumRepository::class)->getArgument(0)));
        self::assertSame(OpenForumPolicy::class, (string) $container->getAlias(ForumPolicyInterface::class));
        self::assertSame([[], []], $container->getDefinition(OpenForumPolicy::class)->getArguments());
        self::assertSame(NoNewcomers::class, (string) $container->getAlias(NewcomersInterface::class));
        self::assertSame(AllInteractions::class, (string) $container->getAlias(InteractionsInterface::class));
        self::assertSame(Ranker::class, $container->getDefinition('phil_forum.ranker')->getClass());
        self::assertSame([3, 20, false], \array_slice($container->getDefinition(PostingRules::class)->getArguments(), 3));
        self::assertSame('deleted-member', $container->getDefinition(ForumMaintenance::class)->getArgument(3));
        self::assertFalse($container->has(ForumThreadTarget::class));
        self::assertFalse($container->has(ForumPostTarget::class));

        foreach ([Forums::class, Threads::class, Replies::class, Votes::class, Splits::class, ReadMarks::class, ForumPages::class, ForumMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        foreach ([ForumPolicyInterface::class, NewcomersInterface::class, InteractionsInterface::class] as $alias) {
            self::assertTrue($container->getAlias($alias)->isPublic(), $alias);
        }

        $events = $container->getDefinition(Threads::class)->getArgument(3);
        self::assertInstanceOf(Reference::class, $events);
        self::assertSame('event_dispatcher', (string) $events);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $events->getInvalidBehavior());
    }

    public function testEachServiceReceivesTheBoardAndTheClock(): void
    {
        $container = $this->load([]);

        foreach ([Votes::class, ReadMarks::class] as $service) {
            self::assertSame([Board::class, 'phil_forum.clock'], array_map($this->reference(...), $container->getDefinition($service)->getArguments()), $service);
        }

        self::assertSame([Board::class, 'phil_forum.clock', 'event_dispatcher'], array_map($this->reference(...), $container->getDefinition(Splits::class)->getArguments()));
    }

    public function testTheFormerTextsAndTheCorrections(): void
    {
        $container = $this->load([]);
        $repository = $container->getDefinition(DoctrineForumRepository::class)->getArguments();

        self::assertSame(['doctrine.orm.default_entity_manager', 'phil_forum.versions', 'phil_forum.version_store'], array_map($this->reference(...), $repository));
        self::assertSame([Versions::class, VersionStore::class], [$container->getDefinition('phil_forum.versions')->getClass(), $container->getDefinition('phil_forum.version_store')->getClass()]);
        self::assertSame(['doctrine.orm.default_entity_manager'], array_map($this->reference(...), $container->getDefinition('phil_forum.version_store')->getArguments()));
        [$manager, $clock, $guard] = $container->getDefinition('phil_forum.versions')->getArguments();
        self::assertSame(['doctrine.orm.default_entity_manager', 'phil_forum.clock'], [$this->reference($manager), $this->reference($clock)]);
        self::assertInstanceOf(Definition::class, $guard);
        self::assertSame(RefuseVersionRestore::class, $guard->getClass());
        self::assertFalse($container->has(ForumPrivacy::class));

        foreach ([[300, []], [0, [['correction_seconds' => 0]]], [86400, [['correction_seconds' => 86400]]]] as [$seconds, $configs]) {
            $window = $this->load($configs)->getDefinition(Board::class)->getArgument(3);
            self::assertInstanceOf(Definition::class, $window);
            self::assertSame([CorrectionWindow::class, [$seconds]], [$window->getClass(), $window->getArguments()]);
        }

        foreach ([-1, 86401] as $seconds) {
            try {
                $this->load([['correction_seconds' => $seconds]]);
                self::fail('A correction window lasts 0 to 86400 seconds.');
            } catch (InvalidConfigurationException $exception) {
                self::assertStringContainsString('correction_seconds', $exception->getMessage());
            }
        }
    }

    public function testTheRequestsOfPhilPrivacyBundleAreAnsweredWhenAsked(): void
    {
        $privacy = $this->load([['privacy' => true]])->getDefinition(ForumPrivacy::class);

        self::assertSame([ForumMaintenance::class], array_map($this->reference(...), $privacy->getArguments()));
        self::assertSame(['phil_privacy.eraser' => [[]], 'phil_privacy.exporter' => [[]]], $privacy->getTags());
    }

    public function testNoLimitAtAllIsAcceptedAndDoctrineIsNamedAStore(): void
    {
        $container = $this->load([['store' => 'doctrine', 'newcomers' => ['threads_per_day' => 0, 'replies_per_day' => 0]]]);

        self::assertSame([0, 0, false], \array_slice($container->getDefinition(PostingRules::class)->getArguments(), 3));
        self::assertSame(DoctrineForumRepository::class, (string) $container->getAlias(ForumRepositoryInterface::class));
    }

    public function testTheCommandIsRegistered(): void
    {
        $definition = $this->load([])->getDefinition(MaintainCommand::class);

        self::assertSame(ForumMaintenance::class, $this->reference($definition->getArgument(0)));
        self::assertSame([['command' => 'phil:forum:maintain', 'description' => MaintainCommand::DESCRIPTION]], $definition->getTag('console.command'));
    }

    public function testEveryOptionSet(): void
    {
        $container = $this->load([[
            'entity_manager' => 'forums',
            'moderators' => ['admin'],
            'forum_moderators' => ['course' => ['tutor']],
            'ranker' => 'app.ranker',
            'newcomers' => ['service' => 'app.newcomers', 'threads_per_day' => 0, 'replies_per_day' => 1000, 'links' => true],
            'user_blocks' => 'app.blocks',
            'moderation' => true,
            'stand_in' => 'ghost',
        ]]);

        self::assertSame('doctrine.orm.forums_entity_manager', $this->reference($container->getDefinition(DoctrineForumRepository::class)->getArgument(0)));
        self::assertSame([['admin'], ['course' => ['tutor']]], $container->getDefinition(OpenForumPolicy::class)->getArguments());
        self::assertSame('app.ranker', (string) $container->getAlias('phil_forum.ranker'));
        self::assertSame('app.newcomers', (string) $container->getAlias(NewcomersInterface::class));
        self::assertTrue($container->getAlias(NewcomersInterface::class)->isPublic());
        self::assertSame([0, 1000, true], \array_slice($container->getDefinition(PostingRules::class)->getArguments(), 3));
        self::assertSame(UserBlocksInteractions::class, (string) $container->getAlias(InteractionsInterface::class));
        self::assertTrue($container->getAlias(InteractionsInterface::class)->isPublic());
        self::assertSame('app.blocks', $this->reference($container->getDefinition(UserBlocksInteractions::class)->getArgument(0)));
        self::assertSame('ghost', $container->getDefinition(ForumMaintenance::class)->getArgument(3));

        $threads = $container->getDefinition(ForumThreadTarget::class);
        self::assertTrue($threads->isAutoconfigured());
        self::assertSame([ForumRepositoryInterface::class, Threads::class, ForumPostTarget::class], array_map($this->reference(...), $threads->getArguments()));
        $posts = $container->getDefinition(ForumPostTarget::class);
        self::assertTrue($posts->isAutoconfigured());
        self::assertSame([ForumRepositoryInterface::class, Replies::class], array_map($this->reference(...), $posts->getArguments()));
    }

    public function testAPolicyOfTheApplication(): void
    {
        $container = $this->load([['policy' => 'app.policy']]);

        self::assertSame('app.policy', (string) $container->getAlias(ForumPolicyInterface::class));
        self::assertTrue($container->getAlias(ForumPolicyInterface::class)->isPublic());
        self::assertFalse($container->has(OpenForumPolicy::class));
    }

    public function testTheNewAccountsByTrustLevel(): void
    {
        $container = $this->load([['newcomers' => ['trust_levels' => 'app.trust']]]);

        self::assertSame(TrustLevelsNewcomers::class, (string) $container->getAlias(NewcomersInterface::class));
        self::assertTrue($container->getAlias(NewcomersInterface::class)->isPublic());
        $definition = $container->getDefinition(TrustLevelsNewcomers::class);
        self::assertSame('app.trust', $this->reference($definition->getArgument(0)));
        self::assertSame('post_links', $definition->getArgument(1));

        $custom = $this->load([['newcomers' => ['trust_levels' => 'app.trust', 'privilege' => 'create_group']]]);
        self::assertSame('create_group', $custom->getDefinition(TrustLevelsNewcomers::class)->getArgument(1));
    }

    public function testTheNewAccountsComeFromOneSource(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Name newcomers.service or newcomers.trust_levels, not both.');

        $this->load([['newcomers' => ['service' => 'app.newcomers', 'trust_levels' => 'app.trust']]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'unknown store' => [['store' => 'redis']];
        yield 'empty entity manager' => [['entity_manager' => '']];
        yield 'too many threads' => [['newcomers' => ['threads_per_day' => 1001]]];
        yield 'negative threads' => [['newcomers' => ['threads_per_day' => -1]]];
        yield 'too many replies' => [['newcomers' => ['replies_per_day' => 1001]]];
        yield 'negative replies' => [['newcomers' => ['replies_per_day' => -1]]];
        yield 'empty privilege' => [['newcomers' => ['trust_levels' => 'app.trust', 'privilege' => '']]];
        yield 'empty stand-in' => [['stand_in' => '']];
        yield 'empty moderator' => [['moderators' => ['']]];
        yield 'empty forum moderator' => [['forum_moderators' => ['course' => ['']]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAnInvalidConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheServicesWorkTogetherOverTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory', 'moderators' => ['mod']]]);
        self::assertSame(InMemoryForumRepository::class, (string) $container->getAlias(ForumRepositoryInterface::class));
        self::assertFalse($container->has(DoctrineForumRepository::class));
        self::assertFalse($container->has(BinaryKeysListener::class));
        $container->compile(true);

        $forums = $container->get(Forums::class);
        self::assertInstanceOf(Forums::class, $forums);
        $forums->create('general', 'General');
        $threads = $container->get(Threads::class);
        self::assertInstanceOf(Threads::class, $threads);
        $thread = $threads->start('ana', 'general', 'Hello', null, 'Text.');
        $replies = $container->get(Replies::class);
        self::assertInstanceOf(Replies::class, $replies);
        $replies->reply($thread->id(), 'bob', 'A reply.');
        self::assertTrue($threads->pin($thread->id(), 'mod')->isPinned());

        $pages = $container->get(ForumPages::class);
        self::assertInstanceOf(ForumPages::class, $pages);
        self::assertCount(1, $pages->page($thread->id())->posts);
    }

    public function testThePolicyOfTheApplicationIsUsed(): void
    {
        $container = $this->load([['store' => 'memory', 'policy' => Policy::class]]);
        $container->register(Policy::class, Policy::class);
        $container->compile(true);

        $forums = $container->get(Forums::class);
        self::assertInstanceOf(Forums::class, $forums);
        $forums->create('general', 'General');
        $threads = $container->get(Threads::class);
        self::assertInstanceOf(Threads::class, $threads);
        $thread = $threads->start('ana', 'general', 'Hello', null, 'Text.');
        self::assertTrue($threads->pin($thread->id(), 'mod')->isPinned());
    }

    public function testTheEntitiesAreMappedWhenDoctrineIsThere(): void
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

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        $config = $container->getExtensionConfig('doctrine');
        self::assertCount(1, $config);
        self::assertSame(['orm' => ['mappings' => [
            'PhilForumBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => \dirname((string) new ReflectionClass(PhilForumBundle::class)->getFileName()).'/Domain/Model',
                'prefix' => 'Phil\ForumBundle\Domain\Model',
            ],
            'PhilDoctrineBehaviours' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => \dirname((string) new ReflectionClass(RecordVersion::class)->getFileName()),
                'prefix' => 'Phil\DoctrineBehaviours\Version',
            ],
        ]]], $config[0]);
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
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
        $extension = new PhilForumBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $argument): string
    {
        self::assertInstanceOf(Reference::class, $argument);

        return (string) $argument;
    }
}
