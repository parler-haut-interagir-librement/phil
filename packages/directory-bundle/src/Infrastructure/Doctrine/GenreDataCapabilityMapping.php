<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Doctrine;

use Override;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\CapabilityMapping;
use Phil\DirectoryBundle\Domain\Capability\GenreDataCapable;

/**
 * The columns of `GenreDataCapable`, in JSON.
 */
final class GenreDataCapabilityMapping extends CapabilityMapping
{
    #[Override]
    public function capability(): string
    {
        return GenreDataCapable::class;
    }

    #[Override]
    protected function fields(): array
    {
        return [
            ['fieldName' => 'fields', 'type' => 'json', 'columnName' => 'fields', 'nullable' => true],
            ['fieldName' => 'categories', 'type' => 'json', 'columnName' => 'categories', 'nullable' => true],
            ['fieldName' => 'openingHours', 'type' => 'json', 'columnName' => 'opening_hours', 'nullable' => true],
            ['fieldName' => 'contacts', 'type' => 'json', 'columnName' => 'contacts', 'nullable' => true],
            ['fieldName' => 'prices', 'type' => 'json', 'columnName' => 'prices', 'nullable' => true],
        ];
    }
}
