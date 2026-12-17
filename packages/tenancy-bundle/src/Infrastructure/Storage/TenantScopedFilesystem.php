<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Storage;

use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\StorageAttributes;
use League\Flysystem\WhitespacePathNormalizer;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Exception\NoActiveTenant;

/**
 * A Flysystem storage scoped to the active tenant: every path is a path of the tenant's directory
 * ({@see TenantDirectory}) in the storage it decorates, and every listing shows the paths of that directory only.
 *
 * The tenant is read on each call, never kept from one call to the next, so a worker serving tenants one after another
 * never writes in the directory of the previous one. With no tenant active, every call fails closed with
 * {@see NoActiveTenant}: the files every tenant shares live in a storage the bundle does not decorate.
 *
 * A path is normalized before it is prefixed: `..` cannot climb out of the tenant's directory, and is refused with
 * Flysystem's {@see PathTraversalDetected} when it would. A move or a copy stays inside the tenant.
 *
 * @throws NoActiveTenant        from every method, when no tenant is active
 * @throws PathTraversalDetected from every method, when a path climbs above the tenant's directory
 * @throws CorruptedPathDetected from every method, when a path holds a control character
 */
final readonly class TenantScopedFilesystem implements FilesystemOperator
{
    private WhitespacePathNormalizer $normalizer;

    public function __construct(
        private FilesystemOperator $inner,
        private TenantContext $context,
    ) {
        $this->normalizer = new WhitespacePathNormalizer();
    }

    #[Override]
    public function fileExists(string $location): bool
    {
        return $this->inner->fileExists($this->path($location));
    }

    #[Override]
    public function directoryExists(string $location): bool
    {
        return $this->inner->directoryExists($this->path($location));
    }

    #[Override]
    public function has(string $location): bool
    {
        return $this->inner->has($this->path($location));
    }

    #[Override]
    public function read(string $location): string
    {
        return $this->inner->read($this->path($location));
    }

    #[Override]
    public function readStream(string $location)
    {
        return $this->inner->readStream($this->path($location));
    }

    #[Override]
    public function listContents(string $location, bool $deep = self::LIST_SHALLOW): DirectoryListing
    {
        $offset = \strlen($this->directory()) + 1;

        return $this->inner->listContents($this->path($location), $deep)
            ->map(static fn (StorageAttributes $attributes): StorageAttributes => $attributes->withPath(substr($attributes->path(), $offset)));
    }

    #[Override]
    public function lastModified(string $path): int
    {
        return $this->inner->lastModified($this->path($path));
    }

    #[Override]
    public function fileSize(string $path): int
    {
        return $this->inner->fileSize($this->path($path));
    }

    #[Override]
    public function mimeType(string $path): string
    {
        return $this->inner->mimeType($this->path($path));
    }

    #[Override]
    public function visibility(string $path): string
    {
        return $this->inner->visibility($this->path($path));
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function write(string $location, string $contents, array $config = []): void
    {
        $this->inner->write($this->path($location), $contents, $config);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function writeStream(string $location, $contents, array $config = []): void
    {
        $this->inner->writeStream($this->path($location), $contents, $config);
    }

    #[Override]
    public function setVisibility(string $path, string $visibility): void
    {
        $this->inner->setVisibility($this->path($path), $visibility);
    }

    #[Override]
    public function delete(string $location): void
    {
        $this->inner->delete($this->path($location));
    }

    #[Override]
    public function deleteDirectory(string $location): void
    {
        $this->inner->deleteDirectory($this->path($location));
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function createDirectory(string $location, array $config = []): void
    {
        $this->inner->createDirectory($this->path($location), $config);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function move(string $source, string $destination, array $config = []): void
    {
        $this->inner->move($this->path($source), $this->path($destination), $config);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function copy(string $source, string $destination, array $config = []): void
    {
        $this->inner->copy($this->path($source), $this->path($destination), $config);
    }

    /**
     * The path in the decorated storage: the tenant's directory, then the path normalized, which cannot leave it.
     */
    private function path(string $location): string
    {
        $relative = $this->normalizer->normalizePath($location);
        $directory = $this->directory();

        return '' === $relative ? $directory : $directory.'/'.$relative;
    }

    private function directory(): string
    {
        return TenantDirectory::of($this->context->require());
    }
}
