<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceCatalogBundle\Domain\Model\PriceBook;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\PriceTier;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The shop the tests sell in: the channel `web` on `localhost`, starting orders in Quebec, and its products by SKU —
 * BOOK listed but not orderable, DICE priced 18 $ by the channel's book over its 20 $, MAP at 5 $, the family SHIRT
 * with its variants SHIRT-M and SHIRT-S, SECRET left to its direct link, and GONE withdrawn.
 */
final class Shop
{
    private function __construct()
    {
    }

    public static function seed(EntityManagerInterface $entityManager): void
    {
        $cad = Currency::of('CAD');
        $channel = Channel::create('web', 'Web', $cad, 'en', null, 'QC');
        $channel->answerOn('localhost');
        $entityManager->persist($channel);

        $book = Product::create('BOOK', ProductKind::Physical, 'Rule book', Money::of(3_500, $cad), 'goods');
        $book->changeOffer(Offer::of(Visibility::Listed, false));
        $dice = Product::create('DICE', ProductKind::Physical, 'Dice set', Money::of(2_000, $cad), 'goods');
        $dice->describe('colour', 'red');
        $map = Product::create('MAP', ProductKind::Physical, 'Map', Money::of(500, $cad), 'goods');
        $shirt = Product::create('SHIRT', ProductKind::Physical, 'Shirt', Money::of(1_500, $cad), 'goods');
        $shirt->defineAxes(['size']);
        $small = Product::variant($shirt, 'SHIRT-S', ['size' => 'S']);
        $medium = Product::variant($shirt, 'SHIRT-M', ['size' => 'M'], Money::of(1_700, $cad));
        $secret = Product::create('SECRET', ProductKind::Physical, 'Secret', Money::of(100, $cad), 'goods');
        $secret->changeOffer(Offer::of(Visibility::Unlisted));
        $gone = Product::create('GONE', ProductKind::Physical, 'Gone', Money::of(100, $cad), 'goods');
        $gone->withdraw();

        foreach ([$book, $dice, $map, $shirt, $small, $medium, $secret, $gone] as $product) {
            $entityManager->persist($product);
        }

        $prices = PriceBook::create('web', 'Web prices', $cad, null, 'web');
        $prices->setPrice(PriceTier::of('DICE', 1, Money::of(1_800, $cad)));
        $entityManager->persist($prices);
        $entityManager->flush();
        $entityManager->clear();
    }
}
