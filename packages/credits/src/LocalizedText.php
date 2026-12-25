<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\LanguageTag;
use Phil\Credits\Internal\Text;

/**
 * A text in one language or more, by language: `['en' => 'Playtester', 'fr' => 'Tests de jeu']`. A locale written
 * `fr_CA` is read as `fr-CA`.
 */
final readonly class LocalizedText
{
    public const int MAX_LENGTH = 500;

    public const int MAX_LANGUAGES = 50;

    /**
     * @param non-empty-array<string, string> $texts by language tag, in the order of the tags
     */
    private function __construct(
        public array $texts,
    ) {
    }

    /**
     * @param array<array-key, string> $texts by language; each a line of 500 characters at most
     *
     * @throws InvalidCredits when there is no text, a language is not a tag or comes twice, or a text breaks its rule
     */
    public static function of(array $texts): self
    {
        $checked = [];

        foreach ($texts as $language => $text) {
            $tag = LanguageTag::normalize((string) $language) ?? throw InvalidCredits::because('a text is not under a language tag such as "en" or "fr-CA"');

            if (isset($checked[$tag])) {
                throw InvalidCredits::because(\sprintf('there are two texts in "%s"', $tag));
            }

            $checked[$tag] = Text::line($text, \sprintf('text in "%s"', $tag), self::MAX_LENGTH);
        }

        if ([] === $checked || \count($checked) > self::MAX_LANGUAGES) {
            throw InvalidCredits::because(\sprintf('a text is not in 1 to %d languages', self::MAX_LANGUAGES));
        }

        // A JSON column of PostgreSQL or MySQL orders the languages its own way: one order, whatever it did.
        ksort($checked);

        return new self($checked);
    }

    /**
     * Whether both hold the same texts, in any order they were given.
     */
    public function equals(self $other): bool
    {
        return $this->texts === $other->texts;
    }

    public function in(string $language): string
    {
        return $this->texts[$this->languageFor($language)] ?? '';
    }

    /**
     * The language `in()` answers with: the one asked, else a shorter form of it, else another region of the same
     * language, else English, else the first in the order of the tags.
     */
    public function languageFor(string $language): string
    {
        $asked = LanguageTag::normalize($language) ?? 'en';
        $otherRegion = explode('-', $asked)[0].'-';

        // The tags are in order, so a longer form comes after the shorter ones.
        return array_find_key(array_reverse($this->texts), static fn (string $text, string $tag): bool => str_starts_with($asked.'-', $tag.'-'))
            ?? array_find_key($this->texts, static fn (string $text, string $tag): bool => str_starts_with($tag, $otherRegion))
            ?? (isset($this->texts['en']) ? 'en' : array_key_first($this->texts));
    }
}
