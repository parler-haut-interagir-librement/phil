<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Model;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;

/**
 * One change of the consent of an address to receive a list, kept as proof: under CASL (s. 13), proving consent falls on
 * the sender.
 */
final readonly class ConsentRecord
{
    public function __construct(
        public string $listId,
        public ConsentAct $act,
        public ConsentEvidence $evidence,
        public DateTimeImmutable $at,
    ) {
    }
}
