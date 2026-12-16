<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Storage;

use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DirectoryFiles::class)]
final class DirectoryFilesTest extends TestCase
{
    private const string FILES = __DIR__.'/../../Fixture/files';

    public function testAKeyNamesAFileOfTheDirectory(): void
    {
        $files = new DirectoryFiles(self::FILES);

        self::assertSame(realpath(self::FILES.'/books/guide.epub'), $files->path('books/guide.epub'));
        self::assertSame('EPUB', $files->read('books/guide.epub'));
        self::assertSame('EPUB', new DirectoryFiles(self::FILES.'/books/..')->read('books/./guide.epub'));
    }

    #[TestWith(['books/missing.pdf'])]
    #[TestWith(['../outside.txt'])]
    #[TestWith(['books/../../outside.txt'])]
    #[TestWith(['books'])]
    #[TestWith([''])]
    public function testAKeyOutsideTheDirectoryOrWithoutAFileNamesNothing(string $key): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(\sprintf('The directory of the downloads holds no file under the key "%s".', $key));

        new DirectoryFiles(self::FILES)->read($key);
    }

    public function testADirectoryThatIsNotThereHoldsNothing(): void
    {
        $this->expectException(RuntimeException::class);

        new DirectoryFiles(self::FILES.'/none')->path('books/guide.epub');
    }

    public function testAFileOfASiblingDirectoryWithTheSamePrefixIsOutside(): void
    {
        $this->expectException(RuntimeException::class);

        new DirectoryFiles(self::FILES.'/boo')->path('../books/guide.epub');
    }
}
