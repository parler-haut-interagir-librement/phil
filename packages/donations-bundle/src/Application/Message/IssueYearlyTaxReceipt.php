<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Message;

/**
 * Issues one official tax receipt for the year's gifts of a donor, then has it sent. It names one of these gifts, never
 * the donor: the handler finds the others.
 */
final readonly class IssueYearlyTaxReceipt
{
    public function __construct(
        public string $donation,
    ) {
    }
}
