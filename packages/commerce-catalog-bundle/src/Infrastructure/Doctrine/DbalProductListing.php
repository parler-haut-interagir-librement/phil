<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use JsonException;
use Override;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Application\Contract\ProductListing;
use Phil\CommerceCatalogBundle\Application\Contract\ShopperListing;
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\CommerceCatalogBundle\Application\ProductPage;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Exception\InvalidLocaleDimension;
use Phil\LocaleDimensions\Locale;
use Phil\Money\Currency;
use Phil\Money\Money;
use SortDirection;

/**
 * `ProductListing` on DBAL, without entities, so that a list of any length is read in the memory of a page: the rows of
 * `phil_commerce_catalog_product`, each joined to its family's and its sub-family's, read by SKU from the cursor on
 * with what a struck price needs, then the names of the page in the locale asked, in one query. Sub-families are never
 * listed: their variants are.
 *
 * Active, listed products are read in batches of the page's size; a channel's selection, kept as JSON, is
 * then checked on each row. A page reads ten batches at most: a channel that sells few of many products may get a short
 * page, whose cursor still reads on.
 */
final readonly class DbalProductListing implements ProductListing, ShopperListing
{
    public const string TABLE = 'phil_commerce_catalog_product';

    public const string TRANSLATIONS = 'phil_commerce_catalog_product_translation';

    /** The batches a page reads, at most. */
    public const int MAX_BATCHES = 10;

    public function __construct(
        private Connection $connection,
        private ?DeclaredLocales $locales = null,
    ) {
    }

    #[Override]
    public function page(?string $channel, ?string $after = null, int $limit = 50, ?string $locale = null, bool $families = true, SortDirection $direction = SortDirection::Ascending): ProductPage
    {
        return $this->pageFor(Shopper::guest(), $channel, $after, $limit, $locale, $families, $direction);
    }

    #[Override]
    public function pageFor(Shopper $shopper, ?string $channel, ?string $after = null, int $limit = 50, ?string $locale = null, bool $families = true, SortDirection $direction = SortDirection::Ascending): ProductPage
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException(\sprintf('A page lists 1 to %d products, not %d.', self::MAX_LIMIT, $limit));
        }

        $products = [];

        for ($batch = 0; $batch < self::MAX_BATCHES && \count($products) < $limit; ++$batch) {
            $rows = $this->rows($after, $limit, $direction);

            foreach ($rows as $row) {
                $after = $this->text($row['sku']);
                $product = $this->listed($row, $channel, $families, $shopper);

                if ($product instanceof ListedProduct && \count($products) < $limit) {
                    $products[] = $product;
                } elseif ($product instanceof ListedProduct) {
                    // A product past the page's end: the next page starts with it.
                    return new ProductPage($this->named($products, $locale), $products[$limit - 1]->sku);
                }
            }

            if (\count($rows) < $limit) {
                return new ProductPage($this->named($products, $locale), null);
            }
        }

        return new ProductPage($this->named($products, $locale), $after);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(?string $after, int $limit, SortDirection $direction): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('p.sku', 'p.kind', 'p.name', 'p.price', 'p.currency', 'p.tax_category', 'p.attributes', 'p.orderable', 'p.price_shown', 'p.channels', 'p.family', 'p.parent_sku', 'p.options', 'p.axes', 'p.audience')
            ->addSelect('p.priced_since', 'p.reference_price', 'p.reference_charged_from', 'p.reference_charged_until')
            ->addSelect('f.active AS family_active', 'f.visibility AS family_visibility', 'f.orderable AS family_orderable', 'f.price_shown AS family_price_shown', 'f.channels AS family_channels', 'f.axes AS family_axes', 'f.audience AS family_audience')
            ->addSelect('s.active AS sub_family_active', 's.visibility AS sub_family_visibility', 's.orderable AS sub_family_orderable', 's.price_shown AS sub_family_price_shown', 's.channels AS sub_family_channels', 's.audience AS sub_family_audience')
            ->from(self::TABLE, 'p')
            ->leftJoin('p', self::TABLE, 'f', 'f.sku = p.family')
            ->leftJoin('p', self::TABLE, 's', 's.sku = p.parent_sku')
            ->where('p.active = :active')
            ->andWhere('p.visibility = :listed')
            ->andWhere('p.sub_family = :subFamily')
            ->orderBy('p.sku', SortDirection::Ascending === $direction ? 'ASC' : 'DESC')
            ->setMaxResults($limit)
            ->setParameter('active', true, ParameterType::BOOLEAN)
            ->setParameter('subFamily', false, ParameterType::BOOLEAN)
            ->setParameter('listed', Visibility::Listed->value);

        if (null !== $after) {
            $query->andWhere(SortDirection::Ascending === $direction ? 'p.sku > :after' : 'p.sku < :after')->setParameter('after', $after);
        }

        return $query->executeQuery()->fetchAllAssociative();
    }

    /**
     * The product of a row, unless the channel does not list it, its audiences hide it from the shopper, or it is a
     * family and families are left out.
     *
     * @param array<string, mixed> $row
     */
    private function listed(array $row, ?string $channel, bool $families, Shopper $shopper): ?ListedProduct
    {
        $axes = $this->list($row['axes']);

        if ((!$families && [] !== $axes) || !$this->sells($this->list($row['channels']), $channel)) {
            return null;
        }

        $offer = Offer::of(Visibility::Listed, $this->flag($row['orderable']) && $this->flag($row['price_shown']), $this->flag($row['price_shown']));

        foreach (array_keys(array_filter(['family' => $row['family'], 'sub_family' => $row['parent_sku']], \is_string(...))) as $above) {
            // A variant is listed while its family, and its sub-family, are: active, sold through the channel, listed.
            if (!$this->flag($row[$above.'_active']) || Visibility::Listed->value !== $row[$above.'_visibility'] || !$this->sells($this->list($row[$above.'_channels']), $channel)) {
                return null;
            }

            $offer = $offer->stricter(Offer::of(Visibility::Listed, $this->flag($row[$above.'_orderable']) && $this->flag($row[$above.'_price_shown']), $this->flag($row[$above.'_price_shown'])));
        }

        $reserved = false;

        foreach ([$row['audience'], $row['family_audience'], $row['sub_family_audience']] as $json) {
            $audience = $this->audience($json);

            if ($audience instanceof Audience) {
                $offer = $audience->restrict($offer, $shopper);
                $reserved = true;
            }
        }

        if (!$offer->isListed()) {
            return null;
        }

        $currency = Currency::of($this->text($row['currency']));

        return new ListedProduct(
            $this->text($row['sku']),
            ProductKind::from($this->text($row['kind'])),
            $this->text($row['name']),
            Money::of($this->integer($row['price']), $currency),
            $this->text($row['tax_category']),
            $offer,
            $this->sorted($this->map($row['attributes'])),
            null === $row['family'] ? null : $this->text($row['family']),
            $this->inAxisOrder($this->map($row['options']), $this->list($row['family_axes'])),
            $axes,
            $this->moment($row['priced_since']),
            $this->referencePrice($row, $currency),
            $reserved,
        );
    }

    /**
     * The audience of a column, as `Product::audience()` reads it: one no longer readable admits nobody.
     */
    private function audience(mixed $json): ?Audience
    {
        if (!\is_string($json)) {
            return null;
        }

        try {
            $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return Audience::nobody();
        }

        return null === $decoded ? null : Audience::fromArray($decoded) ?? Audience::nobody();
    }

    /**
     * The reference price of a row, as `Product::referencePrice()` reads it: `null` unless its price and both its
     * moments are kept.
     *
     * @param array<string, mixed> $row
     */
    private function referencePrice(array $row, Currency $currency): ?ReferencePrice
    {
        $from = $this->moment($row['reference_charged_from']);
        $until = $this->moment($row['reference_charged_until']);

        if (null === $row['reference_price'] || !$from instanceof DateTimeImmutable || !$until instanceof DateTimeImmutable) {
            return null;
        }

        return ReferencePrice::of(Money::of($this->integer($row['reference_price']), $currency), $from, $until);
    }

    /**
     * A moment kept in UTC by the type `datetime_utc_immutable`, as the ORM reads it back.
     */
    private function moment(mixed $value): ?DateTimeImmutable
    {
        $moment = $this->connection->getConfiguration()->getTypeProvider()->get(Types::DATETIME_UTC_IMMUTABLE)->convertToPHPValue($value, $this->connection->getDatabasePlatform());

        return $moment instanceof DateTimeImmutable ? $moment : null;
    }

    /**
     * @param list<string> $channels the selection; every channel when empty
     */
    private function sells(array $channels, ?string $channel): bool
    {
        return [] === $channels || \in_array($channel, $channels, true);
    }

    /**
     * @param list<ListedProduct> $products
     *
     * @return list<ListedProduct>
     */
    private function named(array $products, ?string $locale): array
    {
        $chain = $this->chain($locale);

        if ([] === $chain || [] === $products) {
            return $products;
        }

        $rows = $this->connection->createQueryBuilder()
            ->select('t.product', 't.locale', 't.name')
            ->from(self::TRANSLATIONS, 't')
            ->where('t.product IN (:skus)')
            ->andWhere('t.locale IN (:locales)')
            ->setParameter('skus', array_map(static fn (ListedProduct $product): string => $product->sku, $products), ArrayParameterType::STRING)
            ->setParameter('locales', $chain, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative();
        $names = [];

        foreach ($rows as $row) {
            if ('' !== $row['name']) {
                $names[$this->text($row['product'])][$this->text($row['locale'])] = $this->text($row['name']);
            }
        }

        return array_map(static function (ListedProduct $product) use ($names, $chain): ListedProduct {
            foreach ($chain as $locale) {
                if (isset($names[$product->sku][$locale])) {
                    return $product->named($names[$product->sku][$locale]);
                }
            }

            return $product;
        }, $products);
    }

    /**
     * The locales of a served locale's chain, in order; none without declared locales or for a locale not served.
     *
     * @return list<string>
     */
    private function chain(?string $locale): array
    {
        if (null === $locale || !$this->locales instanceof DeclaredLocales) {
            return [];
        }

        try {
            $locale = Locale::fromString($locale);
        } catch (InvalidLocaleDimension) {
            return [];
        }

        return $this->locales->isServed($locale) ? array_map(static fn (Locale $each): string => $each->value, $this->locales->chainFor($locale)->locales) : [];
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * A flag column: 0 and 1 on MySQL and SQLite, a boolean on PostgreSQL.
     */
    private function flag(mixed $value): bool
    {
        return (bool) $value;
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The attributes by name, as the product keeps them: MySQL gives the keys of a JSON object in an order of its own.
     *
     * @param array<string, string> $map
     *
     * @return array<string, string>
     */
    private function sorted(array $map): array
    {
        ksort($map, \SORT_STRING);

        return $map;
    }

    /**
     * @return list<string>
     */
    private function list(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true, 4, \JSON_THROW_ON_ERROR) : null;

        return \is_array($decoded) ? array_values(array_map(strval(...), array_filter($decoded, \is_scalar(...)))) : [];
    }

    /**
     * The options in the order of the family's axes: MySQL keeps a JSON object with its shorter keys first.
     *
     * @param array<string, string> $options
     * @param list<string>          $axes
     *
     * @return array<string, string>
     */
    private function inAxisOrder(array $options, array $axes): array
    {
        $ordered = [];

        foreach ($axes as $axis) {
            if (isset($options[$axis])) {
                $ordered[$axis] = $options[$axis];
            }
        }

        return $ordered + $options;
    }

    /**
     * @return array<string, string>
     */
    private function map(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true, 4, \JSON_THROW_ON_ERROR) : null;
        $map = [];

        foreach (\is_array($decoded) ? $decoded : [] as $key => $value) {
            if (\is_scalar($value)) {
                $map[(string) $key] = (string) $value;
            }
        }

        return $map;
    }
}
