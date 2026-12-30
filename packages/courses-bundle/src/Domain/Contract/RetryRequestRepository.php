<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Domain\Contract;

use Phil\CoursesBundle\Domain\Model\RetryRequest;
use Phil\CoursesBundle\Domain\ValueObject\ActivityId;
use Phil\CoursesBundle\Domain\ValueObject\EnrollmentId;
use Phil\CoursesBundle\Domain\ValueObject\RetryRequestId;

/**
 * The requests for a second chance.
 */
interface RetryRequestRepository
{
    /**
     * Keeps the request; nothing is kept once its enrollment is erased.
     */
    public function save(RetryRequest $request): void;

    public function find(RetryRequestId $id): ?RetryRequest;

    /**
     * The request of that enrollment for that activity still waiting for a decision, if any.
     */
    public function pending(EnrollmentId $enrollment, ActivityId $activity): ?RetryRequest;

    /**
     * @return list<RetryRequest> the requests waiting for a decision, the oldest first
     */
    public function waiting(int $limit = 50): array;

    /**
     * @return list<RetryRequest> the requests of these enrollments, the oldest first
     */
    public function ofEnrollments(EnrollmentId ...$enrollments): array;

    /**
     * Takes the name of who decided off the requests they decided, which are kept.
     */
    public function forgetDecider(string $by): void;
}
