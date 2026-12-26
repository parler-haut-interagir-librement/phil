<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

/**
 * What is wrong in an entry, and in which of its fields: `label` or `destination`.
 */
final readonly class EntryProblem
{
    /**
     * @param string $entry          the key of the entry
     * @param string $translationKey in the domain `phil_menu_builder_ui`
     */
    public function __construct(
        public string $entry,
        public string $field,
        public string $translationKey,
    ) {
    }
}
