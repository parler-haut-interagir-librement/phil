<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit\Store;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Exception\StorageFailure;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingDocument;
use Phil\SecretsRotation\Store\FileKeyRingStore;
use Phil\SecretsRotation\Tests\Unit\KeyRingTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileKeyRingStore::class)]
#[CoversClass(StorageFailure::class)]
final class FileKeyRingStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-secrets-rotation-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        chmod($this->directory, 0o700);

        foreach (array_diff((array) scandir($this->directory), ['.', '..']) as $file) {
            \assert(\is_string($file));

            unlink($this->directory.'/'.$file);
        }

        rmdir($this->directory);
    }

    public function testARingIsWrittenReadableByItsOwnerOnly(): void
    {
        $store = new FileKeyRingStore($this->directory.'/');
        $ring = KeyRing::initial('app', KeyRingTest::current(1));

        self::assertNull($store->load('app'));

        $store->save($ring);

        $path = $this->directory.'/app.json';
        self::assertFileExists($path);
        self::assertSame(0o600, fileperms($path) & 0o777);
        self::assertSame(KeyRingDocument::encode($ring), file_get_contents($path));
        self::assertSame(KeyRingDocument::encode($ring), KeyRingDocument::encode($store->load('app') ?? self::fail('No ring.')));
        self::assertSame(['.', '..', 'app.json', 'app.lock'], scandir($this->directory));

        $next = $ring->with([KeyRingTest::current(1), KeyRingTest::pending(2)]);
        $store->save($next);
        self::assertSame(2, $store->load('app')?->revision);
        self::assertSame(['.', '..', 'app.json', 'app.lock'], scandir($this->directory));
    }

    public function testARingIsSavedOnlyOverTheRevisionItWasReadAt(): void
    {
        $store = new FileKeyRingStore($this->directory);
        $ring = KeyRing::initial('app', KeyRingTest::current(1));
        $store->save($ring);
        $store->save($ring->with([KeyRingTest::current(1)]));

        try {
            $store->save($ring->with([KeyRingTest::current(1), KeyRingTest::pending(2)]));
            self::fail('A stale ring saved.');
        } catch (StaleKeyRing $staleKeyRing) {
            self::assertSame('The key ring of secret "app" was read at revision 1 but the store holds revision 2: read it again and replay the step.', $staleKeyRing->getMessage());
        }

        self::assertSame([1], KeyRingTest::versions($store->load('app')?->keys() ?? []));

        $this->expectException(StaleKeyRing::class);
        $this->expectExceptionMessageIsOrContains('holds none');

        $store->save(new KeyRing('other', 2, [KeyRingTest::current(1)]));
    }

    public function testTheLockIsReleasedAfterAStaleSave(): void
    {
        $store = new FileKeyRingStore($this->directory);
        $ring = KeyRing::initial('app', KeyRingTest::current(1));
        $store->save($ring);

        try {
            $store->save($ring);
        } catch (StaleKeyRing) {
        }

        $lock = fopen($this->directory.'/app.lock', 'c');
        self::assertNotFalse($lock);
        self::assertTrue(flock($lock, \LOCK_EX | \LOCK_NB));
        fclose($lock);
    }

    public function testTheDirectoryExists(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs(\sprintf('The key ring directory "%s/missing" exists.', $this->directory));

        new FileKeyRingStore($this->directory.'/missing');
    }

    public function testASecretNameIsCheckedBeforeAPathIsBuilt(): void
    {
        $this->expectException(InvalidConfiguration::class);

        new FileKeyRingStore($this->directory)->load('../app');
    }

    public function testAFileHoldsTheRingOfItsOwnSecret(): void
    {
        file_put_contents($this->directory.'/app.json', KeyRingDocument::encode(KeyRing::initial('other', KeyRingTest::current(1))));

        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The file of secret "app" holds the key ring of secret "other".');

        new FileKeyRingStore($this->directory)->load('app');
    }

    public function testAFileTooLargeIsRefusedWithoutBeingReadWhole(): void
    {
        file_put_contents($this->directory.'/app.json', str_repeat(' ', KeyRingDocument::MAX_BYTES + 10));

        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" does not read: a key ring document holds 262144 bytes at most.');

        new FileKeyRingStore($this->directory)->load('app');
    }

    public function testAnUnreadableFileIsAStorageFailure(): void
    {
        file_put_contents($this->directory.'/app.json', '{}');
        chmod($this->directory.'/app.json', 0o000);

        if (is_readable($this->directory.'/app.json')) {
            self::markTestSkipped('The superuser reads every file.');
        }

        $this->expectException(StorageFailure::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" could not be read.');

        new FileKeyRingStore($this->directory)->load('app');
    }

    public function testAnUnwritableDirectoryIsAStorageFailure(): void
    {
        $store = new FileKeyRingStore($this->directory);
        chmod($this->directory, 0o500);
        $this->skipForTheSuperuser($this->directory);

        $this->expectException(StorageFailure::class);
        $this->expectExceptionMessageIs(\sprintf('The lock of secret "app" could not be opened in "%s".', $this->directory));

        $store->save(KeyRing::initial('app', KeyRingTest::current(1)));
    }

    public function testATemporaryFileThatCannotBeCreatedIsAStorageFailure(): void
    {
        $store = new FileKeyRingStore($this->directory);
        touch($this->directory.'/app.lock');
        chmod($this->directory, 0o500);
        $this->skipForTheSuperuser($this->directory);

        $this->expectException(StorageFailure::class);
        $this->expectExceptionMessageIs(\sprintf('The key ring of secret "app" could not be written in "%s".', $this->directory));

        $store->save(KeyRing::initial('app', KeyRingTest::current(1)));
    }

    public function testARenameThatFailsLeavesNoTemporaryFile(): void
    {
        $store = new FileKeyRingStore($this->directory);
        mkdir($this->directory.'/app.json');
        file_put_contents($this->directory.'/app.json/blocker', 'x');

        try {
            $store->save(KeyRing::initial('app', KeyRingTest::current(1)));
            self::fail('A ring renamed over a directory.');
        } catch (StorageFailure $storageFailure) {
            self::assertSame(\sprintf('The key ring of secret "app" could not be written in "%s".', $this->directory), $storageFailure->getMessage());
        } finally {
            unlink($this->directory.'/app.json/blocker');
            rmdir($this->directory.'/app.json');
        }

        self::assertSame(['.', '..', 'app.lock'], scandir($this->directory));
    }

    private function skipForTheSuperuser(string $directory): void
    {
        clearstatcache();

        if (is_writable($directory)) {
            self::markTestSkipped('The superuser writes every directory.');
        }
    }
}
