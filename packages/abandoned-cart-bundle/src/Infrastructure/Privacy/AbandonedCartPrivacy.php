<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\AbandonedCartBundle\Application\Port\SubjectAddresses;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Psr\Clock\ClockInterface;

/**
 * The reminders' part of an access or erasure request of phil/privacy-bundle, as Québec's Law 25 asks: the export
 * gives, for each address of the person, every change of consent with its wording, and every cart watched with its
 * language and the dates of its reminder, the hashes of its links left out.
 *
 * The erasure deletes the carts and withdraws a consent that still holds, so that the address is never reminded again.
 * The consent history survives: the sender must prove the consent of every reminder it sent (CASL, s. 13) for as long
 * as a proceeding may be brought, and `AbandonedCarts::purgeConsents()` deletes it once the prescription has run from
 * the withdrawal. Running the erasure again adds nothing and reports the same.
 */
final readonly class AbandonedCartPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'abandoned_cart';

    public const string ERASURE_WORDING = "Erasure of the person's data, requested through phil/privacy-bundle.";

    public function __construct(
        private SubjectAddresses $addresses,
        private WatchedCarts $carts,
        private ConsentLedger $consents,
        private ClockInterface $clock,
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
        $consents = [];
        $carts = [];

        foreach ($this->addresses->addressesOf($subject->value) as $address) {
            array_push($consents, ...array_map($this->consent(...), $this->consents->history($address)));
            array_push($carts, ...array_map($this->cart(...), $this->carts->ofAddress($address)));
        }

        return array_filter(['consents' => $consents, 'carts' => $carts]);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->addresses->addressesOf($subject->value) as $address) {
            foreach ($this->carts->ofAddress($address) as $cart) {
                $this->carts->remove($cart->orderNumber);
            }

            if (true === $this->consents->latest($address)?->given) {
                $this->consents->add(new ConsentRecord($address, false, $this->clock->now(), ConsentSource::Erasure, self::ERASURE_WORDING));
            }
        }

        return ErasureReport::of(self::MODULE, ['watched carts' => ErasureEffect::Deleted, 'consents' => ErasureEffect::Survives]);
    }

    /**
     * @return array<string, string>
     */
    private function consent(ConsentRecord $record): array
    {
        return [
            'address' => $record->address->value,
            'choice' => $record->given ? 'given' : 'withdrawn',
            'at' => $record->at->format(DateTimeInterface::ATOM),
            'source' => $record->source->value,
            'wording' => $record->wording,
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function cart(WatchedCart $cart): array
    {
        return [
            'order' => $cart->orderNumber,
            'address' => $cart->address->value,
            'language' => $cart->language?->value,
            'last_activity_at' => $this->moment($cart->lastActivityAt),
            'reminded_at' => $this->moment($cart->remindedAt),
            'reopen_link_until' => $this->moment($cart->reopenUntil),
            'unsubscribe_link_until' => $this->moment($cart->unsubscribeUntil),
            'end' => $cart->end?->value,
            'ended_at' => $this->moment($cart->endedAt),
        ];
    }

    private function moment(?DateTimeImmutable $moment): ?string
    {
        return $moment?->format(DateTimeInterface::ATOM);
    }
}
