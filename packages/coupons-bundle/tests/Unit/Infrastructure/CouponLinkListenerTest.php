<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Phil\CouponsBundle\Infrastructure\Http\CouponLinkListener;
use Phil\CouponsBundle\Infrastructure\Http\PendingCoupon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(CouponLinkListener::class)]
#[CoversClass(PendingCoupon::class)]
final class CouponLinkListenerTest extends TestCase
{
    /**
     * @param array<string, mixed> $query
     */
    private function visit(array $query, bool $session = true, int $type = HttpKernelInterface::MAIN_REQUEST, string $parameter = 'coupon'): PendingCoupon
    {
        $request = Request::create('/donate', 'GET', $query);

        if ($session) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }

        $requests = new RequestStack([$request]);
        $pending = new PendingCoupon($requests);
        new CouponLinkListener($pending, $parameter)(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, $type));

        return $pending;
    }

    public function testALinkKeepsItsCodeInTheSession(): void
    {
        $pending = $this->visit(['coupon' => 'spring-26']);

        self::assertSame('SPRING26', $pending->get()?->value);

        $pending->forget();
        self::assertNull($pending->get());
    }

    public function testTheParameterIsConfigured(): void
    {
        self::assertSame('SPRING26', $this->visit(['code' => 'SPRING26'], parameter: 'code')->get()?->value);
        self::assertNull($this->visit(['coupon' => 'SPRING26'], parameter: 'code')->get());
    }

    public function testATextThatCannotBeACodeIsIgnored(): void
    {
        self::assertNull($this->visit(['coupon' => '<b>'])->get());
        self::assertNull($this->visit(['coupon' => ['SPRING26']])->get());
        self::assertNull($this->visit([])->get());
    }

    public function testASubRequestIsIgnored(): void
    {
        self::assertNull($this->visit(['coupon' => 'SPRING26'], type: HttpKernelInterface::SUB_REQUEST)->get());
    }

    public function testARequestWithoutSessionKeepsNothing(): void
    {
        $pending = $this->visit(['coupon' => 'SPRING26'], false);

        self::assertNull($pending->get());
        $pending->forget();
    }

    public function testNoRequestHasNoCode(): void
    {
        $pending = new PendingCoupon(new RequestStack());

        self::assertNull($pending->get());
        $pending->forget();
    }

    public function testAValueChangedInTheSessionIsReadAgain(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/');
        $request->setSession($session);

        $pending = new PendingCoupon(new RequestStack([$request]));

        $session->set(PendingCoupon::SESSION_KEY, 12);
        self::assertNull($pending->get());
        $session->set(PendingCoupon::SESSION_KEY, '<b>');
        self::assertNull($pending->get());
        $session->set(PendingCoupon::SESSION_KEY, 'spring26');
        self::assertSame('SPRING26', $pending->get()?->value);
        self::assertSame('phil_coupons.pending', PendingCoupon::SESSION_KEY);
    }
}
