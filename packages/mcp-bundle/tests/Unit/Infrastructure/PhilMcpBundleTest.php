<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Mcp\Capability\Registry;
use Phil\ApiKeysBundle\Application\Contract\CurrentMember;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\PhilAuditBundle;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Contract\ApprovalLock;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Application\Contract\CallerResolver;
use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Application\Contract\CallLimiter;
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Application\ToolCallGuard;
use Phil\McpBundle\Application\ToolCatalogue;
use Phil\McpBundle\Infrastructure\Audit\AuditCallJournal;
use Phil\McpBundle\Infrastructure\Cache\CacheApprovalStore;
use Phil\McpBundle\Infrastructure\Console\DecideApprovalCommand;
use Phil\McpBundle\Infrastructure\Console\ListApprovalsCommand;
use Phil\McpBundle\Infrastructure\DependencyInjection\McpServices;
use Phil\McpBundle\Infrastructure\Http\ApprovalsController;
use Phil\McpBundle\Infrastructure\Http\RequireAccessToken;
use Phil\McpBundle\Infrastructure\Lock\LockFactoryApprovalLock;
use Phil\McpBundle\Infrastructure\RateLimit\RateLimiterCallLimiter;
use Phil\McpBundle\Infrastructure\Sdk\SiteToolLoader;
use Phil\McpBundle\Infrastructure\Security\TokenCallerResolver;
use Phil\McpBundle\PhilMcpBundle;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

#[CoversClass(PhilMcpBundle::class)]
#[CoversClass(McpServices::class)]
final class PhilMcpBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_mcp', $this->extension()->getAlias());
    }

    public function testOffReadOnlyAndGuardedByDefault(): void
    {
        $container = $this->load([]);

        $guard = $container->getDefinition(ToolCallGuard::class);
        self::assertSame(CallLimiter::class, $this->id($guard->getArgument(0)));
        self::assertSame(Approvals::class, $this->id($guard->getArgument(1)));
        self::assertSame([false, 'mcp', false, false], [$guard->getArgument(2), $guard->getArgument(3), $guard->getArgument(4), $guard->getArgument(5)]);
        self::assertSame('logger', $this->id($guard->getArgument(6)));
        self::assertNull($guard->getArgument(7));
        self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $this->reference($guard->getArgument(6))->getInvalidBehavior());
        self::assertSame([['channel' => 'mcp']], $guard->getTag('monolog.logger'));

        $catalogue = $container->getDefinition(ToolCatalogue::class);
        $tools = $catalogue->getArgument(0);
        self::assertInstanceOf(TaggedIteratorArgument::class, $tools);
        self::assertSame('phil_mcp.tool', $tools->getTag());
        self::assertFalse($catalogue->getArgument(1));

        $loader = $container->getDefinition(SiteToolLoader::class);
        self::assertSame([ToolCatalogue::class, ToolCallGuard::class, CallerResolver::class], array_map($this->id(...), \array_slice($loader->getArguments(), 0, 3)));
        self::assertFalse($loader->getArgument(3));
        self::assertTrue($loader->hasTag('mcp.loader'));

        $approvals = $container->getDefinition(Approvals::class);
        self::assertSame([ApprovalStore::class, ApprovalLock::class, 'clock', 900, null], [$this->id($approvals->getArgument(0)), $this->id($approvals->getArgument(1)), $this->id($approvals->getArgument(2)), $approvals->getArgument(3), $approvals->getArgument(4)]);
        self::assertSame(LockFactoryApprovalLock::class, (string) $container->getAlias(ApprovalLock::class));
        self::assertSame(['lock.factory'], array_map($this->id(...), $container->getDefinition(LockFactoryApprovalLock::class)->getArguments()));
        self::assertFalse($container->hasDefinition(AuditCallJournal::class));
        self::assertFalse($container->hasAlias(CallJournal::class));

        $require = $container->getDefinition(RequireAccessToken::class);
        self::assertSame('security.authorization_checker', $this->id($require->getArgument(0)));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($require->getArgument(0))->getInvalidBehavior());
        self::assertSame('mcp', $require->getArgument(1));
        self::assertSame([['event' => 'kernel.request', 'priority' => 7]], $require->getTag('kernel.event_listener'));

        $page = $container->getDefinition(ApprovalsController::class);
        self::assertSame([Approvals::class, 'security.token_storage', 'security.csrf.token_manager', 'twig', 'router'], array_map($this->id(...), \array_slice($page->getArguments(), 0, 5)));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($page->getArgument(1))->getInvalidBehavior());
        self::assertSame('@PhilMcp/layout.html.twig', $page->getArgument(5));
        self::assertSame(CurrentMember::class, $this->id($page->getArgument(6)));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($page->getArgument(6))->getInvalidBehavior());
        self::assertTrue($page->hasTag('controller.service_arguments'));
        self::assertTrue($page->isPublic());

        self::assertSame(['cache.app', 'clock'], array_map($this->id(...), $container->getDefinition(CacheApprovalStore::class)->getArguments()));
        self::assertSame(CacheApprovalStore::class, (string) $container->getAlias(ApprovalStore::class));
        self::assertSame(RateLimiterCallLimiter::class, (string) $container->getAlias(CallLimiter::class));
        self::assertSame(TokenCallerResolver::class, (string) $container->getAlias(CallerResolver::class));

        $resolver = $container->getDefinition(TokenCallerResolver::class);
        self::assertSame('security.token_storage', $this->id($resolver->getArgument(0)));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($resolver->getArgument(0))->getInvalidBehavior());
        self::assertSame([], $resolver->getArgument(1));
        self::assertSame(CurrentMember::class, $this->id($resolver->getArgument(2)));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($resolver->getArgument(2))->getInvalidBehavior());
        self::assertCount(3, $resolver->getArguments(), 'the SAPI is read when the site runs, not when its container is compiled');

        self::assertSame(McpServices::LIMITER, $this->id($container->getDefinition(RateLimiterCallLimiter::class)->getArgument(0)));
        $limiter = $container->getDefinition(McpServices::LIMITER);
        self::assertSame(RateLimiterFactory::class, $limiter->getClass());
        self::assertSame(['id' => 'phil_mcp', 'policy' => 'sliding_window', 'limit' => 60, 'interval' => '1 minute'], $limiter->getArgument(0));
        $storage = $limiter->getArgument(1);
        self::assertInstanceOf(Definition::class, $storage);
        self::assertSame(CacheStorage::class, $storage->getClass());
        self::assertSame('cache.app', $this->id($storage->getArgument(0)));

        self::assertArrayHasKey(SiteTool::class, $container->getAutoconfiguredInstanceof());
        self::assertTrue($container->getAutoconfiguredInstanceof()[SiteTool::class]->hasTag('phil_mcp.tool'));

        foreach ([ListApprovalsCommand::class, DecideApprovalCommand::class] as $command) {
            self::assertSame(Approvals::class, $this->id($container->getDefinition($command)->getArgument(0)));
            self::assertTrue($container->getDefinition($command)->hasTag('console.command'));
        }
    }

    public function testEverythingConfigured(): void
    {
        $container = $this->load([[
            'enabled' => true,
            'access_scope' => 'agents',
            'allow_writes' => true,
            'allow_lethal_trifecta' => true,
            'approval_ttl' => 60,
            'rate_limit' => ['limit' => 5, 'interval' => '10 seconds'],
            'cache' => 'cache.mcp',
            'clock' => 'app.clock',
            'lock_factory' => 'lock.mcp.factory',
            'require_access_token' => false,
            'audit' => ['segment' => 'agents'],
            'page' => ['layout' => 'base.html.twig'],
            'local_scopes' => ['agents', 'events:read'],
        ]]);

        $guard = $container->getDefinition(ToolCallGuard::class);
        self::assertSame([true, 'agents', true, true], [$guard->getArgument(2), $guard->getArgument(3), $guard->getArgument(4), $guard->getArgument(5)]);
        self::assertTrue($container->getDefinition(ToolCatalogue::class)->getArgument(1));
        self::assertTrue($container->getDefinition(SiteToolLoader::class)->getArgument(3));
        self::assertSame(60, $container->getDefinition(Approvals::class)->getArgument(3));
        self::assertSame('app.clock', $this->id($container->getDefinition(Approvals::class)->getArgument(2)));
        self::assertSame('lock.mcp.factory', $this->id($container->getDefinition(LockFactoryApprovalLock::class)->getArgument(0)));
        self::assertFalse($container->hasDefinition(RequireAccessToken::class));
        self::assertSame('base.html.twig', $container->getDefinition(ApprovalsController::class)->getArgument(5));
        self::assertSame(['cache.mcp', 'app.clock'], array_map($this->id(...), $container->getDefinition(CacheApprovalStore::class)->getArguments()));
        self::assertSame(['agents', 'events:read'], $container->getDefinition(TokenCallerResolver::class)->getArgument(1));
        self::assertSame(['id' => 'phil_mcp', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '10 seconds'], $container->getDefinition(McpServices::LIMITER)->getArgument(0));
    }

    public function testTheLeastLimit(): void
    {
        $limiter = $this->load([['rate_limit' => ['limit' => 1]]])->getDefinition(McpServices::LIMITER)->getArgument(0);

        self::assertIsArray($limiter);
        self::assertSame(1, $limiter['limit']);
    }

    public function testARateLimiterOfTheApplication(): void
    {
        $container = $this->load([['rate_limiter' => 'limiter.mcp']]);

        self::assertFalse($container->hasDefinition(McpServices::LIMITER));
        self::assertSame('limiter.mcp', (string) $container->getAlias(McpServices::LIMITER));
    }

    public function testNoCommandsWithoutTheConsole(): void
    {
        $container = new ContainerBuilder();
        McpServices::register($container, $this->processed(), false);

        self::assertFalse($container->hasDefinition(ListApprovalsCommand::class));
        self::assertFalse($container->hasDefinition(DecideApprovalCommand::class));
        self::assertTrue($container->hasDefinition(SiteToolLoader::class));
        self::assertTrue($container->hasDefinition(ApprovalsController::class));
        self::assertFalse($container->hasDefinition(AuditCallJournal::class));
    }

    public function testNoPageWithoutTwigCsrfAndRouting(): void
    {
        $container = new ContainerBuilder();
        McpServices::register($container, $this->processed(), page: false);

        self::assertFalse($container->hasDefinition(ApprovalsController::class));
        self::assertTrue($container->hasDefinition(ListApprovalsCommand::class));
    }

    public function testTheJournalInTheAuditTrail(): void
    {
        $container = new ContainerBuilder();
        McpServices::register($container, $this->processed(), audit: true);

        self::assertSame(AuditCallJournal::class, (string) $container->getAlias(CallJournal::class));
        self::assertSame([AuditTrail::class, 'mcp'], [$this->id($container->getDefinition(AuditCallJournal::class)->getArgument(0)), $container->getDefinition(AuditCallJournal::class)->getArgument(1)]);
        self::assertSame(CallJournal::class, $this->id($container->getDefinition(Approvals::class)->getArgument(4)));
        self::assertSame(CallJournal::class, $this->id($container->getDefinition(ToolCallGuard::class)->getArgument(7)));
    }

    public function testTheAuditTurnedOff(): void
    {
        $container = new ContainerBuilder();
        McpServices::register($container, ['audit' => ['enabled' => false, 'segment' => 'mcp']] + $this->processed(), audit: true);

        self::assertFalse($container->hasDefinition(AuditCallJournal::class));
        self::assertNull($container->getDefinition(Approvals::class)->getArgument(4));
    }

    public function testTheAuditWhenItsBundleIsRegistered(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', ['PhilAuditBundle' => PhilAuditBundle::class]);
        $this->extension()->load([], $container);

        self::assertTrue($container->hasDefinition(AuditCallJournal::class));

        $other = new ContainerBuilder();
        $other->setParameter('kernel.bundles', ['PhilMcpBundle' => PhilMcpBundle::class]);
        $this->extension()->load([], $other);

        self::assertFalse($other->hasDefinition(AuditCallJournal::class));
    }

    public function testTheServicesBuildAndLoadTheTools(): void
    {
        $container = $this->load([['enabled' => true]]);
        $container->register('cache.app', ArrayAdapter::class);
        $container->register('clock', MockClock::class);
        $container->register('lock.factory', LockFactory::class)->setArguments([new Definition(InMemoryStore::class)]);
        $container->register(ExampleTool::class, ExampleTool::class)->setAutoconfigured(true);
        $container->getDefinition(SiteToolLoader::class)->setPublic(true);
        $container->getDefinition(Approvals::class)->setPublic(true);
        foreach ([ListApprovalsCommand::class, DecideApprovalCommand::class, ApprovalsController::class] as $command) {
            $container->removeDefinition($command);
        }

        $container->compile(true);

        $registry = new Registry();
        $loader = $container->get(SiteToolLoader::class);
        self::assertInstanceOf(SiteToolLoader::class, $loader);
        $loader->load($registry);

        self::assertTrue($registry->hasTool('events.list'));
        $approvals = $container->get(Approvals::class);
        self::assertInstanceOf(Approvals::class, $approvals);
        self::assertSame([], $approvals->pending());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'an empty access scope' => [['access_scope' => '']];
        yield 'an approval under a minute' => [['approval_ttl' => 59]];
        yield 'no call allowed' => [['rate_limit' => ['limit' => 0]]];
        yield 'no interval' => [['rate_limit' => ['interval' => '']]];
        yield 'no cache' => [['cache' => '']];
        yield 'no clock' => [['clock' => '']];
        yield 'no lock factory' => [['lock_factory' => '']];
        yield 'no audit segment' => [['audit' => ['segment' => '']]];
        yield 'no layout' => [['page' => ['layout' => '']]];
        yield 'an empty local scope' => [['local_scopes' => ['']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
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

    /**
     * @return array{enabled: bool, access_scope: string, allow_writes: bool, allow_lethal_trifecta: bool, approval_ttl: int<1, max>, rate_limit: array{limit: int, interval: string}, rate_limiter: ?string, cache: string, clock: string, lock_factory: string, require_access_token: bool, audit: array{enabled: bool, segment: string}, page: array{layout: string}, local_scopes: list<string>}
     */
    private function processed(): array
    {
        return ['enabled' => false, 'access_scope' => 'mcp', 'allow_writes' => false, 'allow_lethal_trifecta' => false, 'approval_ttl' => 900, 'rate_limit' => ['limit' => 60, 'interval' => '1 minute'], 'rate_limiter' => null, 'cache' => 'cache.app', 'clock' => 'clock', 'lock_factory' => 'lock.factory', 'require_access_token' => true, 'audit' => ['enabled' => true, 'segment' => 'mcp'], 'page' => ['layout' => '@PhilMcp/layout.html.twig'], 'local_scopes' => []];
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilMcpBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $value): Reference
    {
        self::assertInstanceOf(Reference::class, $value);

        return $value;
    }

    private function id(mixed $value): string
    {
        return (string) $this->reference($value);
    }
}
