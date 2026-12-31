<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchiveRefused::class)]
final class ArchiveRefusedTest extends TestCase
{
    public function testEveryProblemHasItsMessage(): void
    {
        $messages = array_map(static fn (ArchiveProblem $reason): string => new ArchiveRefused($reason)->getMessage(), ArchiveProblem::cases());

        self::assertSame($messages, array_unique($messages));
    }

    public function testTheMessageNamesTheEntryAndTheLimit(): void
    {
        $archiveRefused = new ArchiveRefused(ArchiveProblem::EntryTooLarge, 'a.txt', 10);

        self::assertSame('A file is larger than 10 bytes once uncompressed. Entry: "a.txt".', $archiveRefused->getMessage());
        self::assertSame(10, $archiveRefused->limit);
        self::assertNull(new ArchiveRefused(ArchiveProblem::NotZip)->limit);
    }

    public function testTheNameOfTheEntryIsShownWithoutItsHiddenCharactersAndCut(): void
    {
        self::assertSame('a?b?c?', new ArchiveRefused(ArchiveProblem::UnsafePath, "a\nb\u{202E}c\xFF")->entry);
        self::assertSame(str_repeat('é', 119).'…', new ArchiveRefused(ArchiveProblem::UnsafePath, str_repeat('é', 200))->entry);
    }

    public function testALimitThatIsNotGivenIsWrittenAsZero(): void
    {
        self::assertSame('The archive holds more than 0 entries.', new ArchiveRefused(ArchiveProblem::TooManyEntries)->getMessage());
    }
}
