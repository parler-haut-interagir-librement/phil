<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(GiftCardBatch::class)]
final class GiftCardBatchTest extends TestCase
{
    public function testABatchKeepsItsLabelItsMomentAndItsCount(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00:00 UTC');
        $batch = GiftCardBatch::issue('Salon 2026', 3, $at);

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $batch->id);
        self::assertSame(['Salon 2026', $at, 3], [$batch->label, $batch->issuedAt, $batch->cardCount]);
        self::assertNotSame($batch->id, GiftCardBatch::issue('Salon 2026', 3, $at)->id);
    }

    /**
     * A label is 1 to 64 characters, without surrounding spaces, as its column keeps it.
     */
    #[DataProvider('labels')]
    public function testALabelIsKeptAsGiven(string $label, bool $kept): void
    {
        try {
            self::assertSame($label, GiftCardBatch::issue($label, 1, new DateTimeImmutable())->label);
            self::assertTrue($kept, 'The label was kept.');
        } catch (InvalidValue $invalidValue) {
            self::assertFalse($kept, 'The label was refused.');
            self::assertSame('A batch of gift cards is labelled by 1 to 64 characters, without surrounding spaces.', $invalidValue->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function labels(): iterable
    {
        yield 'one character' => ['a', true];
        yield 'sixty-four characters' => [str_repeat('é', 64), true];
        yield 'inner spaces' => ['Salon 2026 — kiosque B', true];
        yield 'empty' => ['', false];
        yield 'sixty-five characters' => [str_repeat('é', 65), false];
        yield 'leading space' => [' salon', false];
        yield 'trailing space' => ['salon ', false];
    }

    #[TestWith([1])]
    #[TestWith([1_000])]
    public function testABatchIssuesOneToAThousandCards(int $count): void
    {
        self::assertSame($count, GiftCardBatch::issue('Salon 2026', $count, new DateTimeImmutable())->cardCount);
    }

    #[TestWith([0])]
    #[TestWith([1_001])]
    public function testABatchIssuesNoFewerNorMoreCards(int $count): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A batch issues 1 to 1000 gift cards; %d does not.', $count));

        GiftCardBatch::issue('Salon 2026', $count, new DateTimeImmutable());
    }
}
