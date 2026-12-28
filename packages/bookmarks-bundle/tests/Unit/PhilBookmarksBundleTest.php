<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit;

use Phil\BookmarksBundle\Application\BookmarkFiles;
use Phil\BookmarksBundle\Application\BookmarkLists;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Application\Reminders;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Console\RemindCommand;
use Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use Phil\BookmarksBundle\Infrastructure\Links\LinkTargets;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy;
use Phil\BookmarksBundle\Infrastructure\Privacy\BookmarksPrivacy;
use Phil\BookmarksBundle\PhilBookmarksBundle;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\RulesPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilBookmarksBundle::class)]
final class PhilBookmarksBundleTest extends TestCase
{
    use AssertsThrown;

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_bookmarks.enabled'));

        foreach ([Bookmarks::class, BookmarkLists::class, Reminders::class, BookmarkMaintenance::class, BookmarkFiles::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_bookmarks.enabled'));
        self::assertFalse($container->hasDefinition(Bookmarks::class));
        self::assertFalse($container->hasAlias(BookmarkRepositoryInterface::class));
        self::assertFalse($container->hasDefinition(RemindCommand::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_bookmarks', $this->extension()->getAlias());
    }

    public function testDoctrineAndTheOpenPolicyByDefault(): void
    {
        $container = $this->load([]);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $repository = new Reference(BookmarkRepositoryInterface::class);
        $policy = new Reference(TargetPolicyInterface::class);
        $clock = new Reference('phil_bookmarks.clock');

        self::assertSame(DoctrineBookmarkRepository::class, (string) $container->getAlias(BookmarkRepositoryInterface::class));
        self::assertTrue($container->getAlias(BookmarkRepositoryInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineBookmarkRepository::class)->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertFalse($container->hasDefinition(InMemoryBookmarkRepository::class));
        self::assertSame(OpenTargetPolicy::class, (string) $container->getAlias(TargetPolicyInterface::class));
        self::assertTrue($container->hasDefinition(OpenTargetPolicy::class));
        self::assertTrue($container->getAlias(TargetPolicyInterface::class)->isPublic());
        self::assertEquals([$repository, $policy, $clock, $events, [], Bookmarks::DEFAULT_MAX_BOOKMARKS], $container->getDefinition(Bookmarks::class)->getArguments());
        self::assertEquals([$repository, $policy, $clock, BookmarkLists::DEFAULT_MAX_LISTS], $container->getDefinition(BookmarkLists::class)->getArguments());
        self::assertEquals([$repository, $clock, $events], $container->getDefinition(Reminders::class)->getArguments());
        self::assertEquals([$repository, $clock], $container->getDefinition(BookmarkMaintenance::class)->getArguments());
        self::assertSame(LinkTargets::class, (string) $container->getAlias(TargetLinksInterface::class));
        self::assertTrue($container->getAlias(TargetLinksInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(LinkTargets::class));
        self::assertEquals([new Reference(Bookmarks::class), new Reference(BookmarkLists::class), $repository, new Reference(TargetLinksInterface::class)], $container->getDefinition(BookmarkFiles::class)->getArguments());
        self::assertEquals([new Reference(Reminders::class)], $container->getDefinition(RemindCommand::class)->getArguments());
        self::assertSame([['command' => RemindCommand::NAME, 'description' => RemindCommand::DESCRIPTION]], $container->getDefinition(RemindCommand::class)->getTag('console.command'));
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(BookmarksPrivacy::class);

        self::assertEquals([new Reference(BookmarkMaintenance::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testEveryOption(): void
    {
        $container = $this->load([[
            'store' => 'memory',
            'policy' => 'app.policy',
            'links' => 'app.links',
            'target_types' => ['lesson', 'wiki.page'],
            'max_bookmarks_per_member' => 10,
            'max_lists_per_member' => 2,
        ]]);

        self::assertSame(InMemoryBookmarkRepository::class, (string) $container->getAlias(BookmarkRepositoryInterface::class));
        self::assertTrue($container->getAlias(BookmarkRepositoryInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DoctrineBookmarkRepository::class));
        self::assertSame('app.policy', (string) $container->getAlias(TargetPolicyInterface::class));
        self::assertTrue($container->getAlias(TargetPolicyInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(OpenTargetPolicy::class));
        self::assertSame('app.links', (string) $container->getAlias(TargetLinksInterface::class));
        self::assertTrue($container->getAlias(TargetLinksInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(LinkTargets::class));
        self::assertSame(['lesson', 'wiki.page'], $container->getDefinition(Bookmarks::class)->getArgument(4));
        self::assertSame(10, $container->getDefinition(Bookmarks::class)->getArgument(5));
        self::assertSame(2, $container->getDefinition(BookmarkLists::class)->getArgument(3));

        $container = $this->load([['store' => 'doctrine', 'entity_manager' => 'courses']]);
        self::assertEquals([new Reference('doctrine.orm.courses_entity_manager')], $container->getDefinition(DoctrineBookmarkRepository::class)->getArguments());
    }

    public function testTheBoundsAreChecked(): void
    {
        foreach ([
            ['max_bookmarks_per_member' => 0],
            ['max_bookmarks_per_member' => Bookmarks::MAX_BOOKMARKS + 1],
            ['max_lists_per_member' => 0],
            ['max_lists_per_member' => BookmarkLists::MAX_LISTS + 1],
            ['store' => 'redis'],
            ['entity_manager' => ''],
        ] as $config) {
            self::assertThrown(InvalidConfigurationException::class, '', fn (): ContainerBuilder => $this->load([$config]));
        }

        self::assertSame(Bookmarks::MAX_BOOKMARKS, $this->load([['max_bookmarks_per_member' => Bookmarks::MAX_BOOKMARKS]])->getDefinition(Bookmarks::class)->getArgument(5));
        self::assertSame(1, $this->load([['max_lists_per_member' => 1]])->getDefinition(BookmarkLists::class)->getArgument(3));
        self::assertSame(1, $this->load([['max_bookmarks_per_member' => 1]])->getDefinition(Bookmarks::class)->getArgument(5));
        self::assertSame(BookmarkLists::MAX_LISTS, $this->load([['max_lists_per_member' => BookmarkLists::MAX_LISTS]])->getDefinition(BookmarkLists::class)->getArgument(3));
    }

    public function testTheTargetTypesAreChecked(): void
    {
        foreach (['Lesson', 'les:son', '', '1a', str_repeat('a', 65), 12, "lesson\n"] as $type) {
            self::assertThrown(InvalidConfigurationException::class, 'A target type is 1 to 64 lowercase ASCII letters', fn (): ContainerBuilder => $this->load([['target_types' => [$type]]]));
        }

        self::assertSame([str_repeat('a', 64), 'a.b_c-1'], $this->load([['target_types' => [str_repeat('a', 64), 'a.b_c-1']]])->getDefinition(Bookmarks::class)->getArgument(4));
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

        self::assertSame([['orm' => ['mappings' => ['PhilBookmarksBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\BookmarksBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([['store' => 'memory', 'policy' => 'app.policy', 'target_types' => ['lesson', LinkTargets::TYPE]]]);
        $container->register('app.policy', RulesPolicy::class);
        $container->getDefinition(RemindCommand::class)->setPublic(true);
        $container->compile(true);

        $bookmarks = $container->get(Bookmarks::class);
        self::assertInstanceOf(Bookmarks::class, $bookmarks);
        $bookmark = $bookmarks->add('ana', new Target('lesson', '1'), 'Lesson');
        self::assertSame($bookmark, $bookmarks->find('ana', new Target('lesson', '1')));
        self::assertThrown(TargetNotAllowed::class, 'forum', static fn (): Bookmark => $bookmarks->add('ana', new Target('forum', '1'), 'Thread'));

        $lists = $container->get(BookmarkLists::class);
        self::assertInstanceOf(BookmarkLists::class, $lists);
        self::assertSame('Exam', $lists->create('ana', 'Exam')->name());

        $maintenance = $container->get(BookmarkMaintenance::class);
        self::assertInstanceOf(BookmarkMaintenance::class, $maintenance);
        self::assertSame(1, $maintenance->targetRemoved(new Target('lesson', '1')));

        $reminders = $container->get(Reminders::class);
        self::assertInstanceOf(Reminders::class, $reminders);
        self::assertSame(0, $reminders->sendDue());
        self::assertInstanceOf(RemindCommand::class, $container->get(RemindCommand::class));
        self::assertInstanceOf(RulesPolicy::class, $container->get(TargetPolicyInterface::class));

        $files = $container->get(BookmarkFiles::class);
        self::assertInstanceOf(BookmarkFiles::class, $files);
        $files->import('ana', '<DL><DT><A HREF="https://example.org/">Example</A></DL>');
        self::assertStringContainsString('<A HREF="https://example.org/"', $files->export('ana'));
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
        $extension = new PhilBookmarksBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
