<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use League\Flysystem\FilesystemOperator;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Exception\NoActiveTenant;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Storage\TenantScopedFilesystem;
use Phil\TenancyBundle\PhilTenancyBundle;
use Phil\TenancyBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * A storage `storage.filesystems` lists keeps a directory of each tenant; one it does not list is left alone.
 */
#[CoversClass(PhilTenancyBundle::class)]
#[CoversClass(TenantScopedFilesystem::class)]
final class StorageTest extends FunctionalTestCase
{
    #[Override]
    protected static function configuration(): array
    {
        return ['storage' => ['filesystems' => ['app.storage']]];
    }

    public function testAListedStorageKeepsADirectoryOfEachTenant(): void
    {
        $storage = $this->service('app.storage', FilesystemOperator::class);
        self::assertInstanceOf(TenantScopedFilesystem::class, $storage);
        self::assertInstanceOf(TenantScopedFilesystem::class, $this->service(PhilTenancyBundle::STORAGE_PREFIX.'app.storage', FilesystemOperator::class));
        $context = $this->service(TenantContext::class, TenantContext::class);

        $context->within(TenantId::fromString('retail'), static fn () => $storage->write('logo.png', 'retail'));
        $context->within(TenantId::fromString('wholesale'), static fn () => $storage->write('logo.png', 'wholesale'));

        self::assertSame('retail', $context->within(TenantId::fromString('retail'), static fn (): string => $storage->read('logo.png')));
        self::assertSame('wholesale', $context->within(TenantId::fromString('wholesale'), static fn (): string => $storage->read('logo.png')));

        $this->expectException(NoActiveTenant::class);
        $storage->read('logo.png');
    }

    public function testAStorageItDoesNotListIsLeftAlone(): void
    {
        $shared = $this->service('app.shared_storage', FilesystemOperator::class);
        self::assertNotInstanceOf(TenantScopedFilesystem::class, $shared);

        $shared->write('terms.pdf', 'everyone');
        self::assertSame('everyone', $shared->read('terms.pdf'));
    }

    public function testWithoutTheListNoStorageIsScoped(): void
    {
        $kernel = new TestKernel('test', true);
        $kernel->boot();

        try {
            self::assertNotInstanceOf(TenantScopedFilesystem::class, $kernel->getContainer()->get('app.storage'));
            self::assertFalse($kernel->getContainer()->has(PhilTenancyBundle::STORAGE_PREFIX.'app.storage'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testAnEmptyIdIsRefused(): void
    {
        $kernel = new TestKernel('test', true, ['storage' => ['filesystems' => ['']]]);

        $this->expectException(InvalidConfigurationException::class);
        $kernel->boot();
    }
}
