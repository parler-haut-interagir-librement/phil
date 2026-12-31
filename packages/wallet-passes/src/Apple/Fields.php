<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use Phil\WalletPasses\Exception\PassRefused;

/**
 * The fields of a pass by the place Wallet shows them. The header stays visible when the passes are stacked; the back is
 * read on request. Wallet shows as many as fit, and leaves the last ones out.
 */
final readonly class Fields
{
    /**
     * @param list<Field> $header
     * @param list<Field> $primary
     * @param list<Field> $secondary
     * @param list<Field> $auxiliary
     * @param list<Field> $back
     */
    public function __construct(
        public array $header = [],
        public array $primary = [],
        public array $secondary = [],
        public array $auxiliary = [],
        public array $back = [],
    ) {
        $keys = array_map(static fn (Field $field): string => $field->key, [...$header, ...$primary, ...$secondary, ...$auxiliary, ...$back]);

        if ($keys !== array_unique($keys)) {
            throw PassRefused::because('Each field of a pass has its own key.');
        }
    }
}
