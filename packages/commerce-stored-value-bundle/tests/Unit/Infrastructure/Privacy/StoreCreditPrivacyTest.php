<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\CommerceStoredValueBundle\Application\StoredValueLiability;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\CommerceStoredValueBundle\Infrastructure\Privacy\StoreCreditPrivacy;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On an in-memory SQLite database, whose rows are read back past the entity manager.
 */
#[CoversClass(StoreCreditPrivacy::class)]
#[CoversClass(DoctrineStoredValueRepository::class)]
#[CoversClass(Instrument::class)]
final class StoreCreditPrivacyTest extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private DoctrineStoredValueRepository $repository;

    private StoreCredits $credits;

    private StoreCreditPrivacy $privacy;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->repository = new DoctrineStoredValueRepository($this->entityManager);
        $this->credits = new StoreCredits($this->repository);
        $this->privacy = new StoreCreditPrivacy($this->repository, $this->repository);
        $this->at = new DateTimeImmutable('2026-12-01T10:00:00Z');
    }

    public function testTheExportGivesEachBalanceAndItsMovements(): void
    {
        $this->grant('ada', Money::of(700, Currency::of('USD')), $this->at);
        $this->grant('ada', $this->cad(1_500), $this->at, 'Broken cup', 'A-1');
        $this->grant('bob', $this->cad(100), $this->at);
        $voided = $this->credits->of('ada', Currency::of('USD'));
        $credit = $this->credits->of('ada', Currency::of('CAD'));
        self::assertNotNull($voided);
        self::assertNotNull($credit);
        $this->repository->addMovement($voided->void($this->at->modify('+1 hour'), 'Account closed'));
        $this->repository->addMovement($credit->redeem($this->cad(500), $this->at->modify('+1 day'), 'A-2', '0190'));

        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame('commerce.store_credit', $this->privacy->module()->value);
        self::assertSame(['store_credits' => [
            ['currency' => 'CAD', 'balance' => '10.00', 'opened_at' => '2026-12-01T10:00:00+00:00', 'active' => true, 'movements' => [
                ['kind' => 'granted', 'amount' => '15.00', 'balance_after' => '15.00', 'occurred_at' => '2026-12-01T10:00:00+00:00', 'order_number' => 'A-1', 'note' => 'Broken cup'],
                ['kind' => 'redeemed', 'amount' => '-5.00', 'balance_after' => '10.00', 'occurred_at' => '2026-12-02T10:00:00+00:00', 'order_number' => 'A-2', 'note' => null],
            ]],
            ['currency' => 'USD', 'balance' => '0.00', 'opened_at' => '2026-12-01T10:00:00+00:00', 'active' => false, 'movements' => [
                ['kind' => 'granted', 'amount' => '7.00', 'balance_after' => '7.00', 'occurred_at' => '2026-12-01T10:00:00+00:00', 'order_number' => null, 'note' => null],
                ['kind' => 'voided', 'amount' => '-7.00', 'balance_after' => '0.00', 'occurred_at' => '2026-12-01T11:00:00+00:00', 'order_number' => null, 'note' => 'Account closed'],
            ]],
        ]], $this->privacy->export(DataSubject::fromString('ada')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('zoe')));
    }

    public function testTheErasureLeavesTheBalancesUnderOnePseudonymAndNoTraceOfThePerson(): void
    {
        $this->grant('ada', $this->cad(1_500), $this->at, 'Ada, by phone', 'A-1');
        $this->grant('ada', $this->cad(300), $this->at, 'Ada again', 'no-receipt:ada');
        $this->grant('ada', Money::of(700, Currency::of('USD')), $this->at);
        $this->grant('bea', $this->cad(20), $this->at, 'Broken cup', 'no-receipt:bea');
        [$card, $issued] = Instrument::giftCard(GiftCardCode::fromString('AAAA-BBBB-CCCC-DDDD'), $this->cad(5_000), $this->at);
        $this->repository->addInstrument($card);
        $this->repository->addMovement($issued);
        $this->repository->addMovement($card->credit(MovementKind::Loaded, $this->cad(100), $this->at, note: 'Top-up'));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $liability = new StoredValueLiability($this->repository)->at($this->at);

        $report = self::assertErasureLeavesNoPersonalValue(
            $this->entityManager->getConnection(),
            $this->privacy,
            DataSubject::fromString('ada'),
            PersonalColumns::named(StoreCreditPrivacy::INSTRUMENT_TABLE, StoreCreditPrivacy::INSTRUMENT_TABLE, ['holder'], ['holder' => 'ada']),
            PersonalColumns::named(StoreCreditPrivacy::MOVEMENT_TABLE, StoreCreditPrivacy::MOVEMENT_TABLE, ['order_number', 'note'], ['order_number' => 'no-receipt:ada']),
        );
        $this->entityManager->clear();

        self::assertSame([StoreCreditPrivacy::INSTRUMENT_TABLE => ErasureEffect::Pseudonymised, StoreCreditPrivacy::MOVEMENT_TABLE => ErasureEffect::Redacted], $report->effects);
        self::assertEquals($liability, new StoredValueLiability($this->repository)->at($this->at));

        $holders = $this->column("SELECT DISTINCT holder FROM phil_commerce_stored_value_instrument WHERE holder IS NOT NULL AND holder <> 'bea'");
        self::assertCount(1, $holders);
        self::assertMatchesRegularExpression('/^erased:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $holders[0]);
        self::assertSame(['CAD:1800', 'USD:700'], array_map(static fn (Instrument $credit): string => $credit->balance->currency->code.':'.$credit->balance->minorUnits, $this->repository->storeCreditsOf($holders[0])));
        self::assertSame(['A-1', 'no-receipt:bea'], $this->column('SELECT order_number FROM phil_commerce_stored_value_movement WHERE order_number IS NOT NULL ORDER BY order_number'));
        self::assertSame(['Broken cup', 'Top-up'], $this->column('SELECT note FROM phil_commerce_stored_value_movement WHERE note IS NOT NULL ORDER BY note'));
        self::assertSame(20, $this->credits->balance('bea', Currency::of('CAD'))->minorUnits);
        self::assertSame(0, $this->credits->balance('ada', Currency::of('CAD'))->minorUnits);
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ada')));

        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ada')));
        self::assertSame($holders, $this->column("SELECT DISTINCT holder FROM phil_commerce_stored_value_instrument WHERE holder IS NOT NULL AND holder <> 'bea'"));
    }

    /**
     * What the application granted and did not write yet is erased as well.
     */
    public function testAGrantNotWrittenYetIsErasedToo(): void
    {
        $this->credits->grant('ada', $this->cad(100), $this->at, 'Ada, by phone', 'no-receipt:ada');

        $this->privacy->erase(DataSubject::fromString('ada'));

        self::assertSame([], $this->column("SELECT holder FROM phil_commerce_stored_value_instrument WHERE holder = 'ada'"));
        self::assertSame(['0'], $this->column('SELECT COUNT(note) + COUNT(order_number) FROM phil_commerce_stored_value_movement'));
    }

    public function testARefundStillComesBackToTheCreditOfAnErasedCustomer(): void
    {
        $this->grant('ada', $this->cad(1_000), $this->at);
        $credit = $this->credits->of('ada', Currency::of('CAD'));
        self::assertNotNull($credit);
        $this->repository->addMovement($credit->redeem($this->cad(400), $this->at, 'A-1', 'payment-1'));
        $this->privacy->erase(DataSubject::fromString('ada'));
        $this->entityManager->clear();

        $spent = $this->repository->redemptionOf('payment-1');
        self::assertNotNull($spent);
        $erased = $this->repository->findInstrument($spent->instrument);
        self::assertNotNull($erased);
        $this->repository->addMovement($erased->credit(MovementKind::Restored, $this->cad(400), $this->at, 'A-1', 'payment-1'));
        $this->entityManager->flush();

        self::assertSame(1_000, $erased->balance->minorUnits);
        self::assertStringStartsWith('erased:', (string) $erased->holder);
    }

    public function testAGiftCardTakesNoPseudonym(): void
    {
        [$card] = Instrument::giftCard(GiftCardCode::generate(), $this->cad(100), $this->at);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('Only a store credit has a holder to replace by a pseudonym.');

        $card->pseudonymize('erased:1');
    }

    /**
     * Written at once: the next grant finds the credit this one opened.
     */
    private function grant(string $holder, Money $amount, DateTimeImmutable $at, ?string $note = null, ?string $orderNumber = null): void
    {
        $this->credits->grant($holder, $amount, $at, $note, $orderNumber);
        $this->entityManager->flush();
    }

    /**
     * @return list<string>
     */
    private function column(string $sql): array
    {
        return array_map(static function (mixed $value): string {
            self::assertIsScalar($value);

            return (string) $value;
        }, $this->entityManager->getConnection()->fetchFirstColumn($sql));
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
