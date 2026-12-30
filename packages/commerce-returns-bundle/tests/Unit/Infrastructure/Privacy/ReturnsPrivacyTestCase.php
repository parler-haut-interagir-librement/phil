<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Infrastructure\Doctrine\BinaryKeysListener as CommerceBinaryKeysListener;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\AdjustmentsType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\OrderLinesType;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnOrderLock;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLabel;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineCustomerReturns;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineReturnRepository;
use Phil\CommerceReturnsBundle\Infrastructure\Privacy\ReturnsPrivacy;
use Phil\Money\Currency;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only: each has an order returned, and a return without a receipt.
 */
abstract class ReturnsPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private DoctrineReturnRepository $returns;

    private ReturnsPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model', \dirname((string) new ReflectionClass(Order::class)->getFileName())], true);
        $configuration->enableNativeLazyObjects(true);

        $types = $configuration->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $types);

        foreach ([OrderLinesType::NAME => OrderLinesType::class, AdjustmentsType::NAME => AdjustmentsType::class] as $name => $type) {
            if (!$types->has($name)) {
                $types->register($name, $type);
            }
        }

        $this->entityManager = new EntityManager($this->connect($configuration), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new CommerceBinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->returns = new DoctrineReturnRepository($this->entityManager);
        $this->privacy = new ReturnsPrivacy(new DoctrineCustomerReturns($this->entityManager));
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheReturnsOfTheCustomerOnly(): void
    {
        [$return, $receiptless] = $this->returns();

        self::assertSame(['returns' => [
            [
                'id' => $return->id,
                'order_number' => 'A-1',
                'state' => 'authorized',
                'resolution' => null,
                'requested_at' => '2026-12-01T10:00:00+00:00',
                'lines' => [['line' => 'product:TEA', 'quantity' => 1, 'reason' => 'damaged']],
                'value' => '10.00',
                'currency' => 'CAD',
                'note' => 'Which Ada are you?',
                'label' => ['carrier' => 'Post', 'tracking' => 'TRACK-OF-ADA'],
            ],
            [
                'id' => $receiptless->id,
                'order_number' => null,
                'state' => 'requested',
                'resolution' => null,
                'requested_at' => '2026-12-02T10:00:00+00:00',
                'lines' => [['line' => 'product:TEA', 'quantity' => 1, 'reason' => 'damaged']],
                'value' => '10.00',
                'currency' => 'CAD',
                'note' => null,
                'label' => null,
            ],
        ]], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
    }

    public function testTheErasureKeepsTheAmountsAndNamesNobodyAnyMore(): void
    {
        [$return, $receiptless] = $this->returns();
        $connection = $this->entityManager->getConnection();
        $loaded = $this->returns->findReturn($return->id);
        self::assertInstanceOf(ReturnRequest::class, $loaded);

        $report = self::assertErasureLeavesNoPersonalValue($connection, $this->privacy, DataSubject::fromString('ann'), PersonalColumns::named(ReturnRequest::TABLE, ReturnRequest::TABLE, ['note', 'label'], ['id' => $return->id]));

        self::assertSame([ReturnRequest::TABLE => ErasureEffect::Redacted, ReturnOrderLock::TABLE => ErasureEffect::Pseudonymised, ReturnCreditNote::TABLE => ErasureEffect::Pseudonymised], $report->effects);
        $erased = $this->returns->findReturn($receiptless->id);
        self::assertInstanceOf(ReturnRequest::class, $erased);
        self::assertTrue($erased->isReceiptless());
        self::assertMatchesRegularExpression('/^no-receipt:erased-[0-9a-f-]{36}$/D', $erased->orderNumber);
        self::assertSame('10.00', $erased->value()->toDecimal());

        foreach ([ReturnRequest::TABLE, ReturnOrderLock::TABLE, ReturnCreditNote::TABLE] as $table) {
            self::assertEqualsCanonicalizing(['A-1', 'B-1', 'no-receipt:Ann', $erased->orderNumber], $connection->fetchFirstColumn('SELECT order_number FROM '.$table), $table);
        }

        self::assertSame([null, null, $loaded->version() + 1], [$this->returns->findReturn($return->id)?->note(), $this->returns->findReturn($return->id)?->label(), $this->returns->findReturn($return->id)?->version()]);
        self::assertSame(['Which Zoe are you?'], $connection->fetchFirstColumn('SELECT note FROM '.ReturnRequest::TABLE.' WHERE note IS NOT NULL'));
        self::assertSame([1, 2], array_map(fn (string $customer): int => \count((array) ($this->privacy->export(DataSubject::fromString($customer))['returns'] ?? [])), ['ann', 'Ann']));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
    }

    /**
     * @return array{ReturnRequest, ReturnRequest} the returns of `ann`, of an order then without a receipt
     */
    private function returns(): array
    {
        $returns = [];

        foreach (['A-1' => 'ann', 'B-1' => 'Ann'] as $number => $customer) {
            $order = Order::open($number, Currency::of('CAD'));
            $order->assignCustomer($customer);
            $this->entityManager->persist($order);
            // The latest requested is stored first: the export follows the dates, not the identifiers.
            $receiptless = $this->request(ReturnRequest::RECEIPTLESS.$customer, new DateTimeImmutable('2026-12-02 10:00:00 UTC'), null);
            $returns[$customer] = [$this->request($number, new DateTimeImmutable('2026-12-01 10:00:00 UTC'), $customer), $receiptless];
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        return $returns['ann'];
    }

    private function request(string $number, DateTimeImmutable $at, ?string $labelledFor): ReturnRequest
    {
        $return = ReturnRequest::request($number, Currency::of('CAD'), [ReturnLine::of('product:TEA', 1, ReturnReason::Damaged, 1_000, 1)], 0, $at);

        if (null !== $labelledFor) {
            $return->askForInformation('ann' === $labelledFor ? 'Which Ada are you?' : 'Which Zoe are you?', $at);
            $return->provideInformation($at);
            $return->authorize($at);
            $return->attachLabel(ReturnLabel::of('Post', 'ann' === $labelledFor ? 'TRACK-OF-ADA' : 'TRACK-OF-ZOE'));
        }

        $this->returns->lockOrder($number);
        $this->returns->addReturn($return);
        $this->returns->addCreditNote(ReturnCreditNote::issue('CN-'.bin2hex(substr($number, -4)), $return, 'R-1', [], $at));

        return $return;
    }

    /**
     * The variable of the server's URL, or null for SQLite in memory.
     */
    abstract protected function variable(): ?string;

    private function connect(Configuration $configuration): Connection
    {
        $variable = $this->variable();

        if (null === $variable) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
        }

        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url), $configuration);
    }
}
