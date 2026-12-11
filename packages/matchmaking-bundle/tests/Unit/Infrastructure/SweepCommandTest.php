<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Infrastructure;

use Phil\Listings\Criteria;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Responder;
use Phil\Listings\ResponseId;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Application\SweepResult;
use Phil\MatchmakingBundle\Infrastructure\Console\SweepCommand;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(SweepCommand::class)]
#[UsesClass(Matchmaking::class)]
#[UsesClass(InMemoryPartnerListings::class)]
#[UsesClass(InMemoryResponses::class)]
#[UsesClass(SweepResult::class)]
final class SweepCommandTest extends TestCase
{
    public function testTheCommandSweepsWithinItsLimitAndWritesCountsOnly(): void
    {
        $clock = new MockClock('2026-12-09T12:00:00Z');
        $policy = KindPolicy::of(ListingKind::of('partners'), lifetimeDays: 30, reminderDays: 3);
        $members = new Members();
        $matchmaking = new Matchmaking(new InMemoryPartnerListings(), $policy, new Responder(new KindPolicies([$policy]), $members, $members, new InMemoryResponses(), $clock), $members, $members, $members, new RecordingEvents(), $clock);

        for ($i = 0; $i <= 101; ++$i) {
            $id = 'L-'.$i;
            $matchmaking->draft(ListingId::of($id), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
            $matchmaking->submit(ListingId::of($id));
        }

        $matchmaking->respond(ListingId::of('L-0'), ResponseId::of('R-1'), MemberId::of('bob'));
        $clock->modify('+31 days');
        $output = new BufferedOutput();
        $command = new SweepCommand($matchmaking);

        self::assertSame(Command::SUCCESS, $command($output, 1));
        self::assertSame("1 expired, 0 reminded, 1 applications lapsed.\n", $output->fetch());
        self::assertSame(Command::SUCCESS, $command($output));
        self::assertSame("100 expired, 0 reminded, 0 applications lapsed.\n", $output->fetch());
    }
}
