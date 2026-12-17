<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use Phil\FraudSignalsBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Exception\IOException;

#[CoversClass(ListFiles::class)]
#[CoversClass(ListSource::class)]
final class ListFilesTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-fraud-signals-bundle-lists-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->paths(glob($this->directory.'/{,.}*', \GLOB_BRACE)) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if (is_dir($this->directory)) {
            chmod($this->directory, 0o755);
            rmdir($this->directory);
        }
    }

    public function testAListIsReadFromItsFile(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "# exit nodes\n192.0.2.1\n2001:db8::/32\n");
        $files->write($this->directory.'/email.disposable.txt', "mailinator.com\n");

        $ranges = $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);
        self::assertSame(2, $ranges->count());
        self::assertTrue($ranges->contains('2001:db8::1'));
        self::assertTrue($files->domains('email.disposable', $this->directory.'/email.disposable.txt', 10)->containsEmail('a@eu.mailinator.com'));
    }

    public function testAMissingFileReadsAsAnEmptyListWithAWarning(): void
    {
        $logger = new RecordingLogger();
        $files = new ListFiles($logger);

        self::assertSame(0, $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->count());
        self::assertSame(0, $files->domains('email.disposable', $this->directory, 10)->count(), 'a directory is no list');
        self::assertCount(2, $logger->records);
        self::assertSame('warning', $logger->records[0][0]);
        self::assertSame(['signal' => 'ip.tor', 'file' => $this->directory.'/ip.tor.txt'], $logger->records[0][2]);
        self::assertStringContainsString('phil:fraud-signals:fetch-lists', (string) $logger->records[0][1]);
    }

    public function testWithoutALoggerAMissingFileStillReadsAsEmpty(): void
    {
        self::assertSame(0, new ListFiles()->domains('email.disposable', $this->directory.'/none.txt', 10)->count());
    }

    public function testAFileThatCannotBeReadReadsAsEmptyWithAWarning(): void
    {
        $files = new ListFiles($logger = new RecordingLogger());
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n");
        chmod($this->directory.'/ip.tor.txt', 0);

        if (is_readable($this->directory.'/ip.tor.txt')) {
            self::markTestSkipped('The tests run as a user every file is readable to.');
        }

        self::assertSame(0, $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->count());
        self::assertCount(1, $logger->records);
    }

    public function testAFileThatIsNoListIsRefused(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\nnot an address\n");

        $this->expectException(InvalidList::class);
        $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);
    }

    public function testAFileLongerThanTheBoundIsRefusedRatherThanCut(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/email.long.txt', str_repeat("a.example\n", intdiv(ListFiles::MAX_BYTES, 10)).'b.example');

        $this->expectException(InvalidList::class);
        $this->expectExceptionMessageIsOrContains('longer than');
        $files->domains('email.long', $this->directory.'/email.long.txt', 10);
    }

    public function testTheBoundOfTheEntriesHolds(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n198.51.100.1\n");

        $this->expectException(InvalidList::class);
        $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 1);
    }

    public function testWritingReplacesTheWholeFileAndLeavesNothingBeside(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n198.51.100.1\n");
        $files->write($this->directory.'/ip.tor.txt', "203.0.113.1\n");

        self::assertSame("203.0.113.1\n", file_get_contents($this->directory.'/ip.tor.txt'));
        self::assertSame(['ip.tor.txt'], array_values(array_diff($this->paths(scandir($this->directory)), ['.', '..'])));
        self::assertSame(0o666 & ~umask(), fileperms($this->directory.'/ip.tor.txt') & 0o777);
    }

    public function testADirectoryThatCannotBeWrittenToIsReported(): void
    {
        mkdir($this->directory);
        chmod($this->directory, 0o555);

        if (is_writable($this->directory)) {
            self::markTestSkipped('The tests run as a user every directory is writable to.');
        }

        $this->expectException(IOException::class);
        new ListFiles()->write($this->directory.'/ip.tor.txt', "192.0.2.1\n");
    }

    public function testAListIsReadAgainWhenItsFileChanges(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n");

        $before = $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);

        self::assertSame($before, $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10), 'the same version is read once');

        $files->write($this->directory.'/ip.tor.txt', "198.51.100.1\n");
        $after = $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);

        self::assertTrue($after->contains('198.51.100.1'));
        self::assertFalse($after->contains('192.0.2.1'));
    }

    public function testAMissingFileWarnsOnceThenIsReadOnceWritten(): void
    {
        $files = new ListFiles($logger = new RecordingLogger());
        $files->domains('email.disposable', $this->directory.'/email.disposable.txt', 10);
        $files->domains('email.disposable', $this->directory.'/email.disposable.txt', 10);

        self::assertCount(1, $logger->records);

        $files->write($this->directory.'/email.disposable.txt', "mailinator.com\n");

        self::assertTrue($files->domains('email.disposable', $this->directory.'/email.disposable.txt', 10)->containsEmail('a@mailinator.com'));
        self::assertCount(1, $logger->records);
    }

    public function testAFileFixedAfterItWasRefusedIsRead(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "not an address\n");

        try {
            $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);
            self::fail('A file that is no list is refused.');
        } catch (InvalidList) {
        }

        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n");

        self::assertSame(1, $files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->count());
    }

    public function testAnotherWorkerTakesTheListFromTheCache(): void
    {
        $cache = new ArrayAdapter();
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $this->write('ip.tor.txt', "192.0.2.1\n"), 10);
        $keys = array_keys($cache->getValues());
        self::assertCount(1, $keys);
        self::assertStringStartsWith('phil_fraud_signals.list.', (string) $keys[0]);
        // What the other worker finds in the cache is what it answers with, without reading the file.
        $cache->save($cache->getItem((string) $keys[0])->set(IpRangeList::fromText("203.0.113.1\n")));

        self::assertTrue(new ListFiles(cache: $cache)->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->contains('203.0.113.1'));
    }

    public function testTheWorkerKeepsWhatItReadWithoutAskingTheCacheAgain(): void
    {
        $cache = new ArrayAdapter();
        $files = new ListFiles(cache: $cache);
        $files->ipRanges('ip.tor', $this->write('ip.tor.txt', "192.0.2.1\n"), 10);

        $cache->clear();

        self::assertTrue($files->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->contains('192.0.2.1'));
        self::assertSame([], $cache->getValues());
    }

    public function testACachedListOfTheOtherKindIsNotTaken(): void
    {
        $cache = new ArrayAdapter();
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $this->write('ip.tor.txt', "192.0.2.1\n"), 10);
        $key = (string) array_key_first($cache->getValues());
        $cache->save($cache->getItem($key)->set(DomainList::fromText("mailinator.com\n")));

        self::assertTrue(new ListFiles(cache: $cache)->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10)->contains('192.0.2.1'));
        self::assertInstanceOf(IpRangeList::class, $cache->getItem($key)->get(), 'the list read replaces it');
    }

    public function testAMissingFileIsNotCached(): void
    {
        $cache = new ArrayAdapter();
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $this->directory.'/ip.tor.txt', 10);

        self::assertSame([], $cache->getValues());
    }

    public function testTheBoundIsPartOfTheVersionOfAList(): void
    {
        $files = new ListFiles();
        $file = $this->write('ip.tor.txt', "192.0.2.1\n198.51.100.1\n");
        self::assertSame(2, $files->ipRanges('ip.tor', $file, 10)->count());

        $this->expectException(InvalidList::class);
        $files->ipRanges('ip.tor', $file, 1);
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function changes(): iterable
    {
        yield 'the time alone' => ["192.0.2.2\n", false, true];
        yield 'the size alone' => ["192.0.2.22\n", false, false];
        yield 'the inode alone' => ["192.0.2.2\n", true, false];
    }

    #[DataProvider('changes')]
    public function testEachPartOfTheVersionTellsAChange(string $text, bool $renamed, bool $later): void
    {
        $files = new ListFiles();
        $file = $this->write('ip.tor.txt', "192.0.2.1\n");
        $files->ipRanges('ip.tor', $file, 10);
        $stat = $this->stat($file);

        if ($renamed) {
            $files->write($file, $text);
        } else {
            file_put_contents($file, $text);
        }

        touch($file, $stat['mtime'] + ($later ? 10 : 0));
        clearstatcache();
        $after = $this->stat($file);
        self::assertSame([$renamed, $later, \strlen($text) !== $stat['size']], [$after['ino'] !== $stat['ino'], $after['mtime'] !== $stat['mtime'], $after['size'] !== $stat['size']]);

        self::assertFalse($files->ipRanges('ip.tor', $file, 10)->contains('192.0.2.1'));
    }

    public function testTwoFilesOfOneKindAreTwoLists(): void
    {
        $files = new ListFiles();

        self::assertTrue($files->ipRanges('ip.tor', $this->write('a.txt', "192.0.2.1\n"), 10)->contains('192.0.2.1'));
        self::assertTrue($files->ipRanges('ip.tor', $this->write('b.txt', "198.51.100.1\n"), 10)->contains('198.51.100.1'));
    }

    public function testOneFileReadAsBothKindsIsTwoLists(): void
    {
        $files = new ListFiles();
        $file = $this->write('both.txt', "# nothing yet\n");

        self::assertSame(0, $files->ipRanges('ip.tor', $file, 10)->count());
        self::assertSame(0, $files->domains('email.disposable', $file, 10)->count());
    }

    public function testAnotherWorkerReadsAFileChangedSinceTheCache(): void
    {
        $cache = new ArrayAdapter();
        $file = $this->write('ip.tor.txt', "192.0.2.1\n");
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $file, 10);
        new ListFiles()->write($file, "198.51.100.1\n");

        self::assertTrue(new ListFiles(cache: $cache)->ipRanges('ip.tor', $file, 10)->contains('198.51.100.1'));
    }

    public function testAnotherWorkerWithALowerBoundRefusesTheCachedList(): void
    {
        $cache = new ArrayAdapter();
        $file = $this->write('ip.tor.txt', "192.0.2.1\n198.51.100.1\n");
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $file, 10);

        $this->expectException(InvalidList::class);
        new ListFiles(cache: $cache)->ipRanges('ip.tor', $file, 1);
    }

    public function testASourceCountsItsEntriesAsTheSignalReadsThem(): void
    {
        $ip = new ListSource('ip.tor', true, '/lists/ip.tor.txt', null, 10);
        $email = new ListSource('email.disposable', false, '/lists/email.disposable.txt', 'https://lists.example/disposable.txt', 10);

        self::assertSame(1, $ip->entries("192.0.2.0/24\n192.0.2.7\n"), 'the address inside the network merges with it');
        self::assertSame(2, $email->entries("a.example\nb.example\n"));

        $this->expectException(InvalidList::class);
        $email->entries("192.0.2.0/24 x\n!");
    }

    /**
     * @return array{mtime: int, size: int, ino: int}
     */
    private function stat(string $file): array
    {
        $stat = stat($file);
        self::assertIsArray($stat);

        return ['mtime' => $stat['mtime'], 'size' => $stat['size'], 'ino' => $stat['ino']];
    }

    private function write(string $name, string $text): string
    {
        new ListFiles()->write($this->directory.'/'.$name, $text);

        return $this->directory.'/'.$name;
    }

    /**
     * @param list<string>|false $paths
     *
     * @return list<string>
     */
    private function paths(array|false $paths): array
    {
        return false === $paths ? [] : $paths;
    }
}
