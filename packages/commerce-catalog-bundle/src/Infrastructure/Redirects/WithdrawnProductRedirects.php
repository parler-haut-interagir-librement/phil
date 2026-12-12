<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\Redirects;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;
use Override;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;
use Phil\RedirectsBundle\Application\Contract\RedirectProvider;
use Phil\RedirectsBundle\Domain\Enum\RedirectStatus;
use Phil\RedirectsBundle\Domain\Exception\InvalidRedirect;
use Phil\RedirectsBundle\Domain\ValueObject\RedirectRule;
use Phil\RedirectsBundle\Domain\ValueObject\SourcePattern;
use Phil\RedirectsBundle\Domain\ValueObject\Target;

/**
 * The redirects of the products withdrawn for good, for `phil/redirects-bundle`, which tries them when the former
 * page of a product answers 404: a `301` to the page of the product that replaces it or to the page its successor
 * names, a `410 Gone` for a product gone without one.
 *
 * A successor withdrawn in turn is followed to its own, `MAX_HOPS` times at most, so that a visitor is sent once; a
 * product withdrawn without a successor, unknown, or in a loop ends the walk without a redirect, its page answering 404.
 */
final readonly class WithdrawnProductRedirects implements RedirectProvider
{
    public const string TABLE = 'phil_commerce_catalog_product';

    /** The successors followed from one product, at most. */
    public const int MAX_HOPS = 10;

    private const string SKU = '{sku}';

    /**
     * @param string $productPath the path of a product's page, `{sku}` standing for its SKU: `/products/{sku}`
     */
    public function __construct(
        private Connection $connection,
        private string $productPath,
    ) {
        if (!str_starts_with($productPath, '/') || !str_contains($productPath, self::SKU)) {
            throw new InvalidArgumentException(\sprintf('The path of a product\'s page starts with "/" and names %s; "%s" does not.', self::SKU, $productPath));
        }
    }

    /**
     * @return list<RedirectRule>
     */
    #[Override]
    public function redirects(): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('p.sku', 'p.successor')
            ->from(self::TABLE, 'p')
            ->where('p.active = :active')
            ->setParameter('active', false, ParameterType::BOOLEAN)
            ->executeQuery()
            ->fetchAllAssociative();

        $withdrawn = [];

        foreach ($rows as $row) {
            $withdrawn[$this->text($row['sku'])] = \is_string($row['successor']) ? Successor::fromString($row['successor']) : null;
        }

        $sold = $this->sold($withdrawn);
        $rules = [];

        // Read from the rows rather than the keys of the map, which PHP turns into integers for a SKU of digits.
        foreach ($rows as $row) {
            $sku = $this->text($row['sku']);
            $successor = $withdrawn[$sku];
            $rule = $successor instanceof Successor ? $this->rule($sku, $successor, $withdrawn, $sold) : null;

            if ($rule instanceof RedirectRule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /**
     * The products still sold among the successors named.
     *
     * @param array<string, ?Successor> $withdrawn
     *
     * @return list<string>
     */
    private function sold(array $withdrawn): array
    {
        $named = [];

        foreach ($withdrawn as $successor) {
            if (null !== $successor?->product && !\array_key_exists($successor->product, $withdrawn)) {
                $named[] = $successor->product;
            }
        }

        if ([] === $named) {
            return [];
        }

        $rows = $this->connection->createQueryBuilder()
            ->select('p.sku')
            ->from(self::TABLE, 'p')
            ->where('p.active = :active')
            ->andWhere('p.sku IN (:skus)')
            ->setParameter('active', true, ParameterType::BOOLEAN)
            ->setParameter('skus', $named, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchFirstColumn();
        $sold = [];

        foreach ($rows as $sku) {
            $sold[] = $this->text($sku);
        }

        return $sold;
    }

    /**
     * @param array<string, ?Successor> $withdrawn
     * @param list<string>              $sold
     */
    private function rule(string $sku, Successor $successor, array $withdrawn, array $sold): ?RedirectRule
    {
        // A loop never ends on a product sold: the walk gives up on it at MAX_HOPS, as on a chain too long.
        for ($hop = 0; null !== $successor->product && \array_key_exists($successor->product, $withdrawn); ++$hop) {
            $next = $withdrawn[$successor->product];

            if (!$next instanceof Successor || $hop >= self::MAX_HOPS) {
                return null;
            }

            $successor = $next;
        }

        if (null !== $successor->product && !\in_array($successor->product, $sold, true)) {
            return null;
        }

        try {
            $source = SourcePattern::exact($this->pathOf($sku));

            return match (true) {
                $successor->isGone() => new RedirectRule($source, Target::none(), RedirectStatus::Gone),
                null !== $successor->product => new RedirectRule($source, Target::url($this->pathOf($successor->product))),
                default => new RedirectRule($source, Target::url((string) $successor->path)),
            };
        } catch (InvalidRedirect) {
            return null;
        }
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private function pathOf(string $sku): string
    {
        return str_replace(self::SKU, rawurlencode($sku), $this->productPath);
    }
}
