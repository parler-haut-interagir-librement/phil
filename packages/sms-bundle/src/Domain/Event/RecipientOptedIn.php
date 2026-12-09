<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

use DateTimeImmutable;
use Phil\SmsBundle\Domain\ConsentSource;

/**
 * A number gave their consent again.
 */
final readonly class RecipientOptedIn
{
    /**
     * @param string $phone the number in E.164
     */
    public function __construct(
        public string $phone,
        public ConsentSource $source,
        public DateTimeImmutable $at,
    ) {
    }
}
