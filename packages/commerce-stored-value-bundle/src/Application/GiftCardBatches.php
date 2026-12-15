<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardBatchRepository;
use Phil\CommerceStoredValueBundle\Domain\Exception\StoredValueRefused;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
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
 * A label names one batch: it is refused once cards stored carry it. Nothing is committed here.
 */
final readonly class GiftCardBatches
{
    public const int MAX_CARDS = 1_000;

    public function __construct(
        private InstrumentRepository $instruments,
        private GiftCardBatchRepository $batches,
    ) {
    }

    /**
     * Issues `$count` cards of the same value under the label, as `GiftCards::issue()` issues one: paid unless said
     * given, and a paid card takes an expiry only when it is for a specific service.
     *
     * @return non-empty-list<IssuedGiftCard> each card with its code, known only now
     *
     * @throws InvalidValue       when the count, the label or the expiry is not one
     * @throws StoredValueRefused when cards were already issued under the label
     */
    public function issue(string $batch, int $count, Money $value, DateTimeImmutable $at, ?DateTimeImmutable $expiresAt = null, GiftCardOrigin $origin = GiftCardOrigin::Paid, bool $specificService = false): array
    {
        if ($count < 1 || $count > self::MAX_CARDS) {
            throw InvalidValue::because(\sprintf('A batch issues 1 to %d gift cards; %d does not.', self::MAX_CARDS, $count));
        }

        if ([] !== $this->batches->cardsInBatch($batch)) {
            throw StoredValueRefused::batchTaken($batch);
        }

        $issued = [];

        do {
            $code = GiftCardCode::generate();
            [$card, $movement] = Instrument::giftCard($code, $value, $at, $expiresAt, null, $origin, $specificService, null, $batch);
            $this->instruments->addInstrument($card);
            $this->instruments->addMovement($movement);
            $issued[] = new IssuedGiftCard($card, $code);
        } while (\count($issued) < $count);

        return $issued;
    }

    /**
     * The cards of the batch, whatever their state, oldest first.
     *
     * @return list<Instrument>
     */
    public function cards(string $batch): array
    {
        return $this->batches->cardsInBatch($batch);
    }

    /**
     * Voids the cards of the batch still active: what they held is taken away, each in a `Voided` movement with the
     * note. Those already voided stay as they are.
     *
     * @return list<Instrument> the cards voided now
     *
     * @throws StoredValueRefused when no card was issued under the label
     */
    public function void(string $batch, DateTimeImmutable $at, ?string $note = null): array
    {
        $cards = $this->batches->cardsInBatch($batch);

        if ([] === $cards) {
            throw StoredValueRefused::unknownBatch($batch);
        }

        $voided = [];

        foreach ($cards as $card) {
            if ($card->isActive()) {
                $this->instruments->addMovement($card->void($at, $note));
                $voided[] = $card;
            }
        }

        return $voided;
    }
}
