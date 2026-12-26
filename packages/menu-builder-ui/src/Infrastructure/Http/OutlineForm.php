<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Infrastructure\Http;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Domain\ValueObject\PlainText;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal the whole menu as a browser sent it, and the button pressed: `up:<key>`, `save`…
 */
final readonly class OutlineForm
{
    /** The last field of the form: without it, PHP dropped the end of the menu. */
    public const string LAST_FIELD = 'complete';

    /** The fields beside those of the entries, rounded up. */
    private const int OTHER_FIELDS = 10;

    private const int MAX_SEARCH = 100;

    /** One more still fits in the column. */
    private const int MAX_REVISION = 2_147_483_646;

    private function __construct(
        public MenuOutline $outline,
        public int $revision,
        public string $action,
        public string $target,
        public string $search,
        public ?string $newDestination,
        public string $newLabel,
    ) {
    }

    /**
     * @param list<string> $locales
     *
     * @throws InvalidOutline when the end of the menu is missing, or it has too many entries
     */
    public static function submitted(Request $request, int $maxLevels, array $locales): self
    {
        $fields = $request->request;

        if ('1' !== $fields->getString(self::LAST_FIELD)) {
            throw InvalidOutline::because('The end of the form is missing: it has more fields than max_input_vars.', 'error.truncated');
        }

        $entries = [];

        foreach ($fields->all('entries') as $key => $row) {
            $entries[] = self::entry((string) $key, $row, $locales);
        }

        $action = explode(':', $fields->getString('action'), 2);

        return new self(
            MenuOutline::arranged($entries, $maxLevels),
            self::revision($request),
            $action[0],
            $action[1] ?? '',
            self::text($fields->getString('search'), self::MAX_SEARCH),
            self::destination($fields->getString('new_destination')),
            self::text($fields->getString('new_label'), OutlineEntry::MAX_LABEL),
        );
    }

    /**
     * The revision the page was opened at. A forged one meets a conflict, not an error of the database.
     */
    public static function revision(Request $request): int
    {
        return max(0, min($request->request->getInt('revision'), self::MAX_REVISION));
    }

    /**
     * Whether PHP would drop fields of a menu this long, one entry more included.
     */
    public static function isTooLong(MenuOutline $outline, int $locales): bool
    {
        return (\count($outline->entries) + 1) * (2 + $locales) + self::OTHER_FIELDS > (int) \ini_get('max_input_vars');
    }

    /**
     * @param list<string> $locales
     */
    private static function entry(string $key, mixed $row, array $locales): OutlineEntry
    {
        $row = \is_array($row) ? $row : [];
        $texts = \is_array($row['label'] ?? null) ? $row['label'] : [];
        $labels = [];

        foreach ($locales as $locale) {
            $labels[$locale] = self::text($texts[$locale] ?? '', OutlineEntry::MAX_LABEL);
        }

        $depth = \is_string($row['depth'] ?? null) ? max(0, min((int) $row['depth'], MenuOutline::MAX_LEVELS - 1)) : 0;

        return OutlineEntry::of($key, $labels, self::destination($row['destination'] ?? ''), $depth);
    }

    private static function text(mixed $value, int $length): string
    {
        return \is_string($value) ? mb_substr(PlainText::of($value), 0, $length, 'UTF-8') : '';
    }

    private static function destination(mixed $value): ?string
    {
        return \is_string($value) && Destination::isId($value) ? $value : null;
    }
}
