<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Exception\InvalidLayout;

/**
 * Placements kept together to be imported into tabs, each import under its own prefix: an address placed once for
 * billing and once for shipping.
 */
final readonly class FieldSet
{
    /**
     * @param list<Placement> $placements
     */
    public function __construct(public string $name, public array $placements)
    {
        Names::check($name, 'field set');

        if ([] === $placements) {
            throw InvalidLayout::because(\sprintf('The field set "%s" places at least one field.', $name));
        }
    }

    /**
     * The placements of the set under a prefix: their handles, and the names their conditions read that are handles
     * of the set, start with it.
     *
     * @return list<Placement>
     */
    public function import(string $prefix): array
    {
        if (1 !== preg_match(Names::PREFIX, $prefix)) {
            throw InvalidLayout::because(\sprintf('The field set "%s" is imported under a prefix of a letter or "_", then up to 31 letters, digits or "_"; "%s" is not.', $this->name, mb_substr($prefix, 0, 80)));
        }

        $handles = [];

        foreach ($this->placements as $placement) {
            $handles[$placement->handle] = true;
        }

        return array_map(static fn (Placement $placement): Placement => $placement->prefixed($prefix, $handles), $this->placements);
    }
}
