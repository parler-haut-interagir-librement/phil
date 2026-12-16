<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Http;

use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\FixedTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(DownloadsGuard::class)]
final class DownloadsGuardTest extends TestCase
{
    public function testOnlyAPostWithTheTokenIsTrusted(): void
    {
        $guard = new DownloadsGuard(new FixedTokens());

        self::assertSame('valid', $guard->token());
        self::assertTrue($guard->isTrustedRequest(new Request(request: ['_token' => 'valid'], server: ['REQUEST_METHOD' => 'POST'])));
    }

    #[TestWith(['GET', 'valid'])]
    #[TestWith(['POST', 'forged'])]
    #[TestWith(['POST', ''])]
    public function testAnotherMethodOrTokenIsNot(string $method, string $token): void
    {
        $request = new Request(request: ['_token' => $token], server: ['REQUEST_METHOD' => $method]);

        self::assertFalse(new DownloadsGuard(new FixedTokens())->isTrustedRequest($request));
    }
}
