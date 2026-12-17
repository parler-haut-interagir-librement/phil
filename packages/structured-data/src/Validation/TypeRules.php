<?php

declare(strict_types=1);

namespace Phil\StructuredData\Validation;

/**
 * What a node of one type needs and should have. Each entry is a property, or a list of properties of which one is
 * enough — a place needs a name or an address. A type with a parent needs what its parent needs too: a `LocalBusiness`
 * is an `Organization`. A rule taken from Google's requirements for a rich result names the page that states them.
 */
final readonly class TypeRules
{
    /**
     * @param list<string|list<string>> $required
     * @param list<string|list<string>> $recommended
     * @param ?string                   $documentation the page that states these needs, given with each issue they raise
     */
    public function __construct(
        public string $type,
        public array $required = [],
        public array $recommended = [],
        public ?string $parent = null,
        public ?string $documentation = null,
    ) {
    }
}
