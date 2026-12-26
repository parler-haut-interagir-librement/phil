<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Random\Randomizer;

/**
 * An entry of an edited menu: its label in each language and the destination it leads to, by its identifier — never an
 * address. Without a destination, it is the title of the entries under it.
 *
 * A label may be missing here: `MenuEditor` asks for the one of the first language when the menu is saved.
 */
final readonly class OutlineEntry
{
    public const int MAX_LABEL = 200;

    public const int MAX_LOCALES = 40;

    /** A key `phil/menu-bundle` accepts. */
    private const string KEY = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D';

    /**
     * @param int                   $depth  0 at the top
     * @param array<string, string> $labels by locale, none empty
     */
    private function __construct(
        public string $key,
        public int $depth,
        public array $labels,
        public ?string $destination,
    ) {
    }

    /**
     * @param array<string, string> $labels by locale; an empty one is left out
     */
    public static function of(string $key, array $labels = [], ?string $destination = null, int $depth = 0): self
    {
        if (!self::isKey($key)) {
            throw InvalidOutline::because('The key of an entry is up to 100 letters, digits, "_", "-" and ".".');
        }

        if ($depth < 0 || $depth >= MenuOutline::MAX_LEVELS) {
            throw InvalidOutline::because(\sprintf('The entry "%s" is at depth %d: a menu has up to %d levels.', $key, $depth, MenuOutline::MAX_LEVELS));
        }

        if (null !== $destination && !Destination::isId($destination)) {
            throw InvalidOutline::because(\sprintf('The destination of the entry "%s" is not an identifier.', $key));
        }

        return new self($key, $depth, self::labels($key, $labels), $destination);
    }

    /**
     * A key no other entry has.
     */
    public static function newKey(): string
    {
        return 'e'.new Randomizer()->getBytesFromString('abcdefghijklmnopqrstuvwxyz0123456789', 15);
    }

    public static function isKey(string $key): bool
    {
        return 1 === preg_match(self::KEY, $key);
    }

    public function atDepth(int $depth): self
    {
        return self::of($this->key, $this->labels, $this->destination, $depth);
    }

    /**
     * The label in a language: its own, the one of the same language elsewhere — `fr` for `fr_CA` —, then the first of
     * the fallbacks that has one, then any; empty when there is none.
     *
     * @param list<string> $fallbacks
     */
    public function label(?string $locale, array $fallbacks = []): string
    {
        foreach ([$locale, ...$fallbacks] as $wanted) {
            if (null === $wanted) {
                continue;
            }

            $label = $this->labels[$wanted] ?? $this->sameLanguage($wanted);

            if (null !== $label) {
                return $label;
            }
        }

        return array_first($this->labels) ?? '';
    }

    private function sameLanguage(string $locale): ?string
    {
        $labels = [];

        foreach ($this->labels as $candidate => $label) {
            $labels[$this->normalized($candidate)] = $label;
        }

        $wanted = $this->normalized($locale);
        $language = explode('_', $wanted)[0];

        return $labels[$wanted] ?? $labels[$language] ?? array_find($labels, static fn (string $label, string $candidate): bool => explode('_', $candidate)[0] === $language);
    }

    private function normalized(string $locale): string
    {
        return strtolower(strtr($locale, '-', '_'));
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private static function labels(string $key, array $labels): array
    {
        $kept = [];

        foreach ($labels as $locale => $label) {
            if (1 !== preg_match('/^[A-Za-z]{2,8}(?:[_-][A-Za-z0-9]{1,8}){0,4}$/D', $locale)) {
                throw InvalidOutline::because(\sprintf('A label of the entry "%s" is in no language.', $key));
            }

            $clean = PlainText::of($label);

            if (mb_strlen($clean, 'UTF-8') > self::MAX_LABEL) {
                throw InvalidOutline::because(\sprintf('A label of the entry "%s" is longer than %d characters.', $key, self::MAX_LABEL));
            }

            if ('' !== $clean) {
                $kept[$locale] = $clean;
            }
        }

        if (\count($kept) > self::MAX_LOCALES) {
            throw InvalidOutline::because(\sprintf('The entry "%s" has labels in more than %d languages.', $key, self::MAX_LOCALES));
        }

        return $kept;
    }
}
