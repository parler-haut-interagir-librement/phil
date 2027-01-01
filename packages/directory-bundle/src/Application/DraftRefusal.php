<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

use DateTimeImmutable;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;

/**
 * Why an administrator did not publish a draft, and when they said so.
 */
final readonly class DraftRefusal
{
    public function __construct(
        public string $reason,
        public DateTimeImmutable $refusedAt,
    ) {
    }

    public static function of(ListingDimension $draft): ?self
    {
        $reason = $draft->refusalReason();
        $date = $draft->refusedAt();

        return null !== $reason && $date instanceof DateTimeImmutable ? new self($reason, $date) : null;
    }
}
