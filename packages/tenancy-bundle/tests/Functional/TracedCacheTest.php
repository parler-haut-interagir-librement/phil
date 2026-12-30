<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Cache\TenantCachePass;
use Phil\TenancyBundle\Tests\Functional\App\TestKernel;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Cache\Fixture\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\TraceableAdapter;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * The scoped pools with and without the debug mode and the profiler: with both, Symfony puts a `TraceableAdapter` in
 * place of each pool.
 */
#[CoversClass(TenantCachePass::class)]
final class TracedCacheTest extends KernelTestCase
{
    private static ?TemporaryDirectory $directory = null;

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
        self::$directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$directory?->remove();
        self::$directory = null;
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function modes(): iterable
    {
        yield 'debug and profiler, as in development' => [true, true];
        yield 'debug' => [true, false];
        yield 'profiler' => [false, true];
        yield 'neither, as in production' => [false, false];
    }

    #[DataProvider('modes')]
    public function testEachTenantKeepsItsOwnItems(bool $debug, bool $profiler): void
    {
        self::bootKernel(['debug' => $debug, 'profiler' => $profiler]);
        $context = $this->context();
        $prices = $this->pool('app.prices');
        self::assertSame($debug && $profiler, $prices instanceof TraceableAdapter);

        foreach (['retail', 'wholesale'] as $tenant) {
            // Deferred: leaving the tenant is what commits it, in the namespace of that tenant.
            $context->within(TenantId::fromString($tenant), static fn (): bool => $prices->saveDeferred($prices->getItem('chair')->set($tenant)));
        }

        self::assertFalse($prices->hasItem('chair'), 'No tenant is active.');
        self::ensureKernelShutdown();
        self::bootKernel(['debug' => $debug, 'profiler' => $profiler]);
        $context = $this->context();
        $prices = $this->pool('app.prices');

        foreach (['retail', 'wholesale'] as $tenant) {
            self::assertSame($tenant, $context->within(TenantId::fromString($tenant), static fn (): mixed => $prices->getItem('chair')->get()));
        }
    }

    #[DataProvider('modes')]
    public function testATagIsInvalidatedInItsTenantOnly(bool $debug, bool $profiler): void
    {
        self::bootKernel(['debug' => $debug, 'profiler' => $profiler]);
        $context = $this->context();
        $catalogue = $this->pool('app.catalogue');
        self::assertInstanceOf(TagAwareCacheInterface::class, $catalogue);
        $read = static fn (string $value): mixed => $catalogue->get('menu', static function (ItemInterface $item) use ($value): string {
            $item->tag('menu');

            return $value;
        });

        foreach (['retail', 'wholesale'] as $tenant) {
            self::assertSame($tenant, $context->within(TenantId::fromString($tenant), static fn (): mixed => $read($tenant)));
        }

        $context->within(TenantId::fromString('retail'), static fn (): bool => $catalogue->invalidateTags(['menu']));

        self::assertSame('recomputed', $context->within(TenantId::fromString('retail'), static fn (): mixed => $read('recomputed')));
        self::assertSame('wholesale', $context->within(TenantId::fromString('wholesale'), static fn (): mixed => $read('recomputed')));
    }

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true === $options['debug'], profiler: true === $options['profiler'], directory: self::$directory?->path);
    }

    private function context(): TenantContext
    {
        $context = self::getContainer()->get(TenantContext::class);
        self::assertInstanceOf(TenantContext::class, $context);

        return $context;
    }

    private function pool(string $id): CacheItemPoolInterface
    {
        $pool = self::getContainer()->get($id);
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);

        return $pool;
    }
}
