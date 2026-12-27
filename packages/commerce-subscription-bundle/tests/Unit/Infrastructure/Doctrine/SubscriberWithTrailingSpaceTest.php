<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Address\Address;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\OrderAddress;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\DeliveryAddress;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineDeliveryAddressRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSubscriptionRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On SQLite, under its `RTRIM` collation, which ignores trailing spaces as `utf8mb4_bin` does: `ann ` is another person
 * than `ann`.
 */
#[CoversClass(DoctrineDeliveryAddressRepository::class)]
#[CoversClass(DoctrineSubscriptionRepository::class)]
final class SubscriberWithTrailingSpaceTest extends TestCase
{
    public function testATrailingSpaceNamesAnotherPerson(): void
    {
        $entityManager = $this->entityManager();
        $at = new DateTimeImmutable('2026-12-01');
        $offer = Offer::create('crew', 'crew', 0, 'Crew', Money::of(999, Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), 0, 'digital');
        $address = DeliveryAddress::of(Address::of('CA', ['givenName' => 'Ada', 'locality' => 'Montreal']), 'post');
        $entityManager->persist($offer);
        $held = [];

        foreach (['ann ' => 'A-1', 'ann' => 'A-2'] as $subscriber => $number) {
            $held[$subscriber] = Subscription::start($offer, $subscriber, $at);
            $held[$subscriber]->shipTo($address);
            $entityManager->persist($held[$subscriber]);
            $entityManager->persist(OrderAddress::freeze($held[$subscriber], $address, $number, $at));
        }

        $entityManager->flush();
        $subscriptions = new DoctrineSubscriptionRepository($entityManager);
        $copies = new DoctrineDeliveryAddressRepository($entityManager);

        self::assertSame([$held['ann']], $subscriptions->forSubscriber('ann'));
        self::assertSame([$held['ann ']], $subscriptions->forSubscriber('ann '));
        self::assertSame(['A-2'], array_map(static fn (OrderAddress $copy): string => $copy->orderNumber, $copies->ofSubscriber('ann', 10)));
        self::assertSame(2, $copies->erase('ann'));
        $entityManager->clear();
        self::assertNotNull($copies->find('A-1'));
        self::assertNotNull($subscriptions->forSubscriber('ann ')[0]->deliveryAddress());
    }

    private function entityManager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new class {
            public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
            {
                foreach (BinaryKeysListener::FIELDS[$event->getClassMetadata()->getName()] ?? [] as $field) {
                    $event->getClassMetadata()->getFieldMapping($field)->options = ['collation' => 'RTRIM'];
                }
            }
        });
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }
}
