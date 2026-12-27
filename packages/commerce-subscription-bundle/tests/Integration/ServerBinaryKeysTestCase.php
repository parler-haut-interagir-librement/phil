<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Integration;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Address\Address;
use Phil\CommerceSubscriptionBundle\Domain\Gift\GiftRenewal;
use Phil\CommerceSubscriptionBundle\Domain\Model\Gift;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\OrderAddress;
use Phil\CommerceSubscriptionBundle\Domain\Model\Seat;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\DeliveryAddress;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\StableIdentifier;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineDeliveryAddressRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSeatRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\OfferJsonDefaultListener;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Subscribers and orders that differ by case or accent on a real server read from the environment: each has their own
 * subscription, seat and addresses, and the tables of the version before are migrated with their rows kept.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?EntityManager $entityManager = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->entityManager?->getConnection()->close();
        $this->entityManager = null;
    }

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $connection = $entityManager->getConnection();
        $before = $this->entityManager();
        $this->createTables($entityManager, $this->schema($before));
        $before->getConnection()->close();

        $this->store($entityManager, 'A-1', 'Ann');
        $this->store($entityManager, 'B-1', 'Zoe');
        $tables = array_map(static fn (string $class): string => $entityManager->getClassMetadata($class)->getTableName(), array_keys(BinaryKeysListener::FIELDS));
        $read = static fn (): array => array_map(static function (string $table) use ($connection): array {
            $rows = $connection->fetchAllAssociative('SELECT * FROM '.$table);
            sort($rows);

            return $rows;
        }, $tables);
        $rows = $read();
        self::assertNotContains([], $rows, 'every table holds rows before the migration');

        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertSame($rows, $read());

        foreach (BinaryKeysListener::FIELDS as $class => $fields) {
            $metadata = $entityManager->getClassMetadata($class);

            foreach ($fields as $field) {
                $column = $metadata->getColumnName($field);

                foreach (['a-1', 'ann', 'ánn'] as $value) {
                    self::assertSame([], $connection->fetchFirstColumn('SELECT '.$column.' FROM '.$metadata->getTableName().' WHERE '.$column.' = ?', [$value]), $class.'::'.$field);
                }
            }
        }

        $this->store($entityManager, 'a-1', 'ann');
        self::assertNotSame($rows, $read());
    }

    public function testSubscribersWhoseIdentifiersAreAlmostTheSameHaveTheirOwnSubscriptions(): void
    {
        $entityManager = $this->fresh();
        $people = ['Ann' => 'A-1', 'ann' => 'a-1', 'ann ' => 'B-1'];

        foreach ($people as $person => $number) {
            $this->store($entityManager, $number, $person);
        }

        $subscriptions = new DoctrineSubscriptionRepository($entityManager);
        $copies = new DoctrineDeliveryAddressRepository($entityManager);
        $subscriber = static fn (Subscription $subscription): string => $subscription->subscriber;

        foreach ($people as $person => $number) {
            self::assertSame([$person], array_map($subscriber, $subscriptions->forSubscriber($person)), \sprintf('"%s"', $person));
            self::assertSame([$number], array_map(static fn (OrderAddress $copy): string => $copy->orderNumber, $copies->ofSubscriber($person, 10)), \sprintf('"%s"', $person));
            self::assertSame($person, $copies->find($number)?->subscriber);
        }

        self::assertSame([], $subscriptions->forSubscriber('ANN'));
        self::assertEqualsCanonicalizing(['Ann', 'ann'], array_map($subscriber, $subscriptions->forSubscribers(['Ann', 'ann', 'ANN'])));
    }

    public function testErasingTheAddressesOfOneSubscriberLeavesThoseOfTheOthers(): void
    {
        $entityManager = $this->fresh();

        foreach (['Ann' => 'A-1', 'ann' => 'a-1', 'ann ' => 'B-1'] as $person => $number) {
            $this->store($entityManager, $number, $person);
        }

        $copies = new DoctrineDeliveryAddressRepository($entityManager);
        self::assertSame(2, $copies->erase('ann'));
        $entityManager->clear();

        self::assertNull($copies->find('a-1'));

        foreach (['Ann' => 'A-1', 'ann ' => 'B-1'] as $person => $number) {
            self::assertNotNull($copies->find($number), \sprintf('"%s"', $person));
            self::assertNotNull(new DoctrineSubscriptionRepository($entityManager)->forSubscriber($person)[0]->deliveryAddress(), \sprintf('"%s"', $person));
        }
    }

    public function testMembersWhoseIdentifiersDifferByCaseHaveTheirOwnSeat(): void
    {
        $entityManager = $this->fresh();
        $this->store($entityManager, 'A-1', 'Ann');
        $seats = new DoctrineSeatRepository($entityManager);
        $subscription = new DoctrineSubscriptionRepository($entityManager)->forSubscriber('Ann')[0];

        self::assertNull($seats->find($subscription->id, 'ann'));

        $seats->add(Seat::assign($subscription, StableIdentifier::of('ann', 'member'), new DateTimeImmutable('2026-12-01 10:00:00 UTC')));
        $entityManager->flush();
        self::assertSame(2, $seats->count($subscription->id));
    }

    /**
     * One entity of each kind for this order and this person, flushed.
     */
    private function store(EntityManager $entityManager, string $orderNumber, string $person): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $price = Money::of(999, Currency::of('CAD'));
        $offer = Offer::create('crew-'.bin2hex($orderNumber), 'crew', 0, 'Crew', $price, BillingPeriod::of(BillingUnit::Month), 0, 'digital', ['crew'], 5);
        $identifier = StableIdentifier::of(trim($person), 'person');
        $address = DeliveryAddress::of(Address::of('CA', ['givenName' => 'Ada', 'locality' => 'Montreal']), 'post');
        $subscription = Subscription::start($offer, $person, $at);
        $subscription->shipTo($address);
        $subscription->awaitPayment($orderNumber, $at);

        $awaited = Gift::buy($offer, $identifier, 3, GiftRenewal::EndsAtTerm, $at);
        $awaited->awaitPayment($orderNumber, $price);

        $redeemed = Gift::buy($offer, $identifier, 3, GiftRenewal::EndsAtTerm, $at);
        $redeemed->awaitPayment($orderNumber, $price);

        $code = $redeemed->paid($orderNumber, $at->add(new DateInterval('P1Y')));
        $given = Subscription::fromGift($offer, StableIdentifier::of('friend-'.bin2hex($orderNumber), 'beneficiary'), trim($person), 3, $price, $at);
        $redeemed->redeem($code, $identifier, $given, $at);

        foreach ([$offer, $subscription, $awaited, $redeemed, $given, Seat::assign($subscription, $identifier, $at), OrderAddress::freeze($subscription, $address, $orderNumber, $at)] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * The module's tables created afresh: only those, since the server is shared with the tests of other packages.
     */
    private function fresh(): EntityManager
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager, $this->schema($entityManager));

        return $entityManager;
    }

    /**
     * Without the listener, the mapping is that of a version whose keys kept the default collation.
     */
    private function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url)), $config);

        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new OfferJsonDefaultListener());

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
            $this->entityManager = $entityManager;
        }

        return $entityManager;
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function createTables(EntityManager $entityManager, Schema $schema): void
    {
        $connection = $entityManager->getConnection();
        $manager = $connection->createSchemaManager();
        new SchemaTool($entityManager)->dropSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }
    }
}
