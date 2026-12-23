<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Unit;

use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\IndexNowListener;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow;
use Phil\IndexnowBundle\Infrastructure\Http\KeyFileController;
use Phil\IndexnowBundle\PhilIndexnowBundle;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilIndexnowBundle::class)]
final class PhilIndexnowBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_indexnow.enabled'));
        self::assertTrue($container->hasDefinition(IndexNow::class));
    }

    public function testDisabledItRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_indexnow.enabled'));
        self::assertFalse($container->hasDefinition(IndexNow::class));
        self::assertFalse($container->hasDefinition(KeyFileController::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_indexnow', $this->extension()->getAlias());
    }

    public function testEachSiteIsBuiltWithItsKeyAtRunTime(): void
    {
        $container = $this->load([['sites' => [
            ['host' => 'example.org', 'key' => '%env(INDEXNOW_KEY)%'],
            ['host' => 'docs.example.org', 'key' => 'folder-key-0042', 'key_location' => 'https://docs.example.org/guide/folder-key-0042.txt'],
        ]]]);

        $indexNow = $container->getDefinition(IndexNow::class);
        self::assertTrue($indexNow->isPublic());
        self::assertSame([['channel' => 'indexnow']], $indexNow->getTag('monolog.logger'));

        $sites = $indexNow->getArgument(0);
        self::assertIsArray($sites);
        self::assertCount(2, $sites);
        [$root, $folder] = $sites;
        self::assertInstanceOf(Definition::class, $root);
        self::assertSame(Site::class, $root->getClass());
        self::assertSame('example.org', $root->getArgument(0));
        $key = $root->getArgument(1);
        self::assertInstanceOf(Definition::class, $key);
        self::assertSame(Key::class, $key->getClass());
        self::assertSame(['%env(INDEXNOW_KEY)%', null], $key->getArguments());

        self::assertInstanceOf(Definition::class, $folder);
        $folderKey = $folder->getArgument(1);
        self::assertInstanceOf(Definition::class, $folderKey);
        $location = $folderKey->getArgument(1);
        self::assertInstanceOf(Definition::class, $location);
        self::assertSame(Url::class, $location->getClass());
        self::assertSame([Url::class, 'fromString'], $location->getFactory());
        self::assertSame(['https://docs.example.org/guide/folder-key-0042.txt'], $location->getArguments());

        $sender = $indexNow->getArgument(1);
        self::assertInstanceOf(Reference::class, $sender);
        self::assertSame(SubmissionSender::class, (string) $sender);
        $logger = $indexNow->getArgument(2);
        self::assertInstanceOf(Reference::class, $logger);
        self::assertSame('logger', (string) $logger);
        self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $logger->getInvalidBehavior());
    }

    public function testTheSenderTakesTheEndpointTheTimeoutAndTheClientGiven(): void
    {
        $default = $this->load([])->getDefinition(HttpSubmissionSender::class);
        self::assertEquals([new Reference('http_client'), HttpSubmissionSender::DEFAULT_ENDPOINT, HttpSubmissionSender::DEFAULT_TIMEOUT], $default->getArguments());

        $container = $this->load([['endpoint' => 'https://www.bing.com/indexnow', 'timeout' => 2.5, 'http_client' => 'indexnow.client']]);
        self::assertEquals([new Reference('indexnow.client'), 'https://www.bing.com/indexnow', 2.5], $container->getDefinition(HttpSubmissionSender::class)->getArguments());
        self::assertSame(HttpSubmissionSender::class, (string) $container->getAlias(SubmissionSender::class));
    }

    public function testATimeoutMustBePositive(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['timeout' => 0]]);
    }

    public function testTheListenersAndTheController(): void
    {
        $container = $this->load([]);

        self::assertSame([['event' => PagePublished::class], ['event' => PageRetired::class]], $container->getDefinition(IndexNowListener::class)->getTag('kernel.event_listener'));
        self::assertSame(
            array_map(static fn (string $event): array => ['event' => $event, 'priority' => -1024], PhilIndexnowBundle::FLUSH_EVENTS),
            $container->getDefinition(FlushIndexNow::class)->getTag('kernel.event_listener'),
        );

        foreach ([IndexNowListener::class, KeyFileController::class] as $service) {
            self::assertEquals([new Reference(IndexNow::class)], $container->getDefinition($service)->getArguments(), $service);
        }

        $flush = $container->getDefinition(FlushIndexNow::class);
        self::assertEquals([
            new ServiceClosureArgument(new Reference(IndexNow::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE)),
            new Reference('phil_indexnow.clock'),
            new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
        ], $flush->getArguments());
        self::assertSame([['channel' => 'indexnow']], $flush->getTag('monolog.logger'));
        self::assertInstanceOf(ClockInterface::class, $container->get('phil_indexnow.clock'));

        $controller = $container->getDefinition(KeyFileController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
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
        $extension = new PhilIndexnowBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
