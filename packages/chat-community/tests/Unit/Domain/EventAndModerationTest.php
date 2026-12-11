<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Phil\ChatCommunity\Domain\Moderation\SanctionKind;
use Phil\ChatCommunity\Domain\Server\JoinConsent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommunityEvent::class)]
#[CoversClass(Sanction::class)]
#[CoversClass(JoinConsent::class)]
final class EventAndModerationTest extends TestCase
{
    public function testAnEventKeepsWhatTheSiteSays(): void
    {
        $event = new CommunityEvent('42', str_repeat('é', 100), str_repeat('é', 100), new DateTimeImmutable('2026-12-12 19:00'), new DateTimeImmutable('2026-12-12 19:00:01'), str_repeat('é', 1000), true);

        self::assertSame('42', $event->siteId);
        self::assertSame(1000, mb_strlen((string) $event->description));
        self::assertTrue($event->cancelled);
        self::assertFalse(new CommunityEvent('42', 'Game night', 'Library', new DateTimeImmutable('2026-12-12 19:00'), new DateTimeImmutable('2026-12-12 22:00'))->cancelled);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string|null}>
     */
    public static function badEvents(): iterable
    {
        yield 'no site id' => ['', 'Name', 'Place', '22:00', null];
        yield 'empty name' => ['1', '', 'Place', '22:00', null];
        yield 'long name' => ['1', str_repeat('é', 101), 'Place', '22:00', null];
        yield 'empty location' => ['1', 'Name', '', '22:00', null];
        yield 'long location' => ['1', 'Name', str_repeat('é', 101), '22:00', null];
        yield 'empty description' => ['1', 'Name', 'Place', '22:00', ''];
        yield 'long description' => ['1', 'Name', 'Place', '22:00', str_repeat('é', 1001)];
        yield 'ends when it starts' => ['1', 'Name', 'Place', '19:00', null];
        yield 'ends before it starts' => ['1', 'Name', 'Place', '18:00', null];
    }

    #[DataProvider('badEvents')]
    public function testAnEventIsRefusedWhenTheServiceCouldNotShowIt(string $siteId, string $name, string $location, string $end, ?string $description): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CommunityEvent($siteId, $name, $location, new DateTimeImmutable('2026-12-12 19:00'), new DateTimeImmutable('2026-12-12 '.$end), $description);
    }

    public function testASanctionIsActiveUntilItsEndOnly(): void
    {
        $end = new DateTimeImmutable('2026-12-10 12:00:00');
        $sanction = new Sanction('5', SanctionKind::Timeout, $end);

        self::assertTrue($sanction->isActiveAt($end->modify('-1 second')));
        self::assertFalse($sanction->isActiveAt($end));
        self::assertFalse($sanction->isActiveAt($end->modify('+1 day')));
        self::assertTrue(new Sanction('5', SanctionKind::Timeout, null)->isActiveAt($end));
    }

    public function testAConsentBelongsToAMember(): void
    {
        self::assertSame('5', new JoinConsent('5', new DateTimeImmutable())->memberId);

        $this->expectException(InvalidArgumentException::class);
        new JoinConsent('', new DateTimeImmutable());
    }
}
