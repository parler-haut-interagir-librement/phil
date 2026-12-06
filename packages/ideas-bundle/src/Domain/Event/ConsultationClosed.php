<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Event;

/**
 * A consultation closed and its result was kept, once. Identifiers only.
 */
final readonly class ConsultationClosed
{
    public function __construct(
        public string $consultationId,
        public string $board,
    ) {
    }
}
