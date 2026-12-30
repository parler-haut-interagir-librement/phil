<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Override;
use Phil\CommerceCatalogBundle\Domain\Model\PriceBook;
use Phil\CommerceCatalogBundle\Domain\ValueObject\PriceTier;
use Phil\CommerceStorefrontBundle\Application\DisplayPrices;
use Phil\CommerceStorefrontBundle\Application\ProductDetails;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use Phil\CommerceWholesaleBundle\Application\QuantityRules;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The products' pages of a store whose quantity rules, of phil/commerce-wholesale-bundle, refuse a single unit.
 */
#[CoversClass(ProductDetails::class)]
#[CoversClass(DisplayPrices::class)]
final class WholesaleTest extends StorefrontTestCase
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    protected static function kernelOptions(): array
    {
        return ['environment' => TestKernel::WHOLESALE];
    }

    public function testAProductSoldBySixShowsThePriceOfSixAndSaysSo(): void
    {
        $cad = Currency::of('CAD');
        $prices = PriceBook::create('bulk', 'Bulk prices', $cad, null, 'web');
        $prices->setPrice(PriceTier::of('MAP', 6, Money::of(400, $cad)));
        $this->entityManager()->persist($prices);
        $this->rule('MAP', 6, 6);

        $page = $this->client->request('GET', '/shop/products/MAP');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('4.00', $page->filter('.phil-storefront__price')->text());
        self::assertSame('Sold from 6 units: CA$24.00.', $page->filter('.phil-storefront__minimum')->text());
        self::assertSame(['6', '6'], [$page->filter('input[name=quantity]')->attr('value'), $page->filter('input[name=quantity]')->attr('min')]);
        $offer = $this->offer($page);
        self::assertSame('4.00', $offer['price']);
        self::assertSame(['@type' => 'QuantitativeValue', 'minValue' => 6], $offer['eligibleQuantity']);
    }

    public function testAProductSoldByTheUnitSaysNothingOfAQuantity(): void
    {
        $this->rule('MAP', 1, 2);

        foreach (['MAP', 'DICE'] as $sku) {
            $page = $this->client->request('GET', '/shop/products/'.$sku);

            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter('.phil-storefront__minimum'));
            self::assertSame(['1', '1'], [$page->filter('input[name=quantity]')->attr('value'), $page->filter('input[name=quantity]')->attr('min')]);
            self::assertArrayNotHasKey('eligibleQuantity', $this->offer($page));
        }
    }

    public function testAVariantSoldBySixSaysSoInTheChoiceOfItsFamily(): void
    {
        $this->rule('SHIRT-S', 6);

        $page = $this->client->request('GET', '/shop/products/SHIRT');

        self::assertResponseIsSuccessful();
        self::assertSame(['M — CA$17.00', 'S — CA$15.00 (from 6 units)'], $page->filter('select[name=sku] option')->each(static fn (Crawler $node): string => $node->text()));
        self::assertSame('1', $page->filter('input[name=quantity]')->attr('min'));
    }

    public function testTheListStillShowsAProductSoldBySix(): void
    {
        $this->rule('DICE', 6);

        $this->client->request('GET', '/shop/');

        self::assertResponseIsSuccessful();
    }

    private function rule(string $sku, int $minimum, int $increment = 1): void
    {
        $this->service(QuantityRules::class)->set($sku, null, $minimum, null, $increment);
        $this->entityManager()->flush();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function offer(Crawler $page): array
    {
        $schema = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertIsArray($schema['offers']);

        return $schema['offers'];
    }
}
