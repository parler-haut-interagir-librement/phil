<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Unit;

use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Exception\InvalidLimits;
use Phil\ZipReader\JsonValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonValues::class)]
final class JsonValuesTest extends TestCase
{
    #[DataProvider('texts')]
    public function testTheValuesOfATextAreCounted(string $json, int $values): void
    {
        $counter = new JsonValues($values);
        $counter->add($json);

        // Exactly the limit: one value more is refused.
        try {
            $counter->add('1');
            self::fail('The text holds fewer values.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame($values, $archiveRefused->limit);
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function texts(): iterable
    {
        yield 'number' => ['12', 1];
        yield 'list' => ['[1,2,3]', 4];
        yield 'object' => ['{"a":1,"b":2}', 3];
        yield 'signs in a text' => ['["[,{,"]', 2];
        yield 'escaped quote' => ['["a\\",[,",1]', 3];
        yield 'list after an escaped backslash' => ['["a\\\\",[1,"b"]]', 5];
        yield 'escaped backslash before the last quote' => ['["a\\\\",1]', 3];
    }

    public function testTheTextsOfOneArchiveAreCountedTogether(): void
    {
        $values = new JsonValues(7);
        $values->add('[1,2,3]');

        try {
            $values->add('[1,2,3]');
            self::fail('The text is accepted.');
        } catch (ArchiveRefused $archiveRefused) {
            self::assertSame(ArchiveProblem::TooManyJsonValues, $archiveRefused->reason);
            self::assertSame(7, $archiveRefused->limit);
        }
    }

    public function testALimitBelowOneIsRefused(): void
    {
        $this->expectException(InvalidLimits::class);

        new JsonValues(0);
    }
}
