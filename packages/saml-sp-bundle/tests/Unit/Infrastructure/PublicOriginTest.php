<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Tests\Unit\Infrastructure;

use Phil\SamlSpBundle\Infrastructure\Routing\PublicOrigin;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

#[CoversClass(PublicOrigin::class)]
final class PublicOriginTest extends TestCase
{
    public function testAnOriginIsRead(): void
    {
        self::assertNull(PublicOrigin::read(null, false));
        self::assertNull(PublicOrigin::read('', false));
        self::assertSame('app.example.com', PublicOrigin::read('https://app.example.com/', false)?->host);
        self::assertSame(8000, PublicOrigin::read('http://localhost:8000', true)?->port);
    }

    #[TestWith(['https://app.example.com/app'])]
    #[TestWith(['https://app.example.com/?a=b'])]
    #[TestWith(['https://app.example.com/#a'])]
    public function testMoreThanAnOriginIsRefused(string $origin): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_saml_sp.public_origin" is an origin — a scheme, a host and a port');

        PublicOrigin::read($origin, false);
    }

    public function testAnAddressThatIsNoneIsRefusedWithItsReason(): void
    {
        try {
            PublicOrigin::read('app.example.com', false);
            self::fail('The origin was read.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            $previous = $invalidConfigurationException->getPrevious();
            self::assertInstanceOf(InvalidUrl::class, $previous);
            self::assertSame('"phil_saml_sp.public_origin" is the address of the site, such as https://example.com: '.$previous->getMessage(), $invalidConfigurationException->getMessage());
        }
    }

    public function testOnlyAnUnboundedProductionIsRefused(): void
    {
        PublicOrigin::assertBound(Url::fromString('https://app.example.com'), 'prod', []);
        PublicOrigin::assertBound(null, 'prod', ['{^app\.example\.com$}i']);
        PublicOrigin::assertBound(null, 'test', []);

        $this->expectException(InvalidConfigurationException::class);
        PublicOrigin::assertBound(null, 'prod', []);
    }
}
