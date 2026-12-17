<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Store;

use Phil\SecretsRotation\Exception\StorageFailure;
use Phil\SecretsRotation\Store\FileKeyRingStore;
use Phil\SecretsRotationBundle\Infrastructure\Store\KeyRingDirectory;
use Phil\SecretsRotationBundle\Tests\Fixtures\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyRingDirectory::class)]
final class KeyRingDirectoryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/phil-secrets-rotation-bundle-'.bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->root);
    }

    public function testAMissingDirectoryIsCreatedForItsOwnerOnly(): void
    {
        $directory = $this->root.'/var/secrets-rotation';

        self::assertInstanceOf(FileKeyRingStore::class, KeyRingDirectory::open($directory));
        self::assertSame(0o700, fileperms($directory) & 0o777);
    }

    public function testAnExistingDirectoryIsKeptAsItIs(): void
    {
        chmod($this->root, 0o750);

        KeyRingDirectory::open($this->root);

        self::assertSame(0o750, fileperms($this->root) & 0o777);
    }

    public function testADirectoryThatCannotBeCreatedIsAStorageFailure(): void
    {
        touch($this->root.'/file');

        $this->expectException(StorageFailure::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The key ring directory "%s/file/rings" could not be created.', $this->root));

        KeyRingDirectory::open($this->root.'/file/rings');
    }
}
