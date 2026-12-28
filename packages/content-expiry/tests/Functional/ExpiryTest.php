<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional;

use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Event\ExpiryBlocked;
use Phil\ContentExpiry\Expiration;
use Phil\ContentExpiry\MissedDates;
use Phil\ContentExpiry\Reviews;
use Phil\TrashBundle\Application\Trash;
use Phil\TrashBundle\Domain\Model\TrashItem;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * An expiry end to end, with the real scheduler, trash and audit trail.
 */
#[CoversNamespace('Phil\ContentExpiry')]
final class ExpiryTest extends ExpiryTestCase
{
    /**
     * A draft in progress refuses the move: the schedule gives up, the team is told each day, and the move is made once
     * the draft is published.
     */
    public function testAnActionThatIsRefusedIsTriedAgainEachDay(): void
    {
        $article = $this->online('article', 'en');
        $page = Publication::of($article, 'en');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'move', 'archives');
        $this->contents()->edit($article, 'en', ['excerptTitle' => 'Not finished']);

        foreach (['2027-04-01 00:00 UTC', '2027-04-01 00:01 UTC', '2027-04-01 00:02 UTC'] as $attempt) {
            self::assertSame(1, $this->runAt($attempt)->failed);
        }

        self::assertSame(0, $this->runAt('2027-04-01 00:03 UTC')->failed);
        $reason = 'The content has a draft in progress, which the move would publish.';
        self::assertSame($reason, $this->record($page)->blockedReason);
        self::assertStringContainsString('Secret en', (string) $this->request('/en/articles/secret')->getContent());

        foreach (['2027-04-02 06:00 UTC', '2027-04-03 06:00 UTC'] as $day => $moment) {
            $this->clock()->modify($moment);
            self::assertSame(1, $this->service(MissedDates::class)->run()->expiries);
            self::assertSame($reason, $this->announcements()->of(ExpiryBlocked::class)[$day]->reason ?? null);

            foreach (range(1, 3) as $minute) {
                self::assertSame(1, $this->runAt('+1 minute')->failed, (string) $minute);
            }
        }

        $this->contents()->publish($article, 'en');
        $this->clock()->modify('2027-04-04 06:00 UTC');
        $this->service(MissedDates::class)->run();
        self::assertSame(1, $this->runAt('+1 minute')->applied);
        self::assertSame('archives', $this->contents()->live($article, 'en')['section']);
        self::assertNull($this->record($page)->blockedReason);
    }

    /**
     * Restored before the daily run or after it, the content is published again without a word from its old date.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAContentBackFromTheTrashLosesItsExpiry(bool $isClosed): void
    {
        $article = $this->online('article', 'en', 'fr');
        $page = Publication::of($article, 'en');
        $french = Publication::of($article, 'fr');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'trash');
        $this->planner()->expireAt('ada', $french, self::at('2027-04-01 UTC'), 'trash');

        self::assertGreaterThan(0, $this->runAt('2027-04-01 UTC')->applied);
        self::assertSame(404, $this->request('/en/articles/secret')->getStatusCode());

        if ($isClosed) {
            $this->service(Expiration::class)->closeGone();
        }

        $item = $this->entityManager()->getRepository(TrashItem::class)->findAll()[0] ?? null;
        self::assertInstanceOf(TrashItem::class, $item);
        $this->service(Trash::class)->restore($item);

        foreach ([$page, $french] as $language) {
            $record = $this->record($language);
            self::assertFalse($record->isClosed());
            self::assertNull($record->expiresAt);
            self::assertEquals(self::at('2027-04-01 UTC'), $record->removedExpiresAt);
        }

        $this->contents()->edit($article, 'en', ['excerptTitle' => 'Back', 'slug' => 'back']);
        $this->contents()->publish($article, 'en');

        self::assertSame(200, $this->request('/en/articles/back')->getStatusCode());
        self::assertSame(0, $this->runAt('2027-04-02 UTC')->applied);
        self::assertSame(200, $this->request('/en/articles/back')->getStatusCode());
    }

    public function testWhatWasDoneIsInTheAuditTrail(): void
    {
        $article = $this->online('article', 'en');
        $page = Publication::of($article, 'en');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'mark');
        $this->service(Reviews::class, 'test.reviews')->verify('ada', $page, 1);
        $this->runAt('2027-04-01 UTC');
        $this->contents()->delete($article);
        $this->service(Expiration::class)->closeGone();

        $rows = [...$this->service(AuditRowRepository::class)->rows('content')];
        self::assertSame([['content.expiry.planned', 'ada'], ['content.verified', 'ada'], ['content.expired', null], ['content.expiry.closed', null]], array_map(static fn (AuditRow $row): array => [$row->facts->action, $row->facts->actor], $rows));
    }
}
