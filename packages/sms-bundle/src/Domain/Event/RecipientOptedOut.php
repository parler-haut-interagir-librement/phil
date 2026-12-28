<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

use DateTimeImmutable;
use Phil\SmsBundle\Domain\ConsentSource;

/**
 * A number withdrew their consent: nothing is sent to them until they give it again.
 * It comes again, `repeated`, with each further withdrawal, since a listener may have failed the first time: one that
 * writes to someone or counts reads `repeated` first.
 */
final readonly class RecipientOptedOut
{
    /**
     * @param string $phone    the number in E.164
     * @param bool   $repeated whether the consent was already withdrawn
     */
    public function __construct(
        public string $phone,
        public ConsentSource $source,
        public DateTimeImmutable $at,
        public bool $repeated = false,
    ) {
    }
}
