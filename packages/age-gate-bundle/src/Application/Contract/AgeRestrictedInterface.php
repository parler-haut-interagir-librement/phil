<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Application\Contract;

/**
 * A content item or a listing that is not for everyone, such as a game table: the subject the voter and the Twig
 * function decide.
 */
interface AgeRestrictedInterface
{
    /**
     * 0 for everyone, otherwise one of the thresholds of `phil_age_gate.thresholds`.
     */
    public function minimumAge(): int;
}
