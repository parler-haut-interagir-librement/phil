<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Psr\Clock\ClockInterface;

/**
 * The gifts' part of an access or erasure request. The data subject is a donor, by the customer identifier of commerce,
 * or the third party a donor asked to tell of a gift, by their e-mail address.
 *
 * An erasure cancels the donor's pledges and drops who gave, the messages and the names; the amounts stay, for the
 * accounts. The orders, the tax receipts issued and the subscriptions are other modules'.
 */
final readonly class DonationsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'donations';

    /**
     * @param EntityManagerInterface|null $manager what commits the end of the subscriptions that billed the pledges
     */
    public function __construct(
        private DonationRepository $donations,
        private PledgeRepository $pledges,
        private ClockInterface $clock,
        private ?PledgeBilling $billing = null,
        private ?EntityManagerInterface $manager = null,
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
        return array_filter([
            'donations' => array_map($this->donation(...), $this->donations->ofCustomer($subject->value)),
            'pledges' => array_map($this->pledge(...), $this->pledges->ofCustomer($subject->value)),
            // To a third party, who gave and how much are the donor's own data.
            'notices_to_send' => array_map(static fn (Donation $donation): array => [
                'address' => $donation->tribute->notify ?? '',
                'name' => $donation->tribute->name ?? '',
                'received_at' => $donation->receivedAt->format(DateTimeInterface::ATOM),
            ], $this->donations->ofTributeAddress($subject->value)),
        ], static fn (array $records): bool => [] !== $records);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $now = $this->clock->now();

        foreach ($this->pledges->ofCustomer($subject->value) as $pledge) {
            $pledge->forgetDonor($now);
            $this->billing?->close($pledge, $now);
            $this->manager?->flush();
            // Last, so that an erasure cut short finds the pledge again and ends its subscription.
            $this->pledges->add($pledge);
        }

        foreach ($this->donations->ofCustomer($subject->value) as $donation) {
            $this->donations->change($donation->id, static fn (Donation $donation) => $donation->forgetDonor());
        }

        foreach ($this->donations->ofTributeAddress($subject->value) as $donation) {
            $this->donations->change($donation->id, static fn (Donation $donation) => $donation->forgetTributeAddress());
        }

        return ErasureReport::of(self::MODULE, [DonationTables::DONATION => ErasureEffect::Redacted, DonationTables::PLEDGE => ErasureEffect::Redacted]);
    }

    /**
     * @return array<string, mixed>
     */
    private function donation(Donation $donation): array
    {
        return [
            'id' => $donation->id,
            'fund' => $donation->fund,
            'amount' => $donation->amount->toDecimal(),
            'refunded' => $donation->refunded()->toDecimal(),
            'currency' => $donation->amount->currency->code,
            'frequency' => $donation->frequency->value,
            'received_at' => $donation->receivedAt->format(DateTimeInterface::ATOM),
            'tribute' => $donation->tribute?->kind->value,
            'tribute_name' => $donation->tribute?->name,
            'tribute_notify' => $donation->tribute?->notify,
            'message' => $donation->message,
            'public_message' => $donation->publicMessage,
            'anonymous' => $donation->anonymous,
            'tax_receipt' => $donation->taxReceipt(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pledge(Pledge $pledge): array
    {
        return [
            'id' => $pledge->id,
            'fund' => $pledge->fund,
            'amount' => $pledge->amount->toDecimal(),
            'currency' => $pledge->amount->currency->code,
            'status' => $pledge->status()->value,
            'started_at' => $pledge->startedAt->format(DateTimeInterface::ATOM),
            'cancelled_at' => $pledge->cancelledAt()?->format(DateTimeInterface::ATOM),
            'charges' => $pledge->charges(),
            'anonymous' => $pledge->anonymous,
        ];
    }
}
