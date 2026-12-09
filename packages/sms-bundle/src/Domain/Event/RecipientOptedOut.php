<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

use DateTimeImmutable;
use Phil\SmsBundle\Domain\ConsentSource;

/**
 * A number withdrew their consent: nothing is sent to them until they give it again.
 */
final readonly class RecipientOptedOut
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
