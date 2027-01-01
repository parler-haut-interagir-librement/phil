<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Http;

use Phil\Ddd\Exception\InvalidValue;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Http\ConfiguredHostTenants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredHostTenants::class)]
final class ConfiguredHostTenantsTest extends TestCase
{
    public function testEachHostServesItsTenant(): void
    {
        $hosts = new ConfiguredHostTenants(['shop.example' => 'general', 'Rose.Example' => 'rose', 'bücher.example' => 'books', 'shop.localhost' => 'dev']);

        self::assertSame('general', $hosts->tenantFor('shop.example')?->value);
        self::assertSame('rose', $hosts->tenantFor('rose.example')?->value);
        self::assertSame('books', $hosts->tenantFor('xn--bcher-kva.example')?->value);
        self::assertSame('dev', $hosts->tenantFor('shop.localhost')?->value);
        self::assertNull($hosts->tenantFor('www.shop.example'));
        self::assertNull($hosts->tenantFor('example'));
    }

    #[DataProvider('refusals')]
    public function testAMalformedHostIsRefused(string $host, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ConfiguredHostTenants([$host => 'general']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'port' => ['shop.example:8443', '"shop.example:8443" is not a host alone'];
        yield 'path' => ['shop.example/fr', '"shop.example/fr" is not a host alone'];
        yield 'trailing slash' => ['shop.example/', '"shop.example/" is not a host alone'];
        yield 'query' => ['shop.example?a=1', 'is not a host alone'];
        yield 'fragment' => ['shop.example#top', 'is not a host alone'];
        yield 'address' => ['192.0.2.1', '"192.0.2.1" is not a host: '];
        yield 'credentials' => ['me@shop.example', '"me@shop.example" is not a host: '];
    }

    public function testAHostListedTwiceOnceReadIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The host "shop.example" is listed twice.');

        new ConfiguredHostTenants(['shop.example' => 'general', 'SHOP.example' => 'rose']);
    }

    public function testAMalformedReferenceIsRefused(): void
    {
        $this->expectException(InvalidValue::class);

        new ConfiguredHostTenants(['shop.example' => '']);
    }

    public function testAnAliasServesTheTenantOfItsHost(): void
    {
        $hosts = new ConfiguredHostTenants(['rose.example' => 'rose', 'shop.example' => 'general'], ['WWW.Rose.Example' => 'Rose.Example', 'rosé.example' => 'rose.example']);

        self::assertSame('rose', $hosts->tenantFor('www.rose.example')?->value);
        self::assertSame('rose', $hosts->tenantFor('xn--ros-dma.example')?->value);
        self::assertSame('rose.example', $hosts->canonicalHostOf('www.rose.example'));
        self::assertSame('rose.example', $hosts->canonicalHostOf('xn--ros-dma.example'));
        self::assertNull($hosts->canonicalHostOf('rose.example'), 'A host is no alias.');
        self::assertNull($hosts->canonicalHostOf('elsewhere.example'));
        self::assertNull($hosts->tenantFor('elsewhere.example'));
    }

    /**
     * @param array<string, string> $aliases
     */
    #[DataProvider('aliasRefusals')]
    public function testAnAliasIsRefused(array $aliases, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ConfiguredHostTenants(['rose.example' => 'rose', 'shop.example' => 'general'], $aliases);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function aliasRefusals(): iterable
    {
        yield 'a host of its own' => [['Shop.Example' => 'rose.example'], 'The alias "shop.example" is a host of its own.'];
        yield 'listed twice' => [['www.rose.example' => 'rose.example', 'WWW.rose.example' => 'shop.example'], 'The alias "www.rose.example" is listed twice.'];
        yield 'of no host' => [['www.rose.example' => 'tavern.example'], 'The alias "www.rose.example" stands for "tavern.example", which is not a host of a tenant.'];
        yield 'of an alias' => [['www.rose.example' => 'rose.example', 'w3.rose.example' => 'www.rose.example'], 'stands for "www.rose.example", which is not a host of a tenant.'];
        yield 'a malformed alias' => [['www.rose.example:80' => 'rose.example'], 'is not a host alone'];
        yield 'a malformed host' => [['www.rose.example' => 'rose.example/'], 'is not a host alone'];
    }

    public function testTheLinksToATenantNameItsFirstHostOrTheOneChosen(): void
    {
        $hosts = ['Rose.Example' => 'rose', 'rose-bud.example' => 'rose', 'shop.example' => '42', 'shop-two.example' => '42'];
        $first = new ConfiguredHostTenants($hosts, ['www.rose.example' => 'rose.example']);

        self::assertSame('rose.example', $first->hostOf(TenantId::fromString('rose')));
        self::assertSame('shop.example', $first->hostOf(TenantId::fromString('42')));
        self::assertNull($first->hostOf(TenantId::fromString('tavern')));

        $chosen = new ConfiguredHostTenants($hosts, linkHosts: ['rose' => 'ROSE-bud.example', '42' => 'shop-two.example']);
        self::assertSame('rose-bud.example', $chosen->hostOf(TenantId::fromString('rose')));
        self::assertSame('shop-two.example', $chosen->hostOf(TenantId::fromString('42')));
    }

    #[DataProvider('linkHostRefusals')]
    public function testTheHostOfTheLinksIsOneOfTheTenants(string $tenant, string $host, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ConfiguredHostTenants(['rose.example' => 'rose', 'shop.example' => 'general'], ['www.rose.example' => 'rose.example'], [$tenant => $host]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function linkHostRefusals(): iterable
    {
        yield 'the host of another tenant' => ['rose', 'Shop.example', 'The links to the tenant "rose" name "shop.example", which is not one of its hosts.'];
        yield 'an alias' => ['rose', 'www.rose.example', 'name "www.rose.example", which is not one of its hosts.'];
        yield 'no host' => ['rose', 'tavern.example', 'name "tavern.example", which is not one of its hosts.'];
        yield 'a tenant without a host' => ['tavern', 'rose.example', 'The links to the tenant "tavern" name "rose.example", which is not one of its hosts.'];
        yield 'a malformed host' => ['rose', 'rose.example:80', 'is not a host alone'];
    }
}
