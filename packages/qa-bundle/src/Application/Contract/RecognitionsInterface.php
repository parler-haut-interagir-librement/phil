<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application\Contract;

use Phil\QaBundle\Domain\Enum\RecognitionReason;

/**
 * Where the recognitions between peers go — a reputation, a log, nothing. The package never calls it for a member's
 * own post, and withdraws exactly what it granted: the same reason, peer, member and subject.
 */
interface RecognitionsInterface
{
    /**
     * @param string $by      the peer who voted or accepted
     * @param string $member  the author of the post
     * @param string $subject the post, as "qa:question:<id>" or "qa:answer:<id>"
     */
    public function grant(RecognitionReason $reason, string $by, string $member, string $subject): void;

    public function withdraw(RecognitionReason $reason, string $by, string $member, string $subject): void;
}
