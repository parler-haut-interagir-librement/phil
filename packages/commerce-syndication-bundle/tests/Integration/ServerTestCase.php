<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceSyndicationBundle\Application\Inbox;
use Phil\CommerceSyndicationBundle\Application\PartnerReturns;
use Phil\CommerceSyndicationBundle\Domain\Model\LedgerEntry;
use Phil\CommerceSyndicationBundle\Domain\Model\OutgoingMessage;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerReturn;
use Phil\CommerceSyndicationBundle\Domain\Model\PartnerShipment;
use Phil\CommerceSyndicationBundle\Domain\Model\PublishedPrice;
use Phil\CommerceSyndicationBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSyndicationBundle\Infrastructure\Doctrine\DoctrineSyndicationRepository;
use Phil\CommerceSyndicationBundle\Infrastructure\Http\SyndicationWebhookController;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\OvertakenReturns;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\Partners;
use Phil\CommerceSyndicationBundle\Tests\Unit\Support\RecordingTrackingHandler;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\StandardWebhooks\Signer;
use Phil\StandardWebhooks\WebhookId;
use Phil\StandardWebhooks\WebhookTimestamp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The module's mapping and queries on a real server, read from the environment: moments written and compared in UTC
 * from a process on another zone, the claim of a message, the purge, the prices in effect, the ledger's entries of an
 * order and of its returns, the parcels and returns read back, the lock that admits one return of an order at a time.
 */
abstract class ServerTestCase extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineSyndicationRepository $repository;

    private string $zone;

    private string $url;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->zone = date_default_timezone_get();
        date_default_timezone_set('America/Toronto');
        $this->url = $url;
        $this->entityManager = $this->entityManager();
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->repository = new DoctrineSyndicationRepository($this->entityManager);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->zone)) {
            date_default_timezone_set($this->zone);
        }

        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testAReturnSeesTheReturnsCommittedMeanwhileAndWaitsForTheOrderLockedByAnother(): void
    {
        $reseller = Partners::reseller();
        $cad = Currency::of('CAD');
        $at = new DateTimeImmutable('2026-11-12 22:30:00 UTC');
        $this->repository->addPartner($reseller);
        $this->repository->record(LedgerEntry::of($reseller, 'R-77', Money::of(1_400, $cad), $at, [['sku' => 'TEA-1', 'quantity' => 2, 'unit_cost' => 700]]));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $other = $this->entityManager();
        $otherRepository = new DoctrineSyndicationRepository($other);
        $other->getConnection()->executeStatement($this->shortLockWait());
        $other->getConnection()->beginTransaction();
        // The other transaction reads first: under MySQL's repeatable reads, its plain reads keep this snapshot.
        self::assertSame([], $otherRepository->returnsOf('reseller', 'R-77'));

        $this->entityManager->wrapInTransaction(function () use ($reseller, $cad, $at): void {
            self::assertSame([], $this->repository->lockReturnsOf('reseller', 'R-77'));
            $this->repository->addReturn(PartnerReturn::request($reseller, 'RET-1', 'R-77', $cad, ['TEA-1' => 2], $at));
        });

        try {
            self::assertSame([['RET-1', ['TEA-1' => 2]]], array_map(static fn (PartnerReturn $return): array => [$return->returnNumber, $return->requested], $otherRepository->lockReturnsOf('reseller', 'R-77')));
            self::assertNotInstanceOf(MariaDBPlatform::class, $other->getConnection()->getDatabasePlatform());
        } catch (LockLost) {
            self::assertInstanceOf(MariaDBPlatform::class, $other->getConnection()->getDatabasePlatform());
        }

        $other->getConnection()->rollBack();
        $other->clear();

        $this->entityManager->wrapInTransaction(function () use ($other, $otherRepository): void {
            $this->repository->lockReturnsOf('reseller', 'R-77');
            $other->getConnection()->beginTransaction();

            try {
                $otherRepository->lockReturnsOf('reseller', 'R-77');
                self::fail('Two transactions locked the same order at once.');
            } catch (DriverException $driverException) {
                // MySQL's lock wait timeout, or PostgreSQL's lock_not_available, which DBAL does not convert.
                self::assertTrue($driverException instanceof LockWaitTimeoutException || '55P03' === $driverException->getSQLState());
            } finally {
                $other->getConnection()->rollBack();
            }
        });

        $other->getConnection()->close();
    }

    /**
     * @return iterable<string, array{int, int, list<string>}>
     */
    public static function returnsReceivedAtOnce(): iterable
    {
        yield 'together what the order holds' => [1, Response::HTTP_NO_CONTENT, ['RET-1', 'RET-2']];
        yield 'together more than the order holds' => [2, Response::HTTP_BAD_REQUEST, ['RET-1']];
    }

    /**
     * Another connection commits a return of the same order once the message's transaction has read, before it locks.
     *
     * @param list<string> $recorded
     */
    #[DataProvider('returnsReceivedAtOnce')]
    public function testAReturnReceivedWhileAnotherIsCommittedCountsItAndIsHandledOnce(int $quantity, int $status, array $recorded): void
    {
        $reseller = Partners::reseller();
        $cad = Currency::of('CAD');
        $at = new DateTimeImmutable('2026-11-12 22:30:00 UTC');
        $this->repository->addPartner($reseller);
        $this->repository->record(LedgerEntry::of($reseller, 'R-77', Money::of(1_400, $cad), $at, [['sku' => 'TEA-1', 'quantity' => 2, 'unit_cost' => 700]]));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $other = $this->entityManager();
        $returns = new OvertakenReturns($this->repository, static function () use ($other, $reseller, $cad, $at): void {
            $repository = new DoctrineSyndicationRepository($other);
            $other->wrapInTransaction(static function () use ($repository, $reseller, $cad, $at): void {
                $repository->lockReturnsOf('reseller', 'R-77');
                $repository->addReturn(PartnerReturn::request($reseller, 'RET-1', 'R-77', $cad, ['TEA-1' => 1], $at));
            });
        });
        $handler = new RecordingTrackingHandler();
        $inbox = new Inbox($this->repository, $this->repository, $this->repository, $this->repository, $this->repository, 'shop', 300, returns: new PartnerReturns($this->repository, $this->repository, $this->repository, $returns, [$handler]));
        $controller = new SyndicationWebhookController($inbox, new RetriedTransaction($this->entityManager), new MockClock($at));

        $body = \sprintf('{"type":"return.requested","audience":"shop","data":{"order":"R-77","return":"RET-2","currency":"CAD","lines":[{"sku":"TEA-1","quantity":%d}]}}', $quantity);
        $request = Request::create('/syndication/reseller', 'POST', content: $body);

        foreach (new Signer()->sign(WebhookId::fromString('msg_1'), WebhookTimestamp::fromDateTime($at), $body, Partners::resellerKey())->toArray() as $name => $value) {
            $request->headers->set($name, $value);
        }

        self::assertSame($status, $controller($request, 'reseller')->getStatusCode());
        self::assertSame($other->getConnection()->getDatabasePlatform() instanceof MariaDBPlatform ? 2 : 1, $returns->locks);
        self::assertSame(1 === $quantity ? ['requested RET-2'] : [], $handler->calls);
        $other->clear();
        self::assertSame($recorded, array_map(static fn (PartnerReturn $return): string => $return->returnNumber, new DoctrineSyndicationRepository($other)->returnsOf('reseller', 'R-77')));
        $other->getConnection()->close();
    }

    public function testMessagesAreClaimedAndPurgedInUtc(): void
    {
        $reseller = Partners::reseller();
        $this->repository->addPartner($reseller);
        // A moment of the process's zone: a column kept in that zone would hold 22:30, not the UTC instant.
        $at = new DateTimeImmutable('2026-11-12 22:30:00 America/Toronto');
        $message = OutgoingMessage::to($reseller, 'product.updated', ['sku' => 'TEA-1'], $at);
        $this->repository->queue($message);
        $this->entityManager->flush();

        self::assertSame('2026-11-13 03:30:00', $this->entityManager->getConnection()->fetchOne('SELECT created_at FROM phil_commerce_syndication_outgoing'));
        self::assertSame([$message->id], array_map(static fn (OutgoingMessage $due): string => $due->id, $this->repository->due($at, 10)));
        self::assertSame([], $this->repository->due($at->modify('-1 second'), 10));
        self::assertTrue($this->repository->claim($message, $at, $at->modify('+30 minutes')));
        self::assertFalse($this->repository->claim($message, $at->modify('+29 minutes'), $at->modify('+59 minutes')));
        self::assertSame([], $this->repository->due($at->modify('+29 minutes'), 10));

        $message->delivered($at);
        $this->entityManager->flush();
        self::assertSame(0, $this->repository->purgeOutgoing($at));
        self::assertSame(1, $this->repository->purgeOutgoing($at->modify('+1 second')));
    }

    public function testPricesLedgerParcelsAndReturnsAreReadBack(): void
    {
        $reseller = Partners::reseller();
        $this->repository->addPartner($reseller);
        $at = new DateTimeImmutable('2026-11-12 22:30:00 America/Toronto');
        $cad = Currency::of('CAD');
        $this->repository->recordPrice(PublishedPrice::of($reseller, 'TEA-1', Money::of(1_000, $cad), Money::of(700, $cad), $at->modify('-10 days')));
        $this->repository->recordPrice(PublishedPrice::of($reseller, 'TEA-1', Money::of(1_000, $cad), Money::of(650, $cad), $at->modify('-2 days')));
        $this->repository->record(LedgerEntry::of($reseller, 'R-77', Money::of(1_400, $cad), $at, [['sku' => 'TEA-1', 'quantity' => 2, 'unit_cost' => 700]]));
        $this->repository->record(LedgerEntry::credit($reseller, 'R-77', 'RET-1', Money::of(-700, $cad), $at->modify('+1 day'), [['sku' => 'TEA-1', 'quantity' => 1, 'unit_cost' => 700]]));
        $this->repository->addShipment(PartnerShipment::of($reseller, 'SH-1', 'R-77', ['TEA-1' => 2], $at, 'Canada Post', 'CP1'));

        $return = PartnerReturn::request($reseller, 'RET-1', 'R-77', $cad, ['TEA-1' => 1], $at);
        $return->receive(['TEA-1' => 1], Money::of(700, $cad), $at->modify('+1 day'));

        $this->repository->addReturn($return);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame([650], array_map(static fn (PublishedPrice $price): int => $price->cost->minorUnits, $this->repository->pricesInEffectSince('reseller', ['TEA-1'], 'CAD', $at->modify('-1 day'))['TEA-1'] ?? []));
        self::assertSame([700, 650], array_map(static fn (PublishedPrice $price): int => $price->cost->minorUnits, $this->repository->pricesInEffectSince('reseller', ['TEA-1'], 'CAD', $at->modify('-5 days'))['TEA-1'] ?? []));
        self::assertSame([1_400, [['sku' => 'TEA-1', 'quantity' => 2, 'unit_cost' => 700]]], [$this->repository->findEntry('reseller', 'R-77')?->amount->minorUnits, $this->repository->findEntry('reseller', 'R-77')?->lines]);
        self::assertSame([null, 'RET-1'], array_map(static fn (LedgerEntry $entry): ?string => $entry->returnNumber, $this->repository->entriesOf('reseller', 'R-77')));
        self::assertSame([['SH-1', ['TEA-1' => 2], '2026-11-13 03:30 UTC']], array_map(static fn (PartnerShipment $shipment): array => [$shipment->shipment, $shipment->lines, $shipment->shippedAt->format('Y-m-d H:i T')], $this->repository->shipmentsOf('reseller', 'R-77')));
        self::assertSame([['RET-1', 700, ['TEA-1' => 1]]], array_map(static fn (PartnerReturn $return): array => [$return->returnNumber, $return->credit?->minorUnits, $return->received()], $this->repository->returnsOf('reseller', 'R-77')));
        self::assertNull($this->repository->findReturn('reseller', 'RET-2'));
    }

    private function entityManager(): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $parameters = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($this->url);

        $entityManager = new EntityManager(DriverManager::getConnection($parameters), $configuration);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return $entityManager;
    }

    private function shortLockWait(): string
    {
        return $this->entityManager->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform ? "SET lock_timeout = '1s'" : 'SET SESSION innodb_lock_wait_timeout = 1';
    }
}
