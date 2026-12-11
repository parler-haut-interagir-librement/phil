<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\MatchmakingTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MatchmakingTerms::class)]
#[CoversClass(DeclineReason::class)]
#[CoversClass(InvalidQuery::class)]
final class MatchmakingTermsTest extends TestCase
{
    public function testApplicationsAnsweredWithinAWeekByDefault(): void
    {
        $terms = new MatchmakingTerms();

        self::assertSame(AcceptanceMode::Application, $terms->defaultAcceptance);
        self::assertSame(7, $terms->answerDays);
    }

    #[TestWith([1])]
    #[TestWith([30])]
    public function testTheDeadlineIsKeptWithinBounds(int $days): void
    {
        self::assertSame($days, new MatchmakingTerms(AcceptanceMode::Instant, $days)->answerDays);
    }

    #[TestWith([0])]
    #[TestWith([31])]
    public function testADeadlineOutOfBoundsIsRefused(int $days): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('An author answers an application within 1 to 30 days; %d is out of bounds.', $days)));

        new MatchmakingTerms(AcceptanceMode::Application, $days);
    }

    public function testAnAuthorNeverPicksTheSweepsReason(): void
    {
        self::assertSame([DeclineReason::Full, DeclineReason::Schedule, DeclineReason::NotAFit, DeclineReason::Other], DeclineReason::choosable());
    }
}
