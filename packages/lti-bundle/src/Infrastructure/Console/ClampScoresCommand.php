<?php

declare(strict_types=1);

namespace Phil\LtiBundle\Infrastructure\Console;

use DateInterval;
use Phil\LtiBundle\Infrastructure\Dbal\DbalScoreStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Repairs the scores of the platform kept before it refused those dated more than `score_clock_skew` seconds after
 * its clock: each one still dated after that bound is dated now, so that the tool can correct it again. Run once after
 * the upgrade; running it again changes nothing.
 */
#[AsCommand(name: 'phil:lti:clamp-scores', description: 'Dates now the LTI scores kept with a moment too far after the clock of the platform')]
final readonly class ClampScoresCommand
{
    public function __construct(
        private DbalScoreStore $scores,
        private ClockInterface $clock,
        private int $maxClockSkew,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = $this->clock->now();
        $latest = $now->add(new DateInterval(\sprintf('PT%dS', $this->maxClockSkew)));

        $io->success(\sprintf('Dated now %d scores dated after %s.', $this->scores->clampFuture($latest, $now), $latest->format(\DATE_ATOM)));

        return Command::SUCCESS;
    }
}
