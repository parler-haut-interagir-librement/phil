<?php

declare(strict_types=1);

namespace Phil\BrowserSecurityBundle\Tests\Unit\Application;

use Phil\BrowserSecurityBundle\Application\FetchMetadataPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FetchMetadataPolicy::class)]
final class FetchMetadataPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string, ?string, string}>
     */
    public static function allowed(): iterable
    {
        yield 'no browser' => [null, null, null, 'POST'];
        yield 'the site itself' => ['same-origin', 'cors', 'empty', 'POST'];
        yield 'an address typed' => ['none', 'navigate', 'document', 'GET'];
        yield 'another subdomain' => ['same-site', 'no-cors', 'image', 'GET'];
        yield 'a link followed' => ['cross-site', 'navigate', 'document', 'GET'];
        yield 'a link checked by HEAD' => ['cross-site', 'navigate', 'document', 'HEAD'];
        yield 'a page framed' => ['cross-site', 'navigate', 'iframe', 'GET'];
        yield 'a navigation without destination' => ['cross-site', 'navigate', null, 'GET'];
    }

    #[DataProvider('allowed')]
    public function testAllowed(?string $site, ?string $mode, ?string $destination, string $method): void
    {
        self::assertTrue(new FetchMetadataPolicy()->allows($site, $mode, $destination, $method));
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a form posted' => ['cross-site', 'navigate', 'document', 'POST'];
        yield 'a fetch' => ['cross-site', 'cors', 'empty', 'GET'];
        yield 'an image hotlinked' => ['cross-site', 'no-cors', 'image', 'GET'];
        yield 'a script included' => ['cross-site', 'no-cors', 'script', 'GET'];
        yield 'an object' => ['cross-site', 'navigate', 'object', 'GET'];
        yield 'an embed' => ['cross-site', 'navigate', 'embed', 'GET'];
        yield 'a websocket' => ['cross-site', 'websocket', 'websocket', 'GET'];
        yield 'no mode' => ['cross-site', null, null, 'GET'];
        yield 'a value no browser sends' => ['elsewhere', 'cors', 'empty', 'POST'];
    }

    #[DataProvider('refused')]
    public function testRefused(?string $site, ?string $mode, ?string $destination, string $method): void
    {
        self::assertFalse(new FetchMetadataPolicy()->allows($site, $mode, $destination, $method));
    }

    public function testAnotherSubdomainCanBeDistrusted(): void
    {
        $policy = new FetchMetadataPolicy(sameSite: false);

        self::assertFalse($policy->allows('same-site', 'cors', 'empty', 'POST'));
        self::assertTrue($policy->allows('same-site', 'navigate', 'document', 'GET'));
        self::assertTrue($policy->allows('same-origin', 'cors', 'empty', 'POST'));
    }
}
