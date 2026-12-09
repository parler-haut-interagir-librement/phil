<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Functional;

use Override;
use Phil\CouponsBundle\Application\Accepted;
use Phil\CouponsBundle\Application\Coupons;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\PhilCouponsBundle;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\CouponsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(PhilCouponsBundle::class)]
final class CouponsTest extends WebTestCase
{
    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
    }

    private function coupons(): Coupons
    {
        $coupons = self::getContainer()->get(Coupons::class);
        $this->assertInstanceOf(Coupons::class, $coupons);

        return $coupons;
    }

    public function testACodeIsDefinedCheckedRedeemedAndGivenBackInTheDatabase(): void
    {
        $coupons = $this->coupons();
        $coupons->define(Offer::percentage('members', 25, ['membership']));
        $coupons->create('MEMBERS26', 'members', new Terms(1));

        $accepted = $coupons->check('members-26', Shop::purchase(['membership:family' => 8_000, 'donation' => 2_000]));
        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertEquals(Shop::cad(2_000), $accepted->discount);

        $coupons->redeem('MEMBERS26', 'order-1', Shop::purchase(['membership' => 8_000]));
        self::assertSame(Refusal::Exhausted, $coupons->check('MEMBERS26', Shop::purchase(['membership' => 8_000])));

        $coupons->release('order-1');
        self::assertInstanceOf(Accepted::class, $coupons->check('MEMBERS26', Shop::purchase(['membership' => 8_000])));
    }

    public function testALinkOpensTheCheckoutWithTheCodeApplied(): void
    {
        $this->client->request('GET', '/checkout');
        self::assertSame('none', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/checkout?coupon=spring-26');
        self::assertSame('SPRING26', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/checkout');
        self::assertSame('SPRING26', $this->client->getResponse()->getContent());
    }

    public function testTheNextOrderCouponIsIssuedOnce(): void
    {
        $this->coupons()->define(Offer::amount('thank-you', Shop::cad(500)));
        $issuer = self::getContainer()->get(NextOrderCoupons::class);
        $this->assertInstanceOf(NextOrderCoupons::class, $issuer);

        $coupon = $issuer->issue('order-1', 'member-1');

        self::assertNotNull($coupon);
        self::assertMatchesRegularExpression('/^MERCI[A-Z0-9]{6}$/D', $coupon->code->value);
        self::assertEquals($coupon, $issuer->issue('order-1', 'member-1'));
        self::assertSame(Refusal::OtherCustomer, $this->coupons()->check($coupon->code->value, Shop::purchase(customer: 'member-2')));
    }

    public function testTheCommandWritesABatch(): void
    {
        $this->coupons()->define(Offer::percentage('partners', 10));
        $kernel = $this->client->getKernel();
        $tester = new CommandTester(new Application($kernel)->find('phil:coupons:generate'));

        self::assertSame(0, $tester->execute(['offer' => 'partners', 'count' => '5'], ['capture_stderr_separately' => true]));
        self::assertCount(5, explode("\n", trim($tester->getDisplay())));
        self::assertNotNull($this->coupons()->find(explode("\n", trim($tester->getDisplay()))[0]));
    }

    public function testTheRefusalsAreTranslated(): void
    {
        $translator = self::getContainer()->get('translator');
        $this->assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame('This code has expired.', $translator->trans(Refusal::Expired->translationKey(), [], 'phil_coupons', 'en'));
        self::assertSame('Ce code est échu.', $translator->trans(Refusal::Expired->translationKey(), [], 'phil_coupons', 'fr'));
    }
}
