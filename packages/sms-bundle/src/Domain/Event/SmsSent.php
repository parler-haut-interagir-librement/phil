<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

/**
 * A text left through the texter. Its body is not repeated.
 */
final readonly class SmsSent
{
    /**
     * @param string  $phone     the number in E.164
     * @param ?string $messageId the identifier the transport gave, when it gave one
     */
    public function __construct(
        public string $phone,
        public int $segments,
        public ?string $messageId,
    ) {
    }
}
