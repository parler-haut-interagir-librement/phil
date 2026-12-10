<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\AccessibilityStatement\Exception\InvalidStatement;
use Phil\AccessibilityStatement\Statement;
use Phil\AccessibilityStatementBundle\Application\Exception\ReviewRefused;
use Phil\AccessibilityStatementBundle\Domain\Contract\ReviewableStatements;
use Phil\AccessibilityStatementBundle\Domain\Contract\StatementRepository;
use Phil\AccessibilityStatementBundle\Domain\Exception\StatementNotStored;
use Psr\Clock\ClockInterface;

/**
 * Records, after its publication, that a version kept by the `doctrine` source was found still accurate: the date of
 * the last review the page shows. The moment is kept in UTC, as the moment of a publication is.
 */
final readonly class StatementReviewer
{
    public function __construct(
        private StatementRepository $statements,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Reviews a version now, or at `$reviewedAt` when the review was done earlier.
     *
     * @throws ReviewRefused      when the statement comes from the configuration, or the moment is still to come
     * @throws StatementNotStored when the store does not keep that version
     * @throws InvalidStatement   when the moment comes before the publication or the review already recorded
     */
    public function review(int $version, ?DateTimeImmutable $reviewedAt = null): Statement
    {
        if (!$this->statements instanceof ReviewableStatements) {
            throw ReviewRefused::readOnly();
        }

        $now = $this->clock->now();

        if ($reviewedAt instanceof DateTimeImmutable && $reviewedAt > $now) {
            throw ReviewRefused::inTheFuture();
        }

        return $this->statements->review($version, ($reviewedAt ?? $now)->setTimezone(new DateTimeZone('UTC')));
    }
}
