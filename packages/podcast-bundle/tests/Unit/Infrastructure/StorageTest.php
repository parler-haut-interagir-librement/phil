<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Infrastructure;

use InvalidArgumentException;
use Override;
use Phil\PodcastBundle\Infrastructure\Audio\FilesystemAudioStorage;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Cache\CacheInterface;

#[CoversClass(CachedSalts::class)]
#[CoversClass(FilesystemAudioStorage::class)]
final class StorageTest extends TestCase
{
    private const string FOLDER = '01a2afb6-1e0b-7b55-88f5-c554316961c1';

    private const string KEY = self::FOLDER.'/01a2afb6-1e0b-7b55-88f5-c554316961c2.mp3';

    private string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-podcast-bundle-test/'.bin2hex(random_bytes(8));
        new Filesystem()->dumpFile($this->directory.'/file', 'abc');
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAFileIsKeptOutOfTheReachOfOthers(): void
    {
        $storage = new FilesystemAudioStorage($this->directory.'/audio/');
        self::assertNull($storage->path(self::KEY));
        $umask = umask(0);
        $storage->write(self::KEY, $this->directory.'/file');
        umask($umask);
        $path = $this->directory.'/audio/'.self::KEY;
        self::assertSame($path, $storage->path(self::KEY));
        self::assertStringEqualsFile($path, 'abc');
        self::assertSame(['750', '640'], [decoct((int) fileperms(\dirname($path)) & 0o777), decoct((int) fileperms($path) & 0o777)]);
        self::assertFileDoesNotExist($path.'.part');

        $other = str_replace('.mp3', '.m4a', self::KEY);
        $storage->write($other, $this->directory.'/file');
        $storage->delete(self::KEY);
        self::assertSame([null, true], [$storage->path(self::KEY), null !== $storage->path($other)]);
        $storage->delete(self::KEY);
        $storage->delete($other);
        self::assertDirectoryDoesNotExist(\dirname($path));
        self::assertDirectoryExists($this->directory.'/audio');
    }

    public function testAFailureLeavesNothing(): void
    {
        $storage = new FilesystemAudioStorage($this->directory.'/audio');

        try {
            $storage->write(self::KEY, $this->directory.'/none');
            self::fail('Nothing was written.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The audio file cannot be written.', $runtimeException->getMessage());
        }

        // A directory in the way of the draft, beside the file.
        $draft = $this->directory.'/audio/'.self::KEY.'.part';
        new Filesystem()->mkdir($draft.'/taken');

        try {
            $storage->write(self::KEY, $this->directory.'/file');
            self::fail('Nothing was written.');
        } catch (RuntimeException) {
            self::assertNull($storage->path(self::KEY));
        }

        new Filesystem()->remove($draft);

        // A directory in the way of the last step, the renaming.
        new Filesystem()->mkdir($this->directory.'/audio/'.self::KEY.'/taken');

        try {
            $storage->write(self::KEY, $this->directory.'/file');
            self::fail('Nothing was written.');
        } catch (RuntimeException) {
            self::assertFileDoesNotExist($this->directory.'/audio/'.self::KEY.'.part');
        }

        self::assertNull($storage->path(self::KEY));
        $this->expectExceptionObject(new RuntimeException('The directory of the audio files cannot be created.'));
        new FilesystemAudioStorage($this->directory.'/file')->write(self::KEY, $this->directory.'/file');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keys(): iterable
    {
        yield 'up' => ['../'.self::KEY];
        yield 'up in the middle' => [self::FOLDER.'/../../../../../../../../etc/hosts.mp3'];
        yield 'absolute' => ['/etc/hosts'];
        yield 'a line more' => [self::KEY."\n"];
        yield 'none' => [''];
        yield 'without an extension' => [substr(self::KEY, 0, -4)];
    }

    #[DataProvider('keys')]
    public function testAKeyOfAnotherShapeIsRefused(string $key): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The key of the audio file is not one of the bundle.'));
        new FilesystemAudioStorage($this->directory)->path($key);
    }

    public function testTwoServersOfOneDayShareItsSalt(): void
    {
        $salts = new CachedSalts(new FilesystemAdapter('', 0, $this->directory.'/cache'));
        $other = new CachedSalts(new FilesystemAdapter('', 0, $this->directory.'/cache'));
        self::assertSame(['a', 'a', 'a'], [$salts->claim('1', 'a', 60), $other->claim('1', 'b', 60), $salts->claim('1', 'c', 60)]);

        // The next day, before the entry expires: only the new salt stays on the disk.
        self::assertSame(['d', 'd'], [$other->claim('2', 'd', 60), $salts->claim('2', 'e', 60)]);
        self::assertCount(1, Finder::create()->files()->in($this->directory.'/cache'));
    }

    /**
     * A cache may renew an entry before it expires, which would count the listeners of the day twice.
     */
    public function testASaltIsNeverRenewedEarly(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::exactly(2))->method('get')->with('phil_podcast.salt', self::anything(), 0.0)->willReturnOnConsecutiveCalls(['id' => '1', 'salt' => 'a'], ['id' => '2', 'salt' => 'b']);
        $cache->expects(self::once())->method('delete')->with('phil_podcast.salt');
        self::assertSame('b', new CachedSalts($cache)->claim('2', 'b', 60));
    }

    public function testASaltIsForgottenWhenItsDayEnds(): void
    {
        $salts = new CachedSalts(new FilesystemAdapter('', 0, $this->directory.'/cache'));
        self::assertSame('a', $salts->claim('1', 'a', 1));
        usleep(1_100_000);
        self::assertSame('b', $salts->claim('1', 'b', 60));
    }
}
