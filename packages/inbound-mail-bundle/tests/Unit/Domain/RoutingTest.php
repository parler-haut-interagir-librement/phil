<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Exception\InvalidRoute;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\RouteMatch;
use Phil\InboundMailBundle\Domain\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Route::class)]
#[CoversClass(RouteMatch::class)]
#[CoversClass(Router::class)]
#[CoversClass(InvalidRoute::class)]
final class RoutingTest extends TestCase
{
    public function testARouteTakesItsAddressAndItsSubAddresses(): void
    {
        $route = new Route('support', ' Support@Example.COM ', 'app.support');

        self::assertSame('support', $route->local);
        self::assertSame('example.com', $route->domain);
        self::assertEquals(new RouteMatch($route, 'support@example.com'), $route->match('support@example.com'));
        self::assertEquals(new RouteMatch($route, 'support+t-42@example.com', 't-42'), $route->match('support+t-42@example.com'));
        self::assertEquals(new RouteMatch($route, 'support+@example.com'), $route->match('support+@example.com'), 'an empty sub-address is none');
        self::assertEquals(new RouteMatch($route, 'support+a+b@example.com', 'a+b'), $route->match('support+a+b@example.com'));
        self::assertNull($route->match('supports@example.com'));
        self::assertNull($route->match('support@example.org'));
        self::assertNull($route->match('support@mail.example.com'));
    }

    public function testACatchAll(): void
    {
        $route = new Route('all', '*@example.com', 'app.all');

        self::assertSame('*', $route->local);
        self::assertEquals(new RouteMatch($route, 'anyone+x@example.com', 'x'), $route->match('anyone+x@example.com'));
        self::assertNull($route->match('anyone@example.org'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidRoutes(): iterable
    {
        yield 'name with capitals' => ['Support', 'support@example.com', 'h', 'A route name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores.'];
        yield 'name starting with a dot' => ['.support', 'support@example.com', 'h', 'A route name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores.'];
        yield 'name ending with a line break' => ["support\n", 'support@example.com', 'h', 'A route name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores.'];
        yield 'name of 65' => [str_repeat('a', 65), 'support@example.com', 'h', 'A route name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores.'];
        yield 'empty handler' => ['support', 'support@example.com', ' ', 'The route "support" names its handler.'];
        yield 'not an address' => ['support', 'support', 'h', 'The route "support" takes an address "local@domain" without sub-address, or "*@domain".'];
        yield 'with a sub-address' => ['support', 'support+x@example.com', 'h', 'The route "support" takes an address "local@domain" without sub-address, or "*@domain".'];
        yield 'catch-all without domain' => ['support', '*@', 'h', 'The route "support" takes an address "local@domain" without sub-address, or "*@domain".'];
    }

    #[DataProvider('invalidRoutes')]
    public function testInvalidRoutes(string $name, string $address, string $handler, string $message): void
    {
        $this->expectExceptionObject(InvalidRoute::because($message));

        new Route($name, $address, $handler);
    }

    public function testTheLongestName(): void
    {
        self::assertSame('a'.str_repeat('-', 63), new Route('a'.str_repeat('-', 63), 'a@example.com', 'h')->name);
        self::assertSame('a_b.c', new Route('a_b.c', 'a@example.com', 'h')->name);
    }

    public function testTheFirstRouteThatTakesARecipientWins(): void
    {
        $support = new Route('support', 'support@example.com', 'h1');
        $all = new Route('all', '*@example.com', 'h2');
        $router = new Router([$support, $all]);

        self::assertSame([$support, $all], $router->routes());
        self::assertSame($support, $router->match(['someone@example.com', 'Support+1@example.com'])?->route, 'the route order, not the recipient order');
        self::assertSame('support+1@example.com', $router->match(['nobody', 'Support+1@example.com'])?->recipient);
        self::assertSame($all, $router->match(['someone@example.com'])?->route);
        self::assertNull($router->match(['someone@example.org', 'not an address']));
        self::assertNull(new Router()->match(['support@example.com']));
    }

    public function testRouteNamesAreUnique(): void
    {
        $this->expectExceptionObject(InvalidRoute::because('Two routes are named "a".'));

        new Router([new Route('a', 'a@example.com', 'h'), new Route('b', 'b@example.com', 'h'), new Route('a', 'c@example.com', 'h')]);
    }
}
