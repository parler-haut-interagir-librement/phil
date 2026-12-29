<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure\Doctrine;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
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
 * On an in-memory SQLite database.
 */
#[CoversClass(DoctrineStoredValueRepository::class)]
final class StoredValueQueriesTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineStoredValueRepository $repository;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->repository = new DoctrineStoredValueRepository($this->entityManager);
        $this->at = new DateTimeImmutable('2026-12-01T10:00:00Z');
    }

    public function testTheCreditsOfACustomerComeByCurrencyAndLoadNobodyElse(): void
    {
        // Without an `ORDER BY`, SQLite then gives the rows backwards.
        $this->entityManager->getConnection()->executeStatement('PRAGMA reverse_unordered_selects = ON');

        foreach ([['ada', 'CAD'], ['ada', 'USD'], ['bob', 'CAD']] as [$holder, $currency]) {
            $this->repository->addInstrument(Instrument::storeCredit($holder, Currency::of($currency), $this->at));
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame(['CAD', 'USD'], array_map(static fn (Instrument $credit): string => $credit->balance->currency->code, $this->repository->storeCreditsOf('ada')));
        self::assertCount(2, $this->entityManager->getUnitOfWork()->getIdentityMap()[Instrument::class] ?? []);
    }

    public function testABatchIsStoredWholeAndFoundByItsLabelUnderTheListenersOfTheApplication(): void
    {
        /** @var ArrayObject<int, class-string> $seen */
        $seen = new ArrayObject();
        $this->entityManager->getEventManager()->addEventListener(Events::prePersist, new readonly class($seen) {
            /**
             * @param ArrayObject<int, class-string> $seen
             */
            public function __construct(private ArrayObject $seen)
            {
            }

            public function prePersist(PrePersistEventArgs $event): void
            {
                $this->seen->append($event->getObject()::class);
            }
        });
        $first = GiftCardBatch::issue('Summer', 2, $this->at);
        $second = GiftCardBatch::issue('Winter', 1, $this->at);

        self::assertTrue($this->repository->addBatch($first, [$this->card(), $this->card()]));
        self::assertTrue($this->repository->addBatch($second, [$this->card()]));

        self::assertSame([GiftCardBatch::class, Instrument::class, Movement::class, Instrument::class, Movement::class, GiftCardBatch::class, Instrument::class, Movement::class], $seen->getArrayCopy());
        self::assertSame([$first->id, $second->id], [$this->repository->batchLabelled('Summer')?->id, $this->repository->batchLabelled('Winter')?->id]);
    }

    public function testARedemptionIsFoundByItsPayment(): void
    {
        [$card, $issued] = $this->card();
        $this->repository->addInstrument($card);
        $this->repository->addMovement($issued);

        foreach (['payment-1', 'payment-2'] as $payment) {
            $this->repository->addMovement($card->redeem(Money::of(100, Currency::of('CAD')), $this->at, 'A-1', $payment));
        }

        $this->entityManager->flush();

        self::assertSame(['payment-1', 'payment-2', null], array_map(fn (string $payment): ?string => $this->repository->redemptionOf($payment)?->payment, ['payment-1', 'payment-2', 'payment-3']));
    }

    /**
     * @return array{Instrument, Movement}
     */
    private function card(): array
    {
        return Instrument::giftCard(GiftCardCode::generate(), Money::of(1_000, Currency::of('CAD')), $this->at);
    }
}
