<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit;

use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\PackagePuller;
use Phil\ContentTransferBundle\Application\PackageSource;
use Phil\ContentTransferBundle\Infrastructure\Console\ImportCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PullCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\PurgeCommand;
use Phil\ContentTransferBundle\Infrastructure\Console\ReceiveCommand;
use Phil\ContentTransferBundle\Infrastructure\DependencyInjection\ConfiguredRules;
use Phil\ContentTransferBundle\Infrastructure\DependencyInjection\ContentTransferServices;
use Phil\ContentTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferSchemaListener;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore;
use Phil\ContentTransferBundle\Infrastructure\Http\ExportController;
use Phil\ContentTransferBundle\PhilContentTransferBundle;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilContentTransferBundle::class)]
#[CoversClass(ContentTransferServices::class)]
#[CoversClass(ConfiguredRules::class)]
#[CoversClass(RequirementsPass::class)]
final class PhilContentTransferBundleTest extends TestCase
{
    private const string TOKEN = 'the-token-of-site-a-of-at-least-32-bytes';

    public function testTheAlias(): void
    {
        self::assertSame('phil_content_transfer', $this->extension()->getAlias());
    }

    public function testTheBuildAddsTheRequirements(): void
    {
        $container = new ContainerBuilder();
        new PhilContentTransferBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RequirementsPass));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertSame(DbalIdentityMap::class, (string) $container->getAlias(IdentityMapInterface::class));
        self::assertTrue($container->getAlias(IdentityMapInterface::class)->isPublic());
        self::assertSame(DbalReceiptStore::class, (string) $container->getAlias(ReceiptStoreInterface::class));
        self::assertTrue($container->getAlias(ReceiptStoreInterface::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalIdentityMap::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(DbalReceiptStore::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(ContentTransferSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(ContentTransferSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasAlias(TargetSiteInterface::class));
        self::assertEquals([
            new Reference(ReceiptStoreInterface::class),
            new Reference(TargetSiteInterface::class),
            new Reference(IdentityMapInterface::class),
            new Reference('clock'),
            new Reference(ContentTransferServices::RULES),
            true,
        ], $container->getDefinition(ContentTransfers::class)->getArguments());
        self::assertTrue($container->getDefinition(ContentTransfers::class)->isPublic());
        self::assertSame([ConfiguredRules::class, 'create'], $container->getDefinition(ContentTransferServices::RULES)->getFactory());
        self::assertSame(['copy', [], false], $container->getDefinition(ContentTransferServices::RULES)->getArguments());

        $client = $container->getDefinition(ContentTransferServices::HTTP_CLIENT);
        self::assertSame(SafeHttpClient::class, $client->getClass());
        self::assertEquals(new Reference('http_client', ContainerInterface::NULL_ON_INVALID_REFERENCE), $client->getArgument(0));
        self::assertEquals(new Definition(Limits::class, [10.0, 60.0, 64 * 1024 * 1024, 3, 'PhilContentTransfer/0.1']), $client->getArgument(1));
        self::assertSame([['method' => 'reset']], $client->getTag('kernel.reset'));
        self::assertEquals([[], new Reference(ContentTransfers::class), new Reference(ContentTransferServices::HTTP_CLIENT)], $container->getDefinition(PackagePuller::class)->getArguments());
        self::assertTrue($container->getDefinition(PackagePuller::class)->isPublic());

        self::assertEquals([new Reference(PackagePuller::class)], $container->getDefinition(PullCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:content-transfer:pull', 'description' => 'Pulls a package of content from a source site and keeps it until it is imported']], $container->getDefinition(PullCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(ContentTransfers::class)], $container->getDefinition(ReceiveCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:content-transfer:receive', 'description' => 'Receives a package of content from a file and keeps it until it is imported']], $container->getDefinition(ReceiveCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(ContentTransfers::class)], $container->getDefinition(ImportCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:content-transfer:import', 'description' => 'Previews or imports a package of content received']], $container->getDefinition(ImportCommand::class)->getTag('console.command'));

        self::assertEquals([new Reference(ContentTransfers::class), 90], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:content-transfer:purge', 'description' => 'Deletes the packages of content and the receipts older than the retention']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));

        self::assertFalse($container->hasDefinition(ExportController::class));
        self::assertFalse($container->hasAlias(SourceSiteInterface::class));
    }

    public function testTheMemoryStoreOnAnotherConnection(): void
    {
        $memory = $this->load([['store' => 'memory', 'connection' => 'archive']]);

        self::assertSame(InMemoryIdentityMap::class, (string) $memory->getAlias(IdentityMapInterface::class));
        self::assertTrue($memory->getAlias(IdentityMapInterface::class)->isPublic());
        self::assertSame(InMemoryReceiptStore::class, (string) $memory->getAlias(ReceiptStoreInterface::class));
        self::assertTrue($memory->getAlias(ReceiptStoreInterface::class)->isPublic());
        self::assertTrue($memory->hasDefinition(InMemoryIdentityMap::class));
        self::assertTrue($memory->hasDefinition(InMemoryReceiptStore::class));
        self::assertFalse($memory->hasDefinition(DbalReceiptStore::class));
        self::assertFalse($memory->hasDefinition(ContentTransferSchemaListener::class));

        $archive = $this->load([['store' => 'doctrine', 'connection' => 'archive']]);
        self::assertEquals([new Reference('doctrine.dbal.archive_connection')], $archive->getDefinition(DbalIdentityMap::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'archive']], $archive->getDefinition(ContentTransferSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheImportItsRulesItsClientAndItsSources(): void
    {
        $container = $this->load([['import' => [
            'target' => 'app.target',
            'rules' => ['default' => 'attach-or-copy', 'kinds' => ['author' => 'attach', 'term-of_use' => 'skip', 'terms-of-use' => 'copy'], 'keep_existing' => true],
            'keep_packages' => true,
            'retention_days' => 30,
            'http' => ['timeout' => 2.5, 'max_duration' => 30, 'user_agent' => 'Site/1.0'],
            'sources' => [
                'site-a' => ['url' => 'https://site-a.example/content-transfer/export', 'origin' => 'site-a.example', 'token' => self::TOKEN],
                'dev.local' => ['url' => 'http://localhost:8000/export?x=1', 'origin' => 'localhost', 'token' => 't', 'allow_localhost' => true],
            ],
        ]]]);

        self::assertSame('app.target', (string) $container->getAlias(TargetSiteInterface::class));
        self::assertTrue($container->getAlias(TargetSiteInterface::class)->isPublic());
        self::assertSame(['attach-or-copy', ['author' => 'attach', 'term-of_use' => 'skip', 'terms-of-use' => 'copy'], true], $container->getDefinition(ContentTransferServices::RULES)->getArguments());
        self::assertFalse($container->getDefinition(ContentTransfers::class)->getArgument(5));
        self::assertSame(30, $container->getDefinition(PurgeCommand::class)->getArgument(1));
        self::assertEquals(new Definition(Limits::class, [2.5, 30.0, 64 * 1024 * 1024, 3, 'Site/1.0']), $container->getDefinition(ContentTransferServices::HTTP_CLIENT)->getArgument(1));
        self::assertEquals([
            new Definition(PackageSource::class, ['site-a', 'https://site-a.example/content-transfer/export', 'site-a.example', self::TOKEN, false]),
            new Definition(PackageSource::class, ['dev.local', 'http://localhost:8000/export?x=1', 'localhost', 't', true]),
        ], $container->getDefinition(PackagePuller::class)->getArgument(0));
    }

    public function testTheConfiguredRules(): void
    {
        $rules = ConfiguredRules::create('attach', ['author' => 'skip', 'term' => 'copy'], true);

        self::assertEquals(Rules::defaults(Strategy::Attach)->keepingExisting()->withKind('author', Strategy::Skip)->withKind('term', Strategy::Copy), $rules);
        self::assertSame(Strategy::Skip, $rules->strategyFor(new ItemRef('author', 'ada')));
        self::assertFalse(ConfiguredRules::create('copy', [], false)->keepExisting);
    }

    public function testTheImportDisabled(): void
    {
        $container = $this->load([['import' => false]]);

        self::assertFalse($container->hasDefinition(ContentTransfers::class));
        self::assertFalse($container->hasDefinition(PackagePuller::class));
        self::assertFalse($container->hasDefinition(PullCommand::class));
        self::assertTrue($container->hasAlias(IdentityMapInterface::class));
    }

    public function testTheExport(): void
    {
        $container = $this->load([['export' => [
            'source' => 'app.source',
            'origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example', 'https://www.site-b.example']],
            'tokens' => [self::TOKEN],
            'max_depth' => 5,
            'max_bytes' => 1024,
        ]]]);

        self::assertSame('app.source', (string) $container->getAlias(SourceSiteInterface::class));
        self::assertTrue($container->getAlias(SourceSiteInterface::class)->isPublic());
        self::assertSame(Origin::class, $container->getDefinition(ContentTransferServices::ORIGIN)->getClass());
        self::assertSame(['site-b.example', ['https://site-b.example', 'https://www.site-b.example'], false], $container->getDefinition(ContentTransferServices::ORIGIN)->getArguments());
        self::assertEquals([
            new Reference(SourceSiteInterface::class),
            new Reference(ContentTransferServices::ORIGIN),
            new Reference('clock'),
            [self::TOKEN],
            5,
            1024,
        ], $container->getDefinition(ExportController::class)->getArguments());
        self::assertTrue($container->getDefinition(ExportController::class)->isPublic());
        self::assertTrue($container->getDefinition(ExportController::class)->hasTag('controller.service_arguments'));

        $alone = $this->load([['export' => ['origin' => ['id' => 'localhost', 'bases' => ['http://localhost:8000'], 'allow_localhost' => true]]]]);
        self::assertFalse($alone->hasAlias(SourceSiteInterface::class));
        self::assertSame(['localhost', ['http://localhost:8000'], true], $alone->getDefinition(ContentTransferServices::ORIGIN)->getArguments());
        self::assertSame([], $alone->getDefinition(ExportController::class)->getArgument(3));
        self::assertSame(3, $alone->getDefinition(ExportController::class)->getArgument(4));
        self::assertSame(64 * 1024 * 1024, $alone->getDefinition(ExportController::class)->getArgument(5));

        $shallow = $this->load([['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'max_depth' => 0]]]);
        self::assertSame(0, $shallow->getDefinition(ExportController::class)->getArgument(4));
    }

    public function testTheContainerBuildsWithTheApplicationsSites(): void
    {
        $container = $this->load([['store' => 'memory', 'import' => ['target' => 'app.site'], 'export' => ['source' => 'app.site', 'origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'tokens' => [self::TOKEN]]]]);
        $container->register('app.site', MemorySite::class);
        $container->register('clock', MockClock::class);
        $container->addCompilerPass(new RequirementsPass());
        $container->compile(true);

        self::assertInstanceOf(ContentTransfers::class, $container->get(ContentTransfers::class));
        self::assertInstanceOf(PackagePuller::class, $container->get(PackagePuller::class));
        self::assertInstanceOf(ExportController::class, $container->get(ExportController::class));
    }

    public function testAnImportWithoutTargetStopsTheBuild(): void
    {
        $container = $this->load([['store' => 'memory']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('set "phil_content_transfer.import.target" to the service implementing '.TargetSiteInterface::class);

        new RequirementsPass()->process($container);
    }

    public function testAnExportWithoutSourceStopsTheBuild(): void
    {
        $container = $this->load([['store' => 'memory', 'import' => false, 'export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']]]]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('set "phil_content_transfer.export.source" to the service implementing '.SourceSiteInterface::class);

        new RequirementsPass()->process($container);
    }

    public function testNothingToCheckWhenBothSidesAreOff(): void
    {
        $container = $this->load([['import' => false]]);
        new RequirementsPass()->process($container);

        self::assertFalse($container->hasDefinition(ExportController::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis'], 'store'];
        yield 'an empty connection' => [['connection' => ''], 'connection'];
        yield 'an unknown strategy' => [['import' => ['rules' => ['default' => 'merge']]], 'default'];
        yield 'an unknown strategy of a kind' => [['import' => ['rules' => ['kinds' => ['author' => 'merge']]]], 'author'];
        yield 'a kind that is not one' => [['import' => ['rules' => ['kinds' => ['Author' => 'attach']]]], 'A kind is 1 to 32'];
        yield 'a numbered kind' => [['import' => ['rules' => ['kinds' => ['attach']]]], 'A kind is 1 to 32'];
        yield 'a timeout too short' => [['import' => ['http' => ['timeout' => 0.01]]], 'timeout'];
        yield 'a timeout too long' => [['import' => ['http' => ['timeout' => 61]]], 'timeout'];
        yield 'a duration too short' => [['import' => ['http' => ['max_duration' => 0.01]]], 'max_duration'];
        yield 'a duration too long' => [['import' => ['http' => ['max_duration' => 121]]], 'max_duration'];
        yield 'a user agent over two lines' => [['import' => ['http' => ['user_agent' => "Site\n1.0"]]], 'The user agent is one line of text'];
        yield 'a user agent that is not text' => [['import' => ['http' => ['user_agent' => 42]]], 'The user agent is one line of text'];
        yield 'a source with an uppercase name' => [['import' => ['sources' => ['Site' => self::source()]]], 'The name of a source is 1 to 100'];
        yield 'a source with a name ending in a dot' => [['import' => ['sources' => ['site.' => self::source()]]], 'The name of a source is 1 to 100'];
        yield 'a source with a name too long' => [['import' => ['sources' => [str_repeat('a', 101) => self::source()]]], 'The name of a source is 1 to 100'];
        yield 'a source without its address' => [['import' => ['sources' => ['site-a' => ['origin' => 'site-a.example', 'token' => self::TOKEN]]]], 'url'];
        yield 'a source on ftp' => [['import' => ['sources' => ['site-a' => self::source(url: 'ftp://site-a.example/export')]]], 'The export of a source is an absolute https address'];
        yield 'a source on http' => [['import' => ['sources' => ['site-a' => self::source(url: 'http://site-a.example/export')]]], 'The export of a source is an absolute https address'];
        yield 'a source on http with leave for localhost' => [['import' => ['sources' => ['site-a' => self::source(url: 'http://site-a.example/export') + ['allow_localhost' => true]]]], 'The export of a source is an absolute https address'];
        yield 'a source on localhost without leave' => [['import' => ['sources' => ['site-a' => self::source(url: 'http://localhost:8000/export')]]], 'The export of a source is an absolute https address'];
        yield 'a source without a host' => [['import' => ['sources' => ['site-a' => self::source(url: 'https:///export')]]], 'The export of a source is an absolute https address'];
        yield 'a source that is a path' => [['import' => ['sources' => ['site-a' => self::source(url: '/export')]]], 'The export of a source is an absolute https address'];
        yield 'a source with a fragment' => [['import' => ['sources' => ['site-a' => self::source(url: 'https://site-a.example/export#top')]]], 'The export of a source is an absolute https address'];
        yield 'a source that is not text' => [['import' => ['sources' => ['site-a' => self::source(url: 42)]]], 'The export of a source is an absolute https address'];
        yield 'a source of a site that is not one' => [['import' => ['sources' => ['site-a' => self::source(origin: 'Site A')]]], 'The identifier of a site is 1 to 100'];
        yield 'a source of a site that is not text' => [['import' => ['sources' => ['site-a' => self::source(origin: 42)]]], 'The identifier of a site is 1 to 100'];
        yield 'a source without its token' => [['import' => ['sources' => ['site-a' => self::source(token: '')]]], 'token'];
        yield 'an export without its origin' => [['export' => ['enabled' => true]], 'The origin of the export is'];
        yield 'an export without bases' => [['export' => ['origin' => ['id' => 'site-b.example']]], 'The origin of the export is'];
        yield 'an export of a site that is not one' => [['export' => ['origin' => ['id' => 'Site B', 'bases' => ['https://site-b.example']]]], 'The origin of the export is'];
        yield 'an export on localhost without leave' => [['export' => ['origin' => ['id' => 'localhost', 'bases' => ['http://localhost']]]], 'The origin of the export is'];
        yield 'an export too deep' => [['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'max_depth' => 11]], 'max_depth'];
        yield 'an export of a negative depth' => [['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'max_depth' => -1]], 'max_depth'];
        yield 'an export without a byte' => [['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'max_bytes' => 0]], 'max_bytes'];
        yield 'an export past 64 MiB' => [['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'max_bytes' => 64 * 1024 * 1024 + 1]], 'max_bytes'];
        yield 'no day of retention' => [['import' => ['retention_days' => 0]], 'retention_days'];
        yield 'more than ten years of retention' => [['import' => ['retention_days' => 3651]], 'retention_days'];
        yield 'an empty token' => [['export' => ['origin' => ['id' => 'site-b.example', 'bases' => ['https://site-b.example']], 'tokens' => ['']]], 'tokens'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAWrongValueStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheRetentionAndTheBudgetGoToTheirBounds(): void
    {
        $origin = ['id' => 'site-b.example', 'bases' => ['https://site-b.example']];

        foreach ([[1, 1], [3650, 64 * 1024 * 1024]] as [$days, $bytes]) {
            $container = $this->load([['import' => ['retention_days' => $days], 'export' => ['origin' => $origin, 'max_bytes' => $bytes]]]);

            self::assertContains($days, $container->getDefinition(PurgeCommand::class)->getArguments());
            self::assertContains($bytes, $container->getDefinition(ExportController::class)->getArguments());
        }
    }

    public function testAnExportDisabledNeedsNoOrigin(): void
    {
        self::assertFalse($this->load([['export' => ['enabled' => false, 'origin' => ['id' => 'Site B', 'bases' => []]]]])->hasDefinition(ExportController::class));
    }

    /**
     * @return array<string, mixed>
     */
    private static function source(mixed $url = 'https://site-a.example/export', mixed $origin = 'site-a.example', string $token = self::TOKEN): array
    {
        return ['url' => $url, 'origin' => $origin, 'token' => $token];
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilContentTransferBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
