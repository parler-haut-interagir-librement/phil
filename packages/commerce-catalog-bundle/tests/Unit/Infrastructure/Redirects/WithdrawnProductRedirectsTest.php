<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Infrastructure\Redirects;

use Closure;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use InvalidArgumentException;
use Override;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;
use Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawalListener;
use Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawnProductRedirects;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\QueryLog;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\StoredDatabase;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\RedirectsBundle\Application\Contract\RedirectProvider;
use Phil\RedirectsBundle\Application\LocationBuilder;
use Phil\RedirectsBundle\Application\RedirectResolver;
use Phil\RedirectsBundle\Application\RedirectTableCache;
use Phil\RedirectsBundle\Application\Resolution;
use Phil\RedirectsBundle\Domain\Enum\RedirectStatus;
use Phil\RedirectsBundle\Domain\ValueObject\RedirectRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(WithdrawnProductRedirects::class)]
#[CoversClass(WithdrawalListener::class)]
final class WithdrawnProductRedirectsTest extends TestCase
{
    private EntityManager $entityManager;

    private WithdrawnProductRedirects $redirects;

    private QueryLog $queries;

    private int $reads = 0;

    private RedirectTableCache $table;

    #[Override]
    protected function setUp(): void
    {
        $this->queries = new QueryLog();
        $this->entityManager = StoredDatabase::entityManager($this->queries);
        $this->redirects = new WithdrawnProductRedirects($this->entityManager->getConnection(), '/shop/{sku}/page');
        $counted = new readonly class($this->redirects, $this->reads(...)) implements RedirectProvider {
            /**
             * @param Closure(): void $read
             */
            public function __construct(private RedirectProvider $provider, private Closure $read)
            {
            }

            public function redirects(): iterable
            {
                ($this->read)();

                return $this->provider->redirects();
            }
        };
        $this->table = new RedirectTableCache([$counted]);
        $listener = new WithdrawalListener($this->table);
        $this->entityManager->getEventManager()->addEventListener([Events::postPersist, Events::postUpdate, Events::postRemove], $listener);
    }

    public function testAWithdrawnProductSendsToItsSuccessorOrIsGone(): void
    {
        $this->store('NEW');
        $this->store('OLD', Successor::product('NEW'));
        $this->store('RETIRED', Successor::gone());
        $this->store('MOVED', Successor::path('/categories/dice'));
        $this->store('PAUSED', null);
        $this->store('SOLD');
        $this->store('2024', Successor::product('2025'));
        $this->store('2025');

        self::assertSame(['/shop/NEW/page', 301], $this->resolve('OLD'));
        self::assertSame(['/shop/2025/page', 301], $this->resolve('2024'));
        self::assertSame([null, 410], $this->resolve('RETIRED'));
        self::assertSame(['/categories/dice', 301], $this->resolve('MOVED'));
        self::assertNull($this->resolution('PAUSED'));
        self::assertNull($this->resolution('SOLD'));
        self::assertNull($this->resolution('NEW'));
        self::assertCount(4, $this->redirects->redirects());
    }

    public function testNoProductNamedAsSuccessorAsksNothingMore(): void
    {
        $this->store('RETIRED', Successor::gone());
        $this->store('MOVED', Successor::path('/categories/dice'));
        $this->queries->clear();

        self::assertCount(2, $this->redirects->redirects());
        self::assertSame(1, $this->queries->touching(WithdrawnProductRedirects::TABLE));
    }

    public function testASuccessorWithdrawnInTurnIsFollowedToItsOwn(): void
    {
        $this->store('D');
        $this->store('C', Successor::product('D'));
        $this->store('B', Successor::product('C'));
        $this->store('A', Successor::product('B'));
        $this->store('X', Successor::product('Y'));
        $this->store('Y', Successor::gone());

        self::assertSame(['/shop/D/page', 301], $this->resolve('A'));
        self::assertSame(['/shop/D/page', 301], $this->resolve('B'));
        self::assertSame([null, 410], $this->resolve('X'));
    }

    public function testAWalkEndingNowhereRedirectsNothing(): void
    {
        $this->store('LOOP-A', Successor::product('LOOP-B'));
        $this->store('LOOP-B', Successor::product('LOOP-A'));
        $this->store('TO-PAUSED', Successor::product('PAUSED'));
        $this->store('PAUSED', null);
        $this->store('TO-NOWHERE', Successor::product('NOWHERE'));

        self::assertSame([], $this->redirects->redirects());
    }

    public function testTheWalkStopsAfterTenSuccessors(): void
    {
        $this->store('S-12');

        for ($step = 11; $step >= 0; --$step) {
            $this->store('S-'.$step, Successor::product('S-'.($step + 1)));
        }

        self::assertNull($this->resolution('S-0'));
        self::assertSame(['/shop/S-12/page', 301], $this->resolve('S-1'));
    }

    public function testASuccessorNoLongerReadableOrNoLongerARedirectIsLeftOut(): void
    {
        $this->store('NEW');
        $this->store('OLD', Successor::product('NEW'));
        $this->store('ODD', Successor::gone());
        $this->store('PLACEHOLDER', Successor::path('/dice/$1'));
        $this->entityManager->getConnection()->executeStatement("UPDATE phil_commerce_catalog_product SET successor = 'elsewhere' WHERE sku = 'ODD'");

        self::assertSame(['/shop/NEW/page'], array_map(static fn (RedirectRule $rule): ?string => $rule->target->url, $this->redirects->redirects()));
    }

    public function testTheTableIsReadAgainOnlyWhenAWithdrawalChanges(): void
    {
        $this->store('NEW');
        $this->store('OLD');
        $resolver = $this->resolver();
        $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame(1, $this->reads);

        $old = $this->entityManager->find(Product::class, 'OLD');
        self::assertInstanceOf(Product::class, $old);
        $old->rename('Old dice');
        $this->entityManager->flush();
        $unchanged = $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertNull($unchanged);
        self::assertSame(1, $this->reads);

        $old->withdraw(Successor::product('NEW'));
        $this->entityManager->flush();
        $moved = $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame('/shop/NEW/page', $moved?->location);
        self::assertSame(2, $this->reads);

        $old->withdraw(Successor::gone());
        $this->entityManager->flush();
        $gone = $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame(RedirectStatus::Gone, $gone?->status());
        self::assertSame(3, $this->reads);

        $this->store('SOLD');
        $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame(3, $this->reads);

        $this->store('ALSO-GONE', Successor::gone());
        $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame(4, $this->reads);

        $sold = $this->entityManager->find(Product::class, 'SOLD');
        self::assertInstanceOf(Product::class, $sold);
        $this->entityManager->remove($sold);
        $this->entityManager->flush();

        $resolver->resolve('shop.example', '/shop/OLD/page');
        self::assertSame(5, $this->reads);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongPaths(): iterable
    {
        yield 'no SKU' => ['/shop/page'];
        yield 'no leading slash' => ['shop/{sku}'];
    }

    #[DataProvider('wrongPaths')]
    public function testAProductPathStartsWithASlashAndNamesTheSku(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The path of a product\'s page starts with "/" and names {sku}; "%s" does not.', $path));

        new WithdrawnProductRedirects($this->entityManager->getConnection(), $path);
    }

    private function reads(): void
    {
        ++$this->reads;
    }

    /**
     * A product still sold, or withdrawn when a successor, or `null`, is given.
     */
    private function store(string $sku, ?Successor $successor = null): void
    {
        $product = Product::create($sku, ProductKind::Physical, $sku, Money::of(1_000, Currency::of('CAD')), 'goods');

        if (\func_num_args() > 1) {
            $product->withdraw($successor);
        }

        $this->entityManager->persist($product);
        $this->entityManager->flush();
    }

    /**
     * @return array{?string, int}
     */
    private function resolve(string $sku): array
    {
        $resolution = $this->resolution($sku);
        self::assertInstanceOf(Resolution::class, $resolution);

        return [$resolution->location, $resolution->status()->value];
    }

    private function resolution(string $sku): ?Resolution
    {
        return $this->resolver()->resolve('shop.example', '/shop/'.$sku.'/page');
    }

    private function resolver(): RedirectResolver
    {
        return new RedirectResolver($this->table, new LocationBuilder());
    }
}
