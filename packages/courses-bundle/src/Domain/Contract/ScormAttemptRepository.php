<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Domain\Contract;

use Phil\CoursesBundle\Domain\Exception\AttemptRefused;
use Phil\CoursesBundle\Domain\Model\ScormAttempt;
use Phil\CoursesBundle\Domain\ValueObject\ActivityId;
use Phil\CoursesBundle\Domain\ValueObject\EnrollmentId;
use Phil\CoursesBundle\Domain\ValueObject\ScormAttemptId;

/**
 * Where the SCORM attempts and their tracking data are kept.
 */
interface ScormAttemptRepository
{
    /**
     * Keeps an attempt that begins; nothing is kept once its enrollment is erased.
     */
    public function add(ScormAttempt $attempt): void;

    /**
     * Keeps what changed in an attempt.
     *
     * @throws AttemptRefused when the attempt was erased meanwhile: it stays erased; or when another request ended its
     *                        session or opened the next one meanwhile, as `ScormAttempt::follows()` tells: what that
     *                        request kept stays
     */
    public function save(ScormAttempt $attempt): void;

    public function find(ScormAttemptId $id): ?ScormAttempt;

    /**
     * The learner's last attempt at the activity, by its number.
     */
    public function latest(EnrollmentId $enrollment, ActivityId $activity): ?ScormAttempt;

    /**
     * Every attempt of the enrollments, by enrollment, then activity, then number.
     *
     * @return list<ScormAttempt>
     */
    public function ofEnrollments(EnrollmentId ...$enrollments): array;

    /**
     * Removes every attempt of the enrollments, with its tracking data.
     */
    public function removeOfEnrollments(EnrollmentId ...$enrollments): void;
}
