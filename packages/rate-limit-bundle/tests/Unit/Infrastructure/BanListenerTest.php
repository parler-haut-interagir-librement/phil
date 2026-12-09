<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Infrastructure;

use Phil\RateLimitBundle\Application\Banishment;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Application\KeyResolvers;
use Phil\RateLimitBundle\Application\Limiters;
use Phil\RateLimitBundle\Infrastructure\Ban\CacheBanList;
use Phil\RateLimitBundle\Infrastructure\Http\BanListener;
use Phil\RateLimitBundle\Tests\Unit\Fixture\HeaderKey;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Locator;
use Phil\RateLimitBundle\Tests\Unit\Fixture\ScriptedLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(BanListener::class)]
final class BanListenerTest extends TestCase
{
    public function testTheMainRequestOfABannedKeyIsRefused(): void
    {
        $bans = new CacheBanList(new ArrayAdapter(), new MockClock());
        $bans->ban('alice', 60);

        $listener = new BanListener(new Banishment(new Limiters(new Locator(['penalty' => new ScriptedLimiter()]), ['penalty' => ['key' => 'header', 'amount' => 1]]), new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']), $bans, 'penalty', 60));
        $request = Request::create('/');
        $request->headers->set('X-Account', 'alice');

        $kernel = self::createStub(HttpKernelInterface::class);

        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST));
        $listener->onKernelRequest(new RequestEvent($kernel, Request::create('/'), HttpKernelInterface::MAIN_REQUEST));

        $this->expectException(TooManyRequests::class);
        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
    }

    public function testItRunsBetweenTheRouterAndTheFirewall(): void
    {
        self::assertSame(12, BanListener::PRIORITY);
    }
}
