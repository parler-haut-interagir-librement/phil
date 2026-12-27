<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineFeedTokenRepository;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineFeedTokenRepository::class)]
#[CoversClass(EditorialFeeds::class)]
#[CoversClass(FeedToken::class)]
final class EditorialFeedsTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testOnlyTheDigestOfTheSecretIsKept(): void
    {
        $secret = $this->world->feeds->issue('ada');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $secret);
        $row = $this->world->entityManager->getConnection()->fetchAssociative('SELECT * FROM phil_editorial_feed_token');
        self::assertIsArray($row);
        self::assertSame(['ada', hash('sha256', 'ada'), hash('sha256', $secret)], [$row['person'], $row['person_hash'], $row['digest']]);
        self::assertStringNotContainsString($secret, (string) json_encode($row));
    }

    public function testANewAddressRevokesTheOneBefore(): void
    {
        $old = $this->world->feeds->issue('ada');
        $other = $this->world->feeds->issue('Ada');
        $new = $this->world->feeds->issue('ada');
        self::assertSame([false, true, true], [$this->opens($old), $this->opens($other), $this->opens($new)]);
        $this->world->feeds->revoke('ada');
        $this->world->feeds->revoke('nobody');
        self::assertSame([false, true], [$this->opens($new), $this->opens($other)]);
        self::assertNull($this->world->feeds->issuedAt('ada'));
        self::assertSame('2026-05-06 12:00', $this->world->feeds->issuedAt('Ada')?->format('Y-m-d H:i'));
    }

    public function testASecretIsReadAsItIsOnly(): void
    {
        $secret = $this->world->feeds->issue('ada');

        foreach ([substr($secret, 1), $secret.'0', "{$secret}\n", 'x'.$secret, strtoupper($secret).'', str_repeat('g', 64), '', str_repeat('0', 64)] as $wrong) {
            self::assertSame($wrong === $secret, $this->opens($wrong), $wrong);
        }
    }

    public function testTheRightToSeeIsAskedAtEachReading(): void
    {
        $secret = $this->world->feeds->issue('ada');
        $this->world->access->closed = ['ada'];
        self::assertFalse($this->opens($secret));
        $this->world->access->closed = [];
        self::assertTrue($this->opens($secret));
    }

    /**
     * From a month before to a year after, the end excluded.
     */
    public function testWhatTheStreamHolds(): void
    {
        foreach (['Too old' => '2026-04-06 11:59:59', 'A month' => '2026-04-06 12:00', 'A year' => '2027-05-06 11:59:59', 'Too far' => '2027-05-06 12:00'] as $title => $at) {
            $this->world->item($title, ItemState::Ready, $at, 'a-secret-author');
        }

        $stream = $this->world->feeds->read($this->world->feeds->issue('ada'), "Name\r\nX-EVIL:1");
        self::assertIsString($stream);
        preg_match_all('/^SUMMARY:(.*?)\r$/m', $stream, $titles);
        self::assertSame(['A month', 'A year'], $titles[1]);
        self::assertStringContainsString('@site.example', $stream);
        self::assertStringNotContainsString('a-secret-author', $stream);
        self::assertStringNotContainsString("\nX-EVIL", $stream);
        self::assertStringContainsString('DTSTAMP:20260506T120000Z', $stream);
    }

    public function testNothingIsReadWithoutADomain(): void
    {
        $feeds = new EditorialFeeds($this->world->tokens, $this->world->calendar, $this->world->access, $this->world->clock);
        self::assertSame([false, true], [$feeds->isEnabled(), $this->world->feeds->isEnabled()]);
        self::assertNull($feeds->read($feeds->issue('ada'), 'Calendar'));
    }

    private function opens(string $secret): bool
    {
        return null !== $this->world->feeds->read($secret, 'Calendar');
    }
}
