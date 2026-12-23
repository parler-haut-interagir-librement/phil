<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Application\WishLists;
use Phil\CommerceBundle\Domain\Contract\WishListRepository;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Privacy\WishListPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(WishListPrivacy::class)]
final class WishListPrivacyTest extends FunctionalTestCase
{
    public function testTheOwnerIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $lists = $this->service(WishLists::class, WishLists::class);
        $repository = $this->service(WishListRepository::class, WishListRepository::class);
        $at = new DateTimeImmutable('2026-12-22T10:00:00Z');
        $dice = SellableReference::of('product', 'dice');

        $birthday = $lists->create('member-1', 'Birthday', $at);
        $birthday->wish($dice, 3);
        $birthday->recordPurchase($dice, 1);

        $token = $lists->share($birthday);
        $lists->create('member-1', 'Later', $at->modify('+1 day'));
        $lists->create('member-2', 'Hers', $at);

        $entityManager->flush();
        $entityManager->clear();

        $privacy = new WishListPrivacy($repository, $entityManager);
        $owner = DataSubject::fromString('member-1');

        self::assertSame('commerce.wish_lists', $privacy->module()->value);
        self::assertSame(['wish_lists' => [
            ['name' => 'Birthday', 'shared' => true, 'created_at' => '2026-12-22T10:00:00+00:00', 'items' => [['reference' => $dice->value(), 'wanted' => 3, 'bought' => 1]]],
            ['name' => 'Later', 'shared' => false, 'created_at' => '2026-12-23T10:00:00+00:00', 'items' => []],
        ]], $privacy->export($owner));

        $report = $privacy->erase($owner);
        $entityManager->clear();

        self::assertSame(['phil_commerce_wish_list' => ErasureEffect::Deleted], $report->effects);
        self::assertSame($entityManager->getClassMetadata($birthday::class)->getTableName(), WishListPrivacy::TABLE);
        self::assertSame([], $privacy->export($owner));
        self::assertNull($lists->shared($token));
        self::assertSame(['member-2'], $entityManager->getConnection()->fetchFirstColumn('SELECT owner FROM phil_commerce_wish_list'));
        self::assertEquals($report, $privacy->erase($owner));
    }

    public function testEveryListIsExportedWhateverTheirNumber(): void
    {
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $lists = $this->service(WishLists::class, WishLists::class);

        for ($i = 0; $i < 101; ++$i) {
            $lists->create('member-1', 'List '.$i, new DateTimeImmutable());
        }

        $entityManager->flush();
        $privacy = new WishListPrivacy($this->service(WishListRepository::class, WishListRepository::class), $entityManager);
        $exported = $privacy->export(DataSubject::fromString('member-1'))['wish_lists'] ?? null;

        self::assertIsArray($exported);
        self::assertCount(101, $exported);
    }
}
