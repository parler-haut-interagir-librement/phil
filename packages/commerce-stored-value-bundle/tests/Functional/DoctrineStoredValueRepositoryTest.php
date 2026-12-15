<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceStoredValueBundle\Application\InstrumentBalance;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\GiftCardBatch;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\CommerceStoredValueBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(DoctrineStoredValueRepository::class)]
final class DoctrineStoredValueRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private DoctrineStoredValueRepository $repository;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->repository = new DoctrineStoredValueRepository($entityManager);
    }

    public function testACardIsFoundByItsOwnCode(): void
    {
        $first = $this->card('AAAA-BBBB-CCCC-DDDD', '2026-11-03 10:00', 'A-1');
        $second = $this->card('EEEE-FFFF-GGGG-HHHH', '2026-11-03 10:00', 'A-1');
        $this->store();

        self::assertSame($second->id, $this->repository->findByCodeHash(GiftCardCode::fromString('EEEE-FFFF-GGGG-HHHH')->hash())?->id);
        self::assertSame($first->id, $this->repository->findByCodeHash(GiftCardCode::fromString('AAAA-BBBB-CCCC-DDDD')->hash())?->id);
        self::assertNull($this->repository->findByCodeHash(GiftCardCode::fromString('JJJJ-KKKK-LLLL-MMMM')->hash()));
    }

    public function testTheOriginOfACardIsReadBack(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        [$given] = Instrument::giftCard(GiftCardCode::fromString('AAAA-BBBB-CCCC-DDDD'), $this->cad(1_000), $at, $at->modify('+90 days'), null, GiftCardOrigin::Given);
        [$service] = Instrument::giftCard(GiftCardCode::fromString('EEEE-FFFF-GGGG-HHHH'), $this->cad(1_000), $at, $at->modify('+1 year'), 'A-1', GiftCardOrigin::Paid, true);
        $credit = Instrument::storeCredit('ada', Currency::of('CAD'), $at);

        foreach ([$given, $service, $credit] as $instrument) {
            $this->repository->addInstrument($instrument);
        }

        $this->store();

        $read = static fn (?Instrument $instrument): array => [$instrument?->origin, $instrument?->specificService];
        self::assertSame([GiftCardOrigin::Given, false], $read($this->repository->findByCodeHash(GiftCardCode::fromString('AAAA-BBBB-CCCC-DDDD')->hash())));
        self::assertSame([GiftCardOrigin::Paid, true], $read($this->repository->findByCodeHash(GiftCardCode::fromString('EEEE-FFFF-GGGG-HHHH')->hash())));
        self::assertSame([null, false], $read($this->repository->findStoreCredit('ada', 'CAD')));
    }

    public function testTheCardsOfAnOrderAreCountedAndListedInTheOrderTheyWereOpened(): void
    {
        $late = $this->card('AAAA-BBBB-CCCC-DDDD', '2026-11-03 12:00', 'A-1');
        $early = $this->card('EEEE-FFFF-GGGG-HHHH', '2026-11-03 10:00', 'A-1');
        $this->card('JJJJ-KKKK-LLLL-MMMM', '2026-11-03 11:00', 'A-2');
        $this->store();

        self::assertSame([2, 1, 0], [$this->repository->issuedFor('A-1'), $this->repository->issuedFor('A-2'), $this->repository->issuedFor('A-3')]);
        self::assertSame([$early->id, $late->id], array_map(static fn (Instrument $card): string => $card->id, $this->repository->cardsIssuedFor('A-1')));
        self::assertSame([], $this->repository->cardsIssuedFor('A-3'));
    }

    public function testTheCardsOfABatchAreListedInTheOrderTheyWereOpened(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        $batches = ['Salon A' => GiftCardBatch::issue('Salon A', 2, $at), 'Salon B' => GiftCardBatch::issue('Salon B', 1, $at)];
        $cards = [];

        foreach (['AAAA-BBBB-CCCC-DDDD' => '+2 hours', 'EEEE-FFFF-GGGG-HHHH' => '+1 hour', 'JJJJ-KKKK-LLLL-MMMM' => '+3 hours'] as $code => $later) {
            $cards[] = Instrument::giftCard(GiftCardCode::fromString($code), $this->cad(1_000), $at->modify($later), null, null, GiftCardOrigin::Given, false, null, $batches['JJJJ-KKKK-LLLL-MMMM' === $code ? 'Salon B' : 'Salon A']);
        }

        self::assertTrue($this->repository->addBatch($batches['Salon A'], [$cards[0], $cards[1]]));
        self::assertTrue($this->repository->addBatch($batches['Salon B'], [$cards[2]]));
        $this->card('NNNN-PPPP-QQQQ-RRRR', '2026-11-03 09:00', 'A-1');
        $this->store();

        $salonA = $this->repository->batchLabelled('Salon A');
        self::assertInstanceOf(GiftCardBatch::class, $salonA);
        self::assertSame([$batches['Salon A']->id, 'Salon A', 2], [$salonA->id, $salonA->label, $salonA->cardCount]);
        self::assertNull($this->repository->batchLabelled('Salon C'));
        self::assertSame([$cards[1][0]->id, $cards[0][0]->id], array_map(static fn (Instrument $card): string => $card->id, $this->repository->cardsInBatch($salonA)));
        self::assertSame([$cards[2][0]->id], array_map(static fn (Instrument $card): string => $card->id, $this->repository->cardsInBatch($batches['Salon B'])));
        self::assertSame([], $this->repository->cardsInBatch(GiftCardBatch::issue('Salon C', 1, $at)));
    }

    public function testASecondBatchUnderALabelIsRefusedAndStoresNothing(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        $first = GiftCardBatch::issue('Salon A', 1, $at);
        self::assertTrue($this->repository->addBatch($first, [Instrument::giftCard(GiftCardCode::generate(), $this->cad(1_000), $at, batch: $first)]));

        $second = GiftCardBatch::issue('Salon A', 1, $at);
        self::assertFalse($this->repository->addBatch($second, [Instrument::giftCard(GiftCardCode::generate(), $this->cad(1_000), $at, batch: $second)]));

        $this->entityManager->clear();
        self::assertSame($first->id, $this->repository->batchLabelled('Salon A')?->id);
        self::assertSame([], $this->repository->cardsInBatch($second));
        self::assertCount(1, $this->entityManager->getRepository(Instrument::class)->findAll());
    }

    public function testTheMovementsOfAnInstrumentAreListedInTheOrderTheyHappened(): void
    {
        $card = $this->card('AAAA-BBBB-CCCC-DDDD', '2026-11-03 12:00', 'A-1');
        $this->entityManager->persist($card->credit(MovementKind::Loaded, $this->cad(1_000), new DateTimeImmutable('2026-11-03 09:00 UTC')));
        $this->store();

        self::assertSame([MovementKind::Loaded, MovementKind::Issued], array_map(static fn (Movement $movement): MovementKind => $movement->kind, $this->repository->movementsOf($card->id)));
    }

    public function testARedemptionIsFoundByItsPayment(): void
    {
        $card = $this->card('AAAA-BBBB-CCCC-DDDD', '2026-11-03 10:00', 'A-1');
        $at = new DateTimeImmutable('2026-11-03 11:00 UTC');
        $this->entityManager->persist($card->redeem($this->cad(1_000), $at, 'A-2', 'p-1'));
        $this->entityManager->persist($card->redeem($this->cad(2_000), $at, 'A-3', 'p-2'));
        $this->store();

        self::assertSame([-2_000, -1_000], [$this->repository->redemptionOf('p-2')?->amount->minorUnits, $this->repository->redemptionOf('p-1')?->amount->minorUnits]);
        self::assertNull($this->repository->redemptionOf('p-3'));
    }

    public function testAStoreCreditIsFoundByItsHolderAndCurrency(): void
    {
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        $ada = Instrument::storeCredit('ada', Currency::of('CAD'), $at);
        $grace = Instrument::storeCredit('grace', Currency::of('CAD'), $at);
        $this->entityManager->persist($ada);
        $this->entityManager->persist($grace);
        $this->store();

        self::assertSame([$grace->id, $ada->id], [$this->repository->findStoreCredit('grace', 'CAD')?->id, $this->repository->findStoreCredit('ada', 'CAD')?->id]);
        self::assertNull($this->repository->findStoreCredit('ada', 'USD'));
    }

    /**
     * Each instrument's balance from its movements up to the moment, included; an instrument left at zero, or opened
     * later, is not read.
     */
    public function testTheBalancesAtAMomentAreSummedFromTheMovements(): void
    {
        $spent = $this->card('AAAA-BBBB-CCCC-DDDD', '2026-11-03 10:00 UTC', 'A-1');
        $this->entityManager->persist($spent->redeem($this->cad(2_000), new DateTimeImmutable('2026-11-30 00:00 UTC'), 'A-2', 'p-1'));
        $this->entityManager->persist($spent->redeem($this->cad(1_000), new DateTimeImmutable('2026-11-30 00:00:01 UTC'), 'A-3', 'p-2'));

        $voided = $this->card('EEEE-FFFF-GGGG-HHHH', '2026-11-03 10:00 UTC', 'A-4');
        $this->entityManager->persist($voided->void(new DateTimeImmutable('2026-11-04 10:00 UTC')));
        $this->card('JJJJ-KKKK-LLLL-MMMM', '2026-12-01 10:00 UTC', 'A-5');
        $at = new DateTimeImmutable('2026-11-03 10:00 UTC');
        [$given, $issued] = Instrument::giftCard(GiftCardCode::fromString('NNNN-PPPP-QQQQ-RRRR'), Money::of(1_000, Currency::of('USD')), $at, $at->modify('+90 days'), null, GiftCardOrigin::Given);
        $this->repository->addInstrument($given);
        $this->repository->addMovement($issued);

        $credit = Instrument::storeCredit('ada', Currency::of('CAD'), $at);
        $this->repository->addInstrument($credit);
        $this->entityManager->persist($credit->credit(MovementKind::Granted, $this->cad(300), $at));
        $this->entityManager->persist($given->credit(MovementKind::Loaded, Money::of(1_000, Currency::of('USD')), $at));
        $this->store();

        $balances = $this->repository->balancesAt(new DateTimeImmutable('2026-11-30 00:00 UTC'));
        usort($balances, static fn (InstrumentBalance $left, InstrumentBalance $right): int => [$left->kind->value, $left->balance->currency->code] <=> [$right->kind->value, $right->balance->currency->code]);

        self::assertSame([
            ['gift_card', 'paid', null, 3_000, 'CAD'],
            ['gift_card', 'given', '2027-02-01', 2_000, 'USD'],
            ['store_credit', null, null, 300, 'CAD'],
        ], array_map(static fn (InstrumentBalance $held): array => [$held->kind->value, $held->origin?->value, $held->expiresAt?->format('Y-m-d'), $held->balance->minorUnits, $held->balance->currency->code], $balances));
        self::assertSame(InstrumentKind::GiftCard, $balances[0]->kind);
        self::assertSame([], $this->repository->balancesAt(new DateTimeImmutable('2026-11-01 00:00 UTC')));
    }

    private function card(string $code, string $at, string $orderNumber): Instrument
    {
        [$card, $issued] = Instrument::giftCard(GiftCardCode::fromString($code), $this->cad(5_000), new DateTimeImmutable($at), null, $orderNumber);
        $this->repository->addInstrument($card);
        $this->repository->addMovement($issued);

        return $card;
    }

    private function store(): void
    {
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
