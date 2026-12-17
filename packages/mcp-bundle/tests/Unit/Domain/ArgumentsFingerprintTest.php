<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use Phil\McpBundle\Domain\Approval\ArgumentsFingerprint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArgumentsFingerprint::class)]
final class ArgumentsFingerprintTest extends TestCase
{
    public function testTheSha256OfTheCanonicalJson(): void
    {
        self::assertSame(hash('sha256', '{"a":"é/1","b":[2,1],"c":1.0}'), ArgumentsFingerprint::of(['c' => 1.0, 'b' => [2, 1], 'a' => 'é/1']));
    }

    public function testKeysInAnyOrderAtAnyDepth(): void
    {
        self::assertSame(
            ArgumentsFingerprint::of(['to' => ['name' => 'A', 'address' => 'a@example.com'], 'subject' => 'Hi']),
            ArgumentsFingerprint::of(['subject' => 'Hi', 'to' => ['address' => 'a@example.com', 'name' => 'A']]),
        );
    }

    public function testKeysSortedAsStrings(): void
    {
        self::assertSame(hash('sha256', '{"10":"b","9":"a"}'), ArgumentsFingerprint::of(['9' => 'a', '10' => 'b']));
    }

    public function testTheOrderOfAListCounts(): void
    {
        self::assertNotSame(ArgumentsFingerprint::of(['ids' => [1, 2]]), ArgumentsFingerprint::of(['ids' => [2, 1]]));
    }

    public function testAnotherValueAnotherFingerprint(): void
    {
        self::assertNotSame(ArgumentsFingerprint::of(['id' => 1]), ArgumentsFingerprint::of(['id' => '1']));
        self::assertNotSame(ArgumentsFingerprint::of(['amount' => 1]), ArgumentsFingerprint::of(['amount' => 1.0]));
    }
}
