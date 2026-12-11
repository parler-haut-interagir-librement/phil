<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ChatCommunity\Application\ModerationBoard;
use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Phil\ChatCommunity\Domain\Moderation\SanctionKind;
use Phil\ChatCommunity\Tests\Unit\Support\FakeChatService;
use Phil\ChatCommunity\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ModerationBoard::class)]
final class ModerationBoardTest extends TestCase
{
    public function testASanctionPastItsEndIsExpiredAndItsEndIsLogged(): void
    {
        $ended = new DateTimeImmutable('2026-12-09 12:00:00+00:00');
        $active = new Sanction('7', SanctionKind::Timeout, new DateTimeImmutable('2026-12-11 12:00:00+00:00'));
        $service = new FakeChatService();
        $service->sanctions = [new Sanction('7', SanctionKind::Timeout, $ended), $active];

        $logger = new RecordingLogger();

        $sanctions = new ModerationBoard($service, new MockClock('2026-12-10 12:00:00+00:00'), $logger)->activeSanctions('7');

        self::assertSame([$active], $sanctions);
        self::assertSame([['sanctionsOf', '7']], $service->calls);
        self::assertSame([
            ['level' => 'info', 'message' => 'Chat sanction expired', 'context' => ['member_id' => '7', 'kind' => 'timeout', 'ended_at' => $ended]],
        ], $logger->records);
    }

    public function testActiveSanctionsAreKeptInOrderWithoutLogging(): void
    {
        $first = new Sanction('7', SanctionKind::Timeout, null);
        $second = new Sanction('7', SanctionKind::Timeout, new DateTimeImmutable('2026-12-11'));
        $service = new FakeChatService();
        $service->sanctions = [$first, $second];

        $logger = new RecordingLogger();

        self::assertSame([$first, $second], new ModerationBoard($service, new MockClock('2026-12-10'), $logger)->activeSanctions('7'));
        self::assertSame([], $logger->records);
    }
}
