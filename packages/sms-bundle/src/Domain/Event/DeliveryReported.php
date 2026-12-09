<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Event;

use Phil\SmsBundle\Domain\DeliveryStatus;

/**
 * A provider reported what became of a text sent.
 */
final readonly class DeliveryReported
{
    /**
     * @param string $phone     the number in E.164
     * @param string $messageId the identifier of the provider's report
     */
    public function __construct(
        public string $phone,
        public DeliveryStatus $status,
        public string $messageId,
    ) {
    }
}
