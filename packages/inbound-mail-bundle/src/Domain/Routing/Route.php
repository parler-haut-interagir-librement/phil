<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Routing;

use Phil\InboundMailBundle\Domain\Address;
use Phil\InboundMailBundle\Domain\Exception\InvalidRoute;

/**
 * A declared route: the messages sent to an address go to a handler.
 *
 * The address is `local@domain`, which also takes every sub-address of the local part (`local+anything@domain`), or
 *
 * `*@domain`, which takes every address of the domain. Addresses are compared in lowercase.
 */
final readonly class Route
{
    public const string SEPARATOR = '+';

    public const string ANY = '*';

    public string $local;

    public string $domain;

    /**
     * @throws InvalidRoute when the name, the address or the handler cannot be used
     */
    public function __construct(
        public string $name,
        string $address,
        public string $handler,
    ) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.-]{0,63}$/D', $name)) {
            throw InvalidRoute::because('A route name is 1 to 64 lowercase letters, digits, dots, hyphens or underscores.');
        }

        if ('' === trim($handler)) {
            throw InvalidRoute::because(\sprintf('The route "%s" names its handler.', $name));
        }

        $normalized = Address::normalize($address);

        if (null === $normalized || str_contains(Address::local($normalized), self::SEPARATOR)) {
            throw InvalidRoute::because(\sprintf('The route "%s" takes an address "local@domain" without sub-address, or "*@domain".', $name));
        }

        $this->local = Address::local($normalized);
        $this->domain = Address::domain($normalized);
    }

    /**
     * The match of a recipient already normalized, or null when the route does not take it.
     */
    public function match(string $recipient): ?RouteMatch
    {
        if (Address::domain($recipient) !== $this->domain) {
            return null;
        }

        $parts = explode(self::SEPARATOR, Address::local($recipient), 2);

        if (self::ANY !== $this->local && $parts[0] !== $this->local) {
            return null;
        }

        $subaddress = $parts[1] ?? '';

        return new RouteMatch($this, $recipient, '' === $subaddress ? null : $subaddress);
    }
}
