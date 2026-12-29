<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceStoredValueBundle\Application\InstrumentBalance;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The ledger of the Doctrine adapter on an in-memory SQLite database, read from a fresh unit of work.
 */
#[CoversClass(DoctrineStoredValueRepository::class)]
final class DoctrineStoredValueLedgerTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineStoredValueRepository $repository;

    protected function setUp(): void
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->repository = new DoctrineStoredValueRepository($this->entityManager);
    }

    /**
     * Each instrument's balance from its movements up to the moment, included; an instrument left at zero, or opened
     * later, is not read.
     */
    public function testTheBalancesAtAMomentAreSummedFromTheMovements(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        $spent = $this->card('AAAA-BBBB-CCCC-DDDD', 5_000, 'CAD', $at);
        $this->entityManager->persist($spent->redeem($this->cad(2_000), new DateTimeImmutable('2026-11-30 00:00 UTC'), 'A-2', 'p-1'));
        $this->entityManager->persist($spent->redeem($this->cad(1_000), new DateTimeImmutable('2026-11-30 00:00:01 UTC'), 'A-3', 'p-2'));

        $voided = $this->card('EEEE-FFFF-GGGG-HHHH', 5_000, 'CAD', $at);
        $this->entityManager->persist($voided->void(new DateTimeImmutable('2026-11-04 10:00 UTC')));
        $this->card('JJJJ-KKKK-MMMM-NNNN', 5_000, 'CAD', new DateTimeImmutable('2026-12-01 10:00 UTC'));
        $given = $this->card('PPPP-QQQQ-RRRR-SSSS', 1_000, 'USD', $at, GiftCardOrigin::Given, $at->modify('+90 days'));
        $this->entityManager->persist($given->credit(MovementKind::Loaded, Money::of(1_000, Currency::of('USD')), $at));
        $credit = Instrument::storeCredit('ada', Currency::of('CAD'), $at);
        $this->entityManager->persist($credit);
        $this->entityManager->persist($credit->credit(MovementKind::Granted, $this->cad(300), $at));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $balances = $this->repository->balancesAt(new DateTimeImmutable('2026-11-30 00:00 UTC'));
        usort($balances, static fn (InstrumentBalance $left, InstrumentBalance $right): int => [$left->kind->value, $left->balance->currency->code] <=> [$right->kind->value, $right->balance->currency->code]);

        self::assertSame([
            [InstrumentKind::GiftCard, GiftCardOrigin::Paid, null, 3_000, 'CAD'],
            [InstrumentKind::GiftCard, GiftCardOrigin::Given, '2027-02-01', 2_000, 'USD'],
            [InstrumentKind::StoreCredit, null, null, 300, 'CAD'],
        ], array_map(static fn (InstrumentBalance $held): array => [$held->kind, $held->origin, $held->expiresAt?->format('Y-m-d'), $held->balance->minorUnits, $held->balance->currency->code], $balances));
        self::assertSame([], $this->repository->balancesAt(new DateTimeImmutable('2026-11-03 09:59:59 UTC')));
        self::assertSame([300, 2_000, 2_000], array_map(static fn (InstrumentBalance $held): int => $held->balance->minorUnits, $this->sortedByAmount($this->repository->balancesAt(new DateTimeImmutable('2026-11-30 00:00:01 UTC')))), 'a second later, the second redemption counts');
    }

    /**
     * The same moment asked in two time zones reads the same, and what moved at 02:00 UTC counts at 23:59:59 in Toronto,
     * which is 04:59:59 UTC.
     */
    public function testTheTimeZoneAMomentIsAskedInDoesNotMoveIt(): void
    {
        $this->card('AAAA-BBBB-CCCC-DDDD', 5_000, 'CAD', new DateTimeImmutable('2026-12-01 02:00 UTC'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        foreach (['2026-11-30 23:59:59 America/Toronto' => 1, '2026-12-01 04:59:59 UTC' => 1, '2026-11-30 21:00:00 America/Toronto' => 1, '2026-11-30 20:59:59 America/Toronto' => 0, '2026-12-01 01:59:59 UTC' => 0] as $moment => $held) {
            self::assertCount($held, $this->repository->balancesAt(new DateTimeImmutable($moment)), $moment);
        }
    }

    /**
     * The night the clocks go back, 01:30 comes twice: the moments, read back, are still an hour apart and in order.
     */
    public function testTheHourThatComesTwiceIsKeptApart(): void
    {
        $credit = Instrument::storeCredit('ada', Currency::of('CAD'), new DateTimeImmutable('2026-11-01T01:30:00-04:00'));
        $this->entityManager->persist($credit);
        $this->entityManager->persist($credit->credit(MovementKind::Granted, $this->cad(200), new DateTimeImmutable('2026-11-01T01:30:00-05:00')));
        $this->entityManager->persist($credit->credit(MovementKind::Granted, $this->cad(100), new DateTimeImmutable('2026-11-01T01:30:00-04:00')));
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame(
            [[100, '2026-11-01T05:30:00+00:00'], [200, '2026-11-01T06:30:00+00:00']],
            array_map(static fn (Movement $movement): array => [$movement->amount->minorUnits, $movement->occurredAt->format(DateTimeInterface::ATOM)], $this->repository->movementsOf($credit->id)),
        );
        self::assertSame('2026-11-01T05:30:00+00:00', $this->repository->findInstrument($credit->id)?->openedAt->format(DateTimeInterface::ATOM));
    }

    public function testABatchKeepsItsMomentWhateverItsTimeZone(): void
    {
        $at = new DateTimeImmutable('2026-11-30 23:00 America/Toronto');
        $batch = GiftCardBatch::issue('Salon 2026', 1, $at);
        self::assertTrue($this->repository->addBatch($batch, [Instrument::giftCard(GiftCardCode::fromString('AAAA-BBBB-CCCC-DDDD'), $this->cad(1_000), $at, batch: $batch)]));
        $this->entityManager->clear();

        self::assertSame('2026-12-01T04:00:00+00:00', $this->repository->batchLabelled('Salon 2026')?->issuedAt->format(DateTimeInterface::ATOM));
    }

    /**
     * @param list<InstrumentBalance> $balances
     *
     * @return list<InstrumentBalance>
     */
    private function sortedByAmount(array $balances): array
    {
        usort($balances, static fn (InstrumentBalance $left, InstrumentBalance $right): int => $left->balance->minorUnits <=> $right->balance->minorUnits);

        return $balances;
    }

    private function card(string $code, int $value, string $currency, DateTimeImmutable $at, GiftCardOrigin $origin = GiftCardOrigin::Paid, ?DateTimeImmutable $expiresAt = null): Instrument
    {
        [$card, $issued] = Instrument::giftCard(GiftCardCode::fromString($code), Money::of($value, Currency::of($currency)), $at, $expiresAt, null, $origin);
        $this->entityManager->persist($card);
        $this->entityManager->persist($issued);

        return $card;
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
