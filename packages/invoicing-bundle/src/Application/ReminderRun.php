<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Application;

/**
 * What a reminder run did: the invoices reminded of, by number with their step, and those whose reminder failed, by
 * number with the reason.
 */
final readonly class ReminderRun
{
    /**
     * @param array<string, positive-int> $reminded number → step
     * @param array<string, string>       $failed   number → reason
     */
    public function __construct(
        public array $reminded = [],
        public array $failed = [],
    ) {
    }
}
