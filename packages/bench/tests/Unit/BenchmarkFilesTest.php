<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\BenchmarkFiles;
use Phil\Bench\Exception\InvalidSetting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(BenchmarkFiles::class)]
final class BenchmarkFilesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = realpath(sys_get_temp_dir()).'/phil-bench-files-'.bin2hex(random_bytes(6));

        foreach (['b/ZBench.php', 'a/ABench.php', 'a/Helper.php', 'a/Bench.txt', 'vendor/x/VendorBench.php', 'a/node_modules/NodeBench.php'] as $file) {
            new Filesystem()->dumpFile($this->directory.'/'.$file, '');
        }
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheBenchmarksOfTheDirectoriesAreSortedAndListedOnce(): void
    {
        self::assertSame(
            [$this->directory.'/a/ABench.php', $this->directory.'/b/ZBench.php'],
            BenchmarkFiles::in([$this->directory.'/b', $this->directory, $this->directory.'/a/../a/ABench.php']),
        );
    }

    public function testAFileIsTakenWhateverItsName(): void
    {
        self::assertSame(
            [$this->directory.'/a/ABench.php', $this->directory.'/a/Helper.php'],
            BenchmarkFiles::in([$this->directory.'/a/Helper.php', $this->directory.'/a']),
        );
    }

    public function testAPathThatDoesNotExistIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('No file or directory at "/nowhere/at/all".'));

        BenchmarkFiles::in(['/nowhere/at/all']);
    }
}
