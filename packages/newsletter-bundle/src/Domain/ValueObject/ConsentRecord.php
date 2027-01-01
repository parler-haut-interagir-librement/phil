<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;

/**
 * One change of the consent of an address to receive a list, kept as proof: under CASL (s. 13), proving consent falls on
 * the sender.
 */
final readonly class ConsentRecord
{
    /**
     * @param string|null $listName the name of the list at that time; `null` for a record of before version 0.11, or a
     *                              list no longer there
     */
    public function __construct(
        public string $listId,
        public ConsentAct $act,
        public ConsentEvidence $evidence,
        public DateTimeImmutable $at,
        public ?string $listName = null,
    ) {
    }
}
