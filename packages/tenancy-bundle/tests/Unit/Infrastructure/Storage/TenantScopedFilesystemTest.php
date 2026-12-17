<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Storage;

use Closure;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\StorageAttributes;
use League\Flysystem\Visibility;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Exception\NoActiveTenant;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Storage\TenantDirectory;
use Phil\TenancyBundle\Infrastructure\Storage\TenantScopedFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TenantScopedFilesystem::class)]
final class TenantScopedFilesystemTest extends TestCase
{
    private Filesystem $inner;

    private TenantContext $context;

    private TenantScopedFilesystem $storage;

    protected function setUp(): void
    {
        $this->inner = new Filesystem(new InMemoryFilesystemAdapter());
        $this->context = new TenantContext();
        $this->storage = new TenantScopedFilesystem($this->inner, $this->context);
    }

    public function testAFileIsWrittenInTheDirectoryOfTheActiveTenant(): void
    {
        $this->in('retail', fn () => $this->storage->write('invoices/R-1.pdf', 'retail'));
        $this->in('Wholesale', fn () => $this->storage->write('invoices/R-1.pdf', 'wholesale'));

        self::assertSame('retail', $this->inner->read('tenant.retail/invoices/R-1.pdf'));
        self::assertSame('wholesale', $this->inner->read(TenantDirectory::of(TenantId::fromString('Wholesale')).'/invoices/R-1.pdf'));
        self::assertSame('retail', $this->in('retail', fn (): string => $this->storage->read('invoices/R-1.pdf')));
    }

    public function testATenantDoesNotSeeTheFilesOfAnother(): void
    {
        $this->inner->write('tenant.wholesale/price-list.csv', 'wholesale');
        $this->inner->write('shared.csv', 'everyone');

        $this->in('retail', function (): void {
            self::assertFalse($this->storage->fileExists('price-list.csv'));
            self::assertFalse($this->storage->has('price-list.csv'));
            self::assertFalse($this->storage->fileExists('shared.csv'));
        });
    }

    public function testTheTenantIsReadOnEachCall(): void
    {
        $this->context->enter(TenantId::fromString('retail'));
        $this->storage->write('a.txt', 'retail');
        $this->context->enter(TenantId::fromString('wholesale'));
        $this->storage->write('a.txt', 'wholesale');

        self::assertSame('retail', $this->inner->read('tenant.retail/a.txt'));
        self::assertSame('wholesale', $this->inner->read('tenant.wholesale/a.txt'));
    }

    /**
     * @return iterable<string, array{Closure(FilesystemOperator): mixed}>
     */
    public static function operations(): iterable
    {
        yield 'fileExists' => [static fn (FilesystemOperator $storage): bool => $storage->fileExists('a.txt')];
        yield 'directoryExists' => [static fn (FilesystemOperator $storage): bool => $storage->directoryExists('a')];
        yield 'has' => [static fn (FilesystemOperator $storage): bool => $storage->has('a.txt')];
        yield 'read' => [static fn (FilesystemOperator $storage): string => $storage->read('a.txt')];
        yield 'readStream' => [static fn (FilesystemOperator $storage): mixed => $storage->readStream('a.txt')];
        yield 'listContents' => [static fn (FilesystemOperator $storage): array => $storage->listContents('')->toArray()];
        yield 'lastModified' => [static fn (FilesystemOperator $storage): int => $storage->lastModified('a.txt')];
        yield 'fileSize' => [static fn (FilesystemOperator $storage): int => $storage->fileSize('a.txt')];
        yield 'mimeType' => [static fn (FilesystemOperator $storage): string => $storage->mimeType('a.txt')];
        yield 'visibility' => [static fn (FilesystemOperator $storage): string => $storage->visibility('a.txt')];
        yield 'write' => [static fn (FilesystemOperator $storage) => $storage->write('a.txt', 'a')];
        yield 'writeStream' => [static fn (FilesystemOperator $storage) => $storage->writeStream('a.txt', self::stream('a'))];
        yield 'setVisibility' => [static fn (FilesystemOperator $storage) => $storage->setVisibility('a.txt', Visibility::PRIVATE)];
        yield 'delete' => [static fn (FilesystemOperator $storage) => $storage->delete('a.txt')];
        yield 'deleteDirectory' => [static fn (FilesystemOperator $storage) => $storage->deleteDirectory('')];
        yield 'createDirectory' => [static fn (FilesystemOperator $storage) => $storage->createDirectory('a')];
        yield 'move' => [static fn (FilesystemOperator $storage) => $storage->move('a.txt', 'b.txt')];
        yield 'copy' => [static fn (FilesystemOperator $storage) => $storage->copy('a.txt', 'b.txt')];
    }

    /**
     * @param Closure(FilesystemOperator): mixed $operation
     */
    #[DataProvider('operations')]
    public function testWithNoTenantActiveEveryOperationFailsClosed(Closure $operation): void
    {
        $this->inner->write('a.txt', 'shared');

        try {
            $operation($this->storage);
            self::fail('No tenant is active.');
        } catch (NoActiveTenant) {
        }

        self::assertSame(['a.txt'], $this->files());
        self::assertSame('shared', $this->inner->read('a.txt'));
    }

    /**
     * @param Closure(FilesystemOperator): mixed $operation
     */
    #[DataProvider('operations')]
    public function testEveryOperationActsInTheTenantsDirectory(Closure $operation): void
    {
        $this->inner->write('tenant.retail/a.txt', 'retail');
        $this->inner->write('tenant.retail/a/kept.txt', 'kept');
        $this->inner->write('tenant.wholesale/a.txt', 'wholesale');
        $this->inner->write('a.txt', 'shared');

        $this->in('retail', fn (): mixed => $operation($this->storage));

        self::assertSame('wholesale', $this->inner->read('tenant.wholesale/a.txt'));
        self::assertSame('shared', $this->inner->read('a.txt'));
        self::assertSame(['a.txt', 'tenant.wholesale/a.txt'], array_values(array_filter($this->files(), static fn (string $path): bool => !str_starts_with($path, 'tenant.retail'))));
    }

    public function testReadingAndMetadataComeFromTheTenantsFile(): void
    {
        $this->inner->write('tenant.retail/a.txt', 'retail', ['visibility' => Visibility::PRIVATE]);
        $this->inner->write('a.txt', 'shared!', ['visibility' => Visibility::PUBLIC]);

        $this->in('retail', function (): void {
            self::assertTrue($this->storage->fileExists('a.txt'));
            self::assertTrue($this->storage->has('a.txt'));
            self::assertSame('retail', $this->storage->read('a.txt'));
            $stream = $this->storage->readStream('a.txt');
            self::assertSame('retail', stream_get_contents($stream));
            self::assertSame(6, $this->storage->fileSize('a.txt'));
            self::assertSame('text/plain', $this->storage->mimeType('a.txt'));
            self::assertSame(Visibility::PRIVATE, $this->storage->visibility('a.txt'));
            self::assertSame($this->inner->lastModified('tenant.retail/a.txt'), $this->storage->lastModified('a.txt'));
        });
    }

    public function testWritingActsOnTheTenantsFiles(): void
    {
        $this->in('retail', function (): void {
            $this->storage->writeStream('stream.txt', self::stream('streamed'), ['visibility' => Visibility::PRIVATE]);
            $this->storage->createDirectory('reports');
            $this->storage->write('a.txt', 'a', ['visibility' => Visibility::PUBLIC]);
            $this->storage->setVisibility('a.txt', Visibility::PRIVATE);
            $this->storage->copy('a.txt', 'copy.txt');
            $this->storage->move('a.txt', 'reports/moved.txt');
        });

        self::assertSame('streamed', $this->inner->read('tenant.retail/stream.txt'));
        self::assertSame(Visibility::PRIVATE, $this->inner->visibility('tenant.retail/stream.txt'));
        self::assertTrue($this->inner->directoryExists('tenant.retail/reports'));
        self::assertSame(Visibility::PRIVATE, $this->inner->visibility('tenant.retail/reports/moved.txt'));
        self::assertSame('a', $this->inner->read('tenant.retail/copy.txt'));
        self::assertFalse($this->inner->fileExists('tenant.retail/a.txt'));
        self::assertTrue($this->in('retail', fn (): bool => $this->storage->directoryExists('reports')));
    }

    public function testDeletingTheRootDeletesTheTenantsDirectoryOnly(): void
    {
        $this->inner->write('tenant.retail/a.txt', 'retail');
        $this->inner->write('tenant.retail/b/c.txt', 'retail');
        $this->inner->write('tenant.wholesale/a.txt', 'wholesale');

        $this->in('retail', function (): void {
            $this->storage->delete('a.txt');
            self::assertFalse($this->storage->fileExists('a.txt'));
            $this->storage->deleteDirectory('/');
        });

        self::assertSame(['tenant.wholesale/a.txt'], $this->files());
    }

    public function testAListingShowsThePathsOfTheTenantsDirectory(): void
    {
        $this->inner->write('tenant.retail/a.txt', 'a');
        $this->inner->write('tenant.retail/reports/2026.csv', 'b');
        $this->inner->write('tenant.retail-old/a.txt', 'c');
        $this->inner->write('tenant.wholesale/a.txt', 'd');

        $this->in('retail', function (): void {
            self::assertSame(['a.txt', 'reports'], $this->paths($this->storage, false));
            self::assertSame(['a.txt', 'reports', 'reports/2026.csv'], $this->paths($this->storage, true));
            self::assertSame(['reports/2026.csv'], $this->paths($this->storage, false, 'reports'));
        });
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function escapes(): iterable
    {
        yield 'a parent' => ['../tenant.wholesale/a.txt'];
        yield 'a parent after a directory' => ['reports/../../tenant.wholesale/a.txt'];
        yield 'a parent behind a backslash' => ['..\tenant.wholesale\a.txt'];
    }

    #[DataProvider('escapes')]
    public function testAPathCannotClimbOutOfTheTenantsDirectory(string $path): void
    {
        $this->inner->write('tenant.wholesale/a.txt', 'wholesale');

        $this->in('retail', function () use ($path): void {
            foreach ([
                fn (): string => $this->storage->read($path),
                fn () => $this->storage->write($path, 'retail'),
                fn () => $this->storage->copy('a.txt', $path),
                fn () => $this->storage->move($path, 'a.txt'),
                fn (): array => $this->storage->listContents($path)->toArray(),
            ] as $operation) {
                try {
                    $operation();
                    self::fail('The path leaves the directory of the tenant.');
                } catch (PathTraversalDetected) {
                }
            }
        });

        self::assertSame('wholesale', $this->inner->read('tenant.wholesale/a.txt'));
    }

    public function testAParentInsideTheTenantsDirectoryStaysInIt(): void
    {
        $this->in('retail', fn () => $this->storage->write('reports/../a.txt', 'retail'));

        self::assertSame('retail', $this->inner->read('tenant.retail/a.txt'));
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function in(string $tenant, callable $work): mixed
    {
        return $this->context->within(TenantId::fromString($tenant), $work);
    }

    /**
     * @return list<string>
     */
    private function paths(FilesystemOperator $storage, bool $deep, string $location = ''): array
    {
        $paths = array_map(static fn (StorageAttributes $attributes): string => $attributes->path(), $storage->listContents($location, $deep)->toArray());
        sort($paths);

        return $paths;
    }

    /**
     * The files of the decorated storage, every tenant's and the shared ones.
     *
     * @return list<string>
     */
    private function files(): array
    {
        $paths = [];

        foreach ($this->inner->listContents('', true) as $attributes) {
            if ($attributes->isFile()) {
                $paths[] = $attributes->path();
            }
        }

        sort($paths);

        return $paths;
    }

    /**
     * @return resource
     */
    private static function stream(string $contents)
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }
}
