<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Domain;

use Phil\CommerceQuickOrderBundle\Domain\Paste\PastedText;
use Phil\CommerceQuickOrderBundle\Domain\WantedLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WantedLine::class)]
final class WantedLineTest extends TestCase
{
    public function testTheKeyOfALineFollowsItsCodeItsQuantityAndItsTwins(): void
    {
        $keys = $this->keys("TEA1\t2\nTEA\t12\nCUP\t2\nTEA1\t2");

        self::assertCount(4, array_unique($keys));
        self::assertStringEndsWith('-1-2', $keys[0]);
        self::assertStringEndsWith('-1-1', $keys[1]);
        self::assertStringEndsWith('-1-1', $keys[2]);
        self::assertStringEndsWith('-2-2', $keys[3]);
        self::assertSame([$keys[2], $keys[1]], $this->keys("CUP\t2\nTEA\t12"), 'Its number changes nothing.');
    }

    public function testTheCodeAndTheQuantityAreNotReadTogether(): void
    {
        [$first, $second] = $this->keys("TEA1\t2\nTEA\t12");

        self::assertNotSame(substr($first, 0, 32), substr($second, 0, 32));
    }

    /**
     * @return list<string>
     */
    private function keys(string $pasted): array
    {
        return array_map(static fn (WantedLine $line): string => $line->key, WantedLine::keyed(array_map(WantedLine::pasted(...), PastedText::parse($pasted, 10, 1_000)->lines)));
    }
}
