<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exchange;

use DateTimeImmutable;

/**
 * A giver's anonymous question to their receiver, sealed. It names the giver alone: the receiver comes from the draw,
 * so the store never holds a pair in clear. Its number orders the giver's questions, from 1.
 */
final readonly class Question
{
    public function __construct(
        public string $id,
        public string $exchange,
        public string $giver,
        public int $number,
        public string $sealedText,
        public DateTimeImmutable $askedAt,
        public ?string $sealedAnswer = null,
    ) {
    }
}
