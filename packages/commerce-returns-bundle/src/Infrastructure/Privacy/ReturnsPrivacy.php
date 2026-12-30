<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\CommerceReturnsBundle\Domain\Contract\CustomerReturns;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnOrderLock;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLabel;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The returns' part of an access or erasure request, the data subject being the customer of the orders: the export gives
 * their returns; the erasure clears the notes and the labels, and replaces the customer of the returns without a
 * receipt by a random pseudonym, the amounts staying in the accounts. Run twice, it reports the same.
 *
 * The returns of an order are found by its customer: an application that takes the customer off its orders does so once
 * the erasure of this module has run.
 */
final readonly class ReturnsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'commerce.returns';

    public function __construct(
        private CustomerReturns $returns,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $returns = array_map(static function (ReturnRequest $return): array {
            $label = $return->label();

            return [
                'id' => $return->id,
                'order_number' => $return->isReceiptless() ? null : $return->orderNumber,
                'state' => $return->state()->value,
                'resolution' => $return->resolution()?->value,
                'requested_at' => $return->requestedAt->format(DateTimeInterface::ATOM),
                'lines' => array_map(static fn (ReturnLine $line): array => ['line' => $line->line, 'quantity' => $line->quantity, 'reason' => $line->reason->value], $return->lines()),
                'value' => $return->value()->toDecimal(),
                'currency' => $return->currency()->code,
                'note' => $return->note(),
                'label' => $label instanceof ReturnLabel ? ['carrier' => $label->carrier, 'tracking' => $label->tracking] : null,
            ];
        }, $this->returns->ofCustomer($subject->value));

        return [] === $returns ? [] : ['returns' => $returns];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->returns->eraseCustomer($subject->value);

        // Redacted, not anonymised: an order number leads to the person for as long as the order names them.
        return ErasureReport::of(self::MODULE, [
            ReturnRequest::TABLE => ErasureEffect::Redacted,
            ReturnOrderLock::TABLE => ErasureEffect::Pseudonymised,
            ReturnCreditNote::TABLE => ErasureEffect::Pseudonymised,
        ]);
    }
}
