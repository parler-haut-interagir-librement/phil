<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Routing;

use Phil\InboundMailBundle\Domain\Address;
use Phil\InboundMailBundle\Domain\Exception\InvalidRoute;

/**
 * The declared routes, tried in their order: the first route that takes one of the recipients wins.
 */
final readonly class Router
{
    /**
     * @param list<Route> $routes
     *
     * @throws InvalidRoute when two routes share a name
     */
    public function __construct(
        private array $routes = [],
    ) {
        $names = [];

        foreach ($routes as $route) {
            if (isset($names[$route->name])) {
                throw InvalidRoute::because(\sprintf('Two routes are named "%s".', $route->name));
            }

            $names[$route->name] = $route;
        }
    }

    /**
     * @param list<string> $recipients the recipients of the message, in their order
     */
    public function match(array $recipients): ?RouteMatch
    {
        $normalized = array_filter(array_map(Address::normalize(...), $recipients), is_string(...));

        foreach ($this->routes as $route) {
            foreach ($normalized as $recipient) {
                $match = $route->match($recipient);

                if (null !== $match) {
                    return $match;
                }
            }
        }

        return null;
    }

    /**
     * @return list<Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }
}
