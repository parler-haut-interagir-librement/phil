<?php

declare(strict_types=1);

namespace Phil\Rector;

/**
 * An empty interface a package replaced with an attribute.
 */
final readonly class MarkerInterface
{
    /**
     * @param string       $interface the interface, gone from the package
     * @param string       $attribute the attribute, whose arguments are all optional
     * @param list<string> $unless    the attributes that leave the class as it is, on the class or on a method: a person
     *                                decides what their options become
     */
    public function __construct(
        public string $interface,
        public string $attribute,
        public array $unless = [],
    ) {
    }
}
