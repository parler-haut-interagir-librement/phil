<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardBatchRepository;
use Phil\CommerceStoredValueBundle\Domain\Exception\StoredValueRefused;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * Gift cards issued and voided in batches, under a label: the cards of a promotion handed out at an event, those a
 * company buys for its staff. The label finds them again, to list them, and to void at once those still active — the
 * promotion is over, the batch was printed wrong.
 *
 * A label names one batch, which the store keeps unique. A batch is stored as it is issued; voiding is left to the
 * application to flush.
 */
final readonly class GiftCardBatches
{
    public function __construct(
        private InstrumentRepository $instruments,
        private GiftCardBatchRepository $batches,
    ) {
    }

    /**
     * Issues `$count` cards of the same value under the label, as `GiftCards::issue()` issues one: paid unless said
     * given, and a paid card takes an expiry only when it is for a specific service. The batch and its cards are
     * stored at once, all or none.
     *
     * @return non-empty-list<IssuedGiftCard> each card with its code, known only now
     *
     * @throws InvalidValue       when the count, the label or the expiry is not one
     * @throws StoredValueRefused when a batch was already issued under the label, here or by another request
     */
    public function issue(string $label, int $count, Money $value, DateTimeImmutable $at, ?DateTimeImmutable $expiresAt = null, GiftCardOrigin $origin = GiftCardOrigin::Paid, bool $specificService = false): array
    {
        $batch = GiftCardBatch::issue($label, $count, $at);
        $new = [];
        $codes = [];

        do {
            $code = GiftCardCode::generate();
            $new[] = Instrument::giftCard($code, $value, $at, $expiresAt, null, $origin, $specificService, null, $batch);
            $codes[] = $code;
        } while (\count($new) < $count);

        if (!$this->batches->addBatch($batch, $new)) {
            throw StoredValueRefused::batchTaken($label);
        }

        // The cards as the application's own store holds them, for what it does with them next.
        $stored = $this->batches->cardsInBatch($batch);
        $issued = [];

        foreach ($new as $rank => [$card]) {
            $issued[] = new IssuedGiftCard(array_find($stored, static fn (Instrument $read): bool => $read->id === $card->id) ?? $card, $codes[$rank]);
        }

        return $issued;
    }

    /**
     * The batch issued under the label, with its moment and its count, if any.
     */
    public function batch(string $label): ?GiftCardBatch
    {
        return $this->batches->batchLabelled($label);
    }

    /**
     * The cards of the batch, whatever their state, oldest first.
     *
     * @return list<Instrument>
     */
    public function cards(string $label): array
    {
        $batch = $this->batches->batchLabelled($label);

        return $batch instanceof GiftCardBatch ? $this->batches->cardsInBatch($batch) : [];
    }

    /**
     * Voids the cards of the batch still active: what they held is taken away, each in a `Voided` movement with the
     * note. Those already voided stay as they are. Nothing is committed here.
     *
     * @return list<Instrument> the cards voided now
     *
     * @throws StoredValueRefused when no batch was issued under the label
     */
    public function void(string $label, DateTimeImmutable $at, ?string $note = null): array
    {
        $batch = $this->batches->batchLabelled($label) ?? throw StoredValueRefused::unknownBatch($label);
        $voided = [];

        foreach ($this->batches->cardsInBatch($batch) as $card) {
            if ($card->isActive()) {
                $this->instruments->addMovement($card->void($at, $note));
                $voided[] = $card;
            }
        }

        return $voided;
    }
}
