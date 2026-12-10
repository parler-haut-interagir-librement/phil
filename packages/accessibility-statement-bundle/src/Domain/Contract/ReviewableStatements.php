<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\AccessibilityStatement\Exception\InvalidStatement;
use Phil\AccessibilityStatement\Statement;
use Phil\AccessibilityStatementBundle\Domain\Exception\StatementNotStored;

/**
 * Versions kept by the store itself, which may record a review after their publication: a statement of the
 * configuration is reviewed by writing `reviewed_at` there.
 */
interface ReviewableStatements extends StatementRepository
{
    /**
     * Records when a kept version was last found still accurate, the only change a published version takes.
     *
     * @throws StatementNotStored when the store does not keep that version
     * @throws InvalidStatement   when the moment comes before the publication or the review already recorded
     */
    public function review(int $version, DateTimeImmutable $reviewedAt): Statement;
}
