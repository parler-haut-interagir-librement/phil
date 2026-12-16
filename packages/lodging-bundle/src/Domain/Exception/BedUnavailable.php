<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Exception;

use DomainException;
use Phil\LodgingBundle\Domain\BedRefusal;
use Phil\LodgingBundle\Domain\ValueObject\BedCheck;

/**
 * A bed refused to a guest, with every reason and the guests already in it.
 */
final class BedUnavailable extends DomainException implements LodgingException
{
    public function __construct(
        public readonly BedCheck $check,
    ) {
        parent::__construct(\sprintf(
            'The bed is refused: %s.',
            implode(', ', array_map(static fn (BedRefusal $refusal): string => $refusal->value, $check->refusals)),
        ));
    }
}
