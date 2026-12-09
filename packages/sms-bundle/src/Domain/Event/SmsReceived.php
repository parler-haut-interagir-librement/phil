<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Domain\Keyword;

/**
 * A text was received, after its keyword, if any, was handled.
 */
final readonly class SmsReceived
{
    public function __construct(
        public InboundSms $sms,
        public ?Keyword $keyword,
    ) {
    }
}
