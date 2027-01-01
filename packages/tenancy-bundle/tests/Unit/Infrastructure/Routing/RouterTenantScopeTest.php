<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Routing;

use ArrayObject;
use Phil\TenancyBundle\Application\Contract\TenantHosts;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Http\ConfiguredHostTenants;
use Phil\TenancyBundle\Infrastructure\Routing\RouterTenantScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouterTenantScope::class)]
#[CoversClass(TenantContext::class)]
final class RouterTenantScopeTest extends TestCase
{
    private const string DEFAULT = 'https://platform.example:8443/cart';

    private const string ROSE = 'https://rose.example:8443/cart';

    private UrlGenerator $router;

    private RouterTenantScope $scope;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        $routes = new RouteCollection();
        $routes->add('cart', new Route('/cart'));

        $this->router = new UrlGenerator($routes, new RequestContext(host: 'platform.example', scheme: 'https', httpsPort: 8443));
        $this->scope = $this->scope(['router' => fn (): UrlGenerator => $this->router, TenantHosts::class => static fn (): TenantHosts => new ConfiguredHostTenants(['rose.example' => 'rose', 'tavern.example' => 'tavern'])]);
        $this->tenants = new TenantContext([], $this->scope);
    }

    public function testALinkMadeWithinATenantNamesItsHostAndKeepsTheSchemeAndThePort(): void
    {
        self::assertSame(self::ROSE, $this->within('rose', $this->link(...)));
        self::assertSame(self::DEFAULT, $this->link());
        self::assertSame('https://tavern.example:8443/cart', $this->within('tavern', $this->link(...)));
        self::assertSame(self::DEFAULT, $this->link());
    }

    public function testATenantWithoutAHostGetsTheHostFromBeforeTheTenantAroundIt(): void
    {
        $links = $this->within('rose', fn (): array => [$this->link(), $this->within('meadow', $this->link(...)), $this->link(), $this->within('tavern', $this->link(...)), $this->within('meadow', $this->link(...)), $this->link()]);

        self::assertSame([self::ROSE, self::DEFAULT, self::ROSE, 'https://tavern.example:8443/cart', self::DEFAULT, self::ROSE], $links);
        self::assertSame(self::DEFAULT, $this->link());
    }

    public function testTheHostBeforeIsReadAgainForEachWork(): void
    {
        $this->within('rose', $this->link(...));
        $this->router->getContext()->setHost('other.example');

        self::assertSame('https://other.example:8443/cart', $this->within('meadow', $this->link(...)));
    }

    public function testWhatTheWorkChangedInTheContextIsRestoredEvenWhenItFails(): void
    {
        try {
            $this->within('rose', function (): never {
                $this->router->getContext()->setParameter('_locale', 'fr')->setHost('elsewhere.example');

                throw new RuntimeException('The work failed.');
            });
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The work failed.', $runtimeException->getMessage());
        }

        self::assertSame(self::DEFAULT, $this->link());
        self::assertFalse($this->router->getContext()->hasParameter('_locale'));
    }

    public function testWorkThatReturnsNothingRunsOnce(): void
    {
        /** @var ArrayObject<int, string> $runs */
        $runs = new ArrayObject();

        self::assertNull($this->within('rose', function () use ($runs): null {
            $runs->append($this->link());

            return null;
        }));
        self::assertSame([self::ROSE], $runs->getArrayCopy());
    }

    public function testACommandOpensTheScopeUntilItCloses(): void
    {
        $this->scope->open(TenantId::fromString('rose'));
        self::assertSame(self::ROSE, $this->link());
        self::assertSame(self::DEFAULT, $this->within('meadow', $this->link(...)), 'A tenant without a host never gets the one of the command.');
        self::assertSame(self::ROSE, $this->link());

        $this->scope->open(TenantId::fromString('meadow'));
        self::assertSame(self::DEFAULT, $this->link());

        $this->scope->open(TenantId::fromString('rose'));
        $this->scope->close();
        self::assertSame(self::DEFAULT, $this->link());
        $this->router->getContext()->setHost('other.example');
        $this->scope->close();
        self::assertSame('https://other.example:8443/cart', $this->link(), 'A scope already closed restores nothing.');
    }

    public function testWithoutARouterOrHostsTheWorkRunsAsItIs(): void
    {
        $withoutHosts = $this->scope(['router' => fn (): UrlGenerator => $this->router]);
        $withoutRouter = $this->scope([TenantHosts::class => static fn (): TenantHosts => new ConfiguredHostTenants(['rose.example' => 'rose'])]);

        foreach ([$withoutHosts, $withoutRouter] as $scope) {
            self::assertSame(self::DEFAULT, $scope->run(TenantId::fromString('rose'), $this->link(...)));
            $scope->open(TenantId::fromString('rose'));
            self::assertSame(self::DEFAULT, $this->link());
            $scope->close();
            self::assertSame(self::DEFAULT, $this->link());
        }
    }

    /**
     * @param array<string, callable(): object> $services
     */
    private function scope(array $services): RouterTenantScope
    {
        return new RouterTenantScope(new ServiceLocator($services));
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function within(string $tenant, callable $work): mixed
    {
        return $this->tenants->within(TenantId::fromString($tenant), $work);
    }

    /**
     * @phpstan-impure
     */
    private function link(): string
    {
        return $this->router->generate('cart', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
