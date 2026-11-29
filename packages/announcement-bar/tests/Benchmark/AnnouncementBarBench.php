<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Benchmark;

use DateTimeImmutable;
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;

/**
 * The hot path of every page: a full board of 500 announcements, most of them targeted at other paths, roles or
 * languages, a visitor's stored dismissals read from their cookie, the announcement to show chosen and the cookie
 * pruned, as each request that renders the bar does.
 */
final readonly class AnnouncementBarBench
{
    private Board $board;

    private string $stored;

    private DateTimeImmutable $now;

    public function __construct()
    {
        $announcements = [];
        $closed = Dismissals::none();

        for ($i = 1; $i <= Board::MAX_ANNOUNCEMENTS; ++$i) {
            $announcement = new Announcement(
                'a'.$i,
                'Announcement number '.$i.' of the board, long enough to read like a real message.',
                0 === $i % 50 ? Level::Warning : Level::Info,
                new AnnouncementLink('/notices/'.$i, 'Read more'),
                new DateTimeImmutable('@'.(1_800_000_000 - $i)),
                new DateTimeImmutable('@'.(1_900_000_000 + $i)),
                new Audience(
                    0 === $i % 3 ? Visitors::SignedIn : Visitors::Everyone,
                    0 === $i % 7 ? ['ROLE_STAFF', 'ROLE_VOLUNTEER'] : [],
                    ['/section-'.($i % 20), '/shared'],
                    ['/shared/private'],
                    0 === $i % 2 ? ['fr'] : [],
                ),
            );
            $announcements[] = $announcement;

            if ($i <= Dismissals::MAX_KEYS) {
                $closed = $closed->with($announcement);
            }
        }

        $this->board = new Board($announcements);
        $this->stored = $closed->toString();
        $this->now = new DateTimeImmutable('@1850000000');
    }

    public function benchSelect(): ?string
    {
        $visitor = new Visitor('/shared/page', true, ['ROLE_USER'], 'fr-CA', Dismissals::fromString($this->stored));

        return $this->board->select($visitor, $this->now)?->id;
    }

    public function benchShownAndPrune(): int
    {
        $dismissals = Dismissals::fromString($this->stored);
        $visitor = new Visitor('/section-4/page', false, [], 'en', $dismissals);

        return \count($this->board->shown($visitor, $this->now)) + \strlen($dismissals->prunedTo($this->board->all())->toString());
    }

    public function benchNextChange(): ?int
    {
        return $this->board->nextChange($this->now)?->getTimestamp();
    }
}
