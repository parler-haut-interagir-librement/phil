<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Domain\Model\WishList;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Privacy\WishListPrivacy;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryCommerceStore;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WishListPrivacy::class)]
final class WishListPrivacyTest extends TestCase
{
    public function testTheOwnerIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $store = new InMemoryCommerceStore();
        $at = new DateTimeImmutable('2026-12-22T10:00:00Z');
        $dice = SellableReference::of('product', 'dice');
        $birthday = WishList::create('member-1', 'Birthday', $at);
        $birthday->wish($dice, 3);
        $birthday->recordPurchase($dice, 1);
        $birthday->shareUnder(hash('sha256', 'token'));

        $store->addWishList($birthday);
        $store->addWishList(WishList::create('member-1', 'Later', $at));
        $store->addWishList(WishList::create('member-2', 'Hers', $at));

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))->method('flush');
        $privacy = new WishListPrivacy($store, $entityManager);
        $owner = DataSubject::fromString('member-1');

        self::assertSame('commerce.wish_lists', $privacy->module()->value);
        self::assertSame(['wish_lists' => [
            ['name' => 'Birthday', 'shared' => true, 'created_at' => '2026-12-22T10:00:00+00:00', 'items' => [['reference' => $dice->value(), 'wanted' => 3, 'bought' => 1]]],
            ['name' => 'Later', 'shared' => false, 'created_at' => '2026-12-22T10:00:00+00:00', 'items' => []],
        ]], $privacy->export($owner));

        $report = $privacy->erase($owner);

        self::assertSame(['phil_commerce_wish_list' => ErasureEffect::Deleted], $report->effects);
        self::assertSame(['Hers'], array_map(static fn (WishList $list): string => $list->name(), $store->wishLists));
        self::assertSame([], $privacy->export($owner));
        self::assertEquals($report, $privacy->erase($owner));
    }
}
