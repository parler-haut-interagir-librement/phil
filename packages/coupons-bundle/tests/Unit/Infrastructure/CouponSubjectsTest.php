<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Infrastructure\Notifications\CouponSubjects;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(CouponSubjects::class)]
final class CouponSubjectsTest extends TestCase
{
    private InMemoryCouponStore $store;

    private UrlGeneratorInterface $urls;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->add(Shop::coupon());

        $routes = new RouteCollection();
        $routes->add('shop', new Route('/shop'));

        $this->urls = new UrlGenerator($routes, new RequestContext(host: 'example.org', scheme: 'https'));
    }

    public function testACouponIsItsCodeAndTheShopWithItApplied(): void
    {
        self::assertEquals(new ResolvedSubject('SPRING26', 'https://example.org/shop?coupon=SPRING26'), new CouponSubjects($this->store, $this->urls, 'shop', 'coupon')->resolve(new SubjectReference('coupon', 'SPRING26'), 'fr'));
    }

    public function testWithoutRouteOrParameterTheCodeLinksNowhere(): void
    {
        $reference = new SubjectReference('coupon', 'SPRING26');

        self::assertEquals(new ResolvedSubject('SPRING26'), new CouponSubjects($this->store)->resolve($reference, null));
        self::assertEquals(new ResolvedSubject('SPRING26'), new CouponSubjects($this->store, $this->urls, null, 'coupon')->resolve($reference, null));
        self::assertEquals(new ResolvedSubject('SPRING26'), new CouponSubjects($this->store, $this->urls, 'shop')->resolve($reference, null));
        self::assertEquals(new ResolvedSubject('SPRING26'), new CouponSubjects($this->store, $this->urls, 'unknown', 'coupon')->resolve($reference, null));
    }

    public function testOtherSubjectsAndCodesGoneHaveNoLabel(): void
    {
        $subjects = new CouponSubjects($this->store, $this->urls, 'shop', 'coupon');
        $this->store->add(Shop::coupon('OLD23456', archived: true));

        self::assertNull($subjects->resolve(new SubjectReference('comment', 'SPRING26'), null));
        self::assertNull($subjects->resolve(new SubjectReference('coupon', 'OTHER234'), null));
        self::assertNull($subjects->resolve(new SubjectReference('coupon', 'OLD23456'), null));
        self::assertNull($subjects->resolve(new SubjectReference('coupon', 'A'), null));
    }
}
