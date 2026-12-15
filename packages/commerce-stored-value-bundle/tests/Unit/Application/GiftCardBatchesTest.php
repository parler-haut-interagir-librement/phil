<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardBatchRepository;
use Phil\CommerceStoredValueBundle\Application\GiftCardBatches;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;
use Phil\CommerceStoredValueBundle\Domain\Exception\StoredValueRefused;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Tests\Unit\Support\InMemoryInstruments;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(GiftCardBatches::class)]
#[CoversClass(StoredValueRefused::class)]
#[CoversClass(GiftCardBatch::class)]
final class GiftCardBatchesTest extends TestCase
{
    private InMemoryInstruments $instruments;

    private GiftCardBatches $batches;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->instruments = new InMemoryInstruments();
        $this->batches = new GiftCardBatches($this->instruments, $this->instruments);
        $this->at = new DateTimeImmutable('2026-11-03 10:00:00 UTC');
    }

    /**
     * Each card of the batch is issued with its own code, its value, the batch's identifier, and its `Issued`
     * movement; the batch keeps its label, its moment and its count.
     */
    public function testABatchIssuesItsCardsUnderItsLabel(): void
    {
        $expiresAt = $this->at->modify('+1 year');
        $issued = $this->batches->issue('Salon 2026', 3, $this->cad(2_500), $this->at, $expiresAt, GiftCardOrigin::Given);
        $batch = $this->batches->batch('Salon 2026');

        self::assertInstanceOf(GiftCardBatch::class, $batch);
        self::assertSame(['Salon 2026', $this->at, 3], [$batch->label, $batch->issuedAt, $batch->cardCount]);
        self::assertNull($this->batches->batch('Salon 2027'));
        self::assertCount(3, $issued);
        self::assertCount(3, array_unique(array_map(static fn (IssuedGiftCard $card): string => $card->code->hash(), $issued)));

        foreach ($issued as $card) {
            self::assertSame($card->code->hash(), $card->card->codeHash);
            self::assertSame([$batch->id, 2_500, GiftCardOrigin::Given, $expiresAt, $this->at], [
                $card->card->batch, $card->card->balance->minorUnits, $card->card->origin, $card->card->expiresAt, $card->card->openedAt,
            ]);
            self::assertSame($card->card, $this->instruments->instruments[$card->card->id]);
            self::assertSame([MovementKind::Issued], array_map(static fn (Movement $movement): MovementKind => $movement->kind, $this->instruments->movementsOf($card->card->id)));
        }

        self::assertSame(array_map(static fn (IssuedGiftCard $card): Instrument => $card->card, $issued), $this->batches->cards('Salon 2026'));
        self::assertSame([], $this->batches->cards('Salon 2027'));
    }

    /**
     * A batch is paid for unless said given, and a paid card keeps the rule of its expiry.
     */
    public function testABatchIsPaidUnlessGiven(): void
    {
        [$card] = $this->batches->issue('Entreprise A', 1, $this->cad(5_000), $this->at);
        self::assertSame([GiftCardOrigin::Paid, false, null], [$card->card->origin, $card->card->specificService, $card->card->expiresAt]);

        [$service] = $this->batches->issue('Entreprise B', 1, $this->cad(5_000), $this->at, $this->at->modify('+1 year'), GiftCardOrigin::Paid, true);
        self::assertTrue($service->card->specificService);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A paid gift card does not expire, unless it is for a specific service.');

        $this->batches->issue('Entreprise C', 1, $this->cad(5_000), $this->at, $this->at->modify('+1 year'));
    }

    #[TestWith([0])]
    #[TestWith([1_001])]
    public function testABatchIssuesOneToAThousandCards(int $count): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A batch issues 1 to 1000 gift cards; %d does not.', $count));

        $this->batches->issue('Salon 2026', $count, $this->cad(2_500), $this->at);
    }

    public function testABatchIssuesAsManyAsAThousandCards(): void
    {
        self::assertCount(1_000, $this->batches->issue('Salon 2026', 1_000, $this->cad(2_500), $this->at));
    }

    /**
     * A label names one batch: issuing under it again, before anything is flushed, is refused, and issues nothing.
     */
    public function testALabelNamesOneBatch(): void
    {
        $this->batches->issue('Salon 2026', 2, $this->cad(2_500), $this->at);

        try {
            $this->batches->issue('Salon 2026', 1, $this->cad(2_500), $this->at);
            self::fail('The label was taken again.');
        } catch (StoredValueRefused $storedValueRefused) {
            self::assertSame('Gift cards were already issued in the batch "Salon 2026": a new batch takes a label of its own.', $storedValueRefused->getMessage());
        }

        self::assertCount(2, $this->instruments->instruments);
        self::assertSame(2, $this->batches->batch('Salon 2026')?->cardCount);
    }

    /**
     * The cards returned are those the store holds, when it reads back other objects than it was given.
     */
    public function testTheCardsIssuedAreThoseTheStoreHolds(): void
    {
        $copies = new readonly class($this->instruments) implements GiftCardBatchRepository {
            public function __construct(
                private InMemoryInstruments $instruments,
            ) {
            }

            #[Override]
            public function addBatch(GiftCardBatch $batch, array $cards): bool
            {
                return $this->instruments->addBatch($batch, $cards);
            }

            #[Override]
            public function batchLabelled(string $label): ?GiftCardBatch
            {
                return $this->instruments->batchLabelled($label);
            }

            #[Override]
            public function cardsInBatch(GiftCardBatch $batch): array
            {
                return array_map(static fn (Instrument $card): Instrument => clone $card, $this->instruments->cardsInBatch($batch));
            }
        };
        $issued = new GiftCardBatches($this->instruments, $copies)->issue('Salon 2026', 2, $this->cad(2_500), $this->at);

        foreach ($issued as $card) {
            self::assertNotSame($this->instruments->instruments[$card->card->id], $card->card);
            self::assertSame($card->code->hash(), $card->card->codeHash);
        }
    }

    /**
     * Voiding a batch voids its cards still active, each with the note, and leaves the others and other batches.
     */
    public function testABatchIsVoidedAtOnce(): void
    {
        [$first, $second, $third] = $this->batches->issue('Salon 2026', 3, $this->cad(2_500), $this->at);
        [$other] = $this->batches->issue('Salon 2027', 1, $this->cad(2_500), $this->at);
        $this->instruments->addMovement($second->card->void($this->at, 'Lost'));

        $voided = $this->batches->void('Salon 2026', $this->at->modify('+1 day'), 'Promotion over');

        self::assertSame([$first->card, $third->card], $voided);

        foreach ([$first, $third] as $card) {
            self::assertFalse($card->card->isActive());
            self::assertTrue($card->card->balance->isZero());
            $movements = $this->instruments->movementsOf($card->card->id);
            self::assertSame([MovementKind::Issued, MovementKind::Voided], array_map(static fn (Movement $movement): MovementKind => $movement->kind, $movements));
            self::assertSame(['Promotion over', -2_500], [$movements[1]->note, $movements[1]->amount->minorUnits]);
        }

        self::assertCount(2, $this->instruments->movementsOf($second->card->id));
        self::assertTrue($other->card->isActive());
        self::assertSame([], $this->batches->void('Salon 2026', $this->at->modify('+2 days')));
    }

    public function testAnUnknownBatchIsNotVoided(): void
    {
        $this->expectException(StoredValueRefused::class);
        $this->expectExceptionMessageIsOrContains('No gift card was issued in the batch "Salon 2026".');

        $this->batches->void('Salon 2026', $this->at);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
