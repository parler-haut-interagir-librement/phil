<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use Phil\LiveChat\Exception\InvalidLimit;
use Phil\LiveChat\LiveChatLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveChatLimits::class)]
#[CoversClass(InvalidLimit::class)]
final class LiveChatLimitsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $limits = new LiveChatLimits();

        self::assertSame(100, $limits->queueSize);
        self::assertSame(5, $limits->agentChats);
        self::assertSame(3, $limits->transcripts);
        self::assertSame(1800, $limits->idleSeconds);
        self::assertSame(30, $limits->retentionDays);
        self::assertSame(500, $limits->transcriptMessages);
    }

    public function testOneIsTheSmallestLimit(): void
    {
        $limits = new LiveChatLimits(1, 1, 1, 1, 1, 1);

        self::assertSame(1, $limits->queueSize);
        self::assertSame(1, $limits->transcriptMessages);
    }

    /**
     * @return iterable<string, array{array<string, int>, string}>
     */
    public static function refused(): iterable
    {
        yield 'queue' => [['queueSize' => 0], 'queueSize'];
        yield 'agent' => [['agentChats' => -1], 'agentChats'];
        yield 'transcripts' => [['transcripts' => 0], 'transcripts'];
        yield 'idle' => [['idleSeconds' => 0], 'idleSeconds'];
        yield 'retention' => [['retentionDays' => 0], 'retentionDays'];
        yield 'transcript messages' => [['transcriptMessages' => 0], 'transcriptMessages'];
    }

    /**
     * @param array<string, int> $arguments
     */
    #[DataProvider('refused')]
    public function testALimitIsPositive(array $arguments, string $name): void
    {
        $this->expectException(InvalidLimit::class);
        $this->expectExceptionMessageIs(\sprintf('The limit "%s" is a positive number.', $name));

        new LiveChatLimits(...$arguments);
    }
}
