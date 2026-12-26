<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Infrastructure\Http;

use Phil\MenuBuilderUi\Domain\ValueObject\EntryPlace;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;

/**
 * @internal what the last button did, said to everyone, and where the focus goes back
 */
final readonly class EditorStatus
{
    /**
     * @param array<string, string> $parameters
     * @param string|null           $focus      `up:<key>` for a button, `label:<key>` for the field, `list` for the entries
     */
    public function __construct(
        public string $translationKey,
        public array $parameters = [],
        public ?string $focus = null,
    ) {
    }

    /**
     * Where an entry is after a move, or that it could not go further.
     *
     * @param list<string> $locales
     */
    public static function moved(MenuOutline $before, MenuOutline $after, string $key, string $button, ?string $locale, array $locales): ?self
    {
        $entry = $after->find($key);
        $place = $after->place($key);

        if (!$entry instanceof OutlineEntry || !$place instanceof EntryPlace) {
            return null;
        }

        $parameters = ['%label%' => $entry->label($locale, $locales)];

        if ($before === $after) {
            return new self('status.stuck_'.$button, $parameters, $button.':'.$key);
        }

        $parameters += ['%position%' => (string) $place->position, '%count%' => (string) $place->count, '%level%' => (string) $place->level];

        return $place->parent instanceof OutlineEntry
            ? new self('status.moved_under', [...$parameters, '%parent%' => $place->parent->label($locale, $locales)], $button.':'.$key)
            : new self('status.moved', $parameters, $button.':'.$key);
    }
}
