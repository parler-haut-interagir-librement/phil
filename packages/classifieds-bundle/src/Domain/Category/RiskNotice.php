<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Category;

use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;
use Phil\ClassifiedsBundle\Domain\HttpsAddress;

/**
 * The warning of a category whose products are often recalled or banned — toys, helmets, articles for children —, with
 * the address of the official list, by language. The bundle never compares an ad with that list: a free title would give
 * too many errors.
 */
final readonly class RiskNotice
{
    /** The language of an address for whoever has none of their own. */
    public const string ANY_LANGUAGE = 'default';

    /**
     * @param non-empty-array<string, string> $links
     */
    private function __construct(
        public array $links,
        public ?string $text,
    ) {
    }

    /**
     * @param array<array-key, string> $links the `https` address of the official list, by language, or under `default`
     * @param string|null              $text  a message of the application's own catalogue, or plain text; the bundle's
     *                                        sentence when null
     *
     * @throws InvalidCategory
     */
    public static function of(array $links, ?string $text = null): self
    {
        $checked = [];

        foreach ($links as $language => $link) {
            $checked[strtolower(str_replace('_', '-', (string) $language))] = self::address($link);
        }

        if ([] === $checked) {
            throw InvalidCategory::because('A risk notice links to at least one official list.');
        }

        return new self($checked, $text);
    }

    /**
     * The list in the language of the locale — `fr` for `fr_CA` when it has none of its own —, else the default one,
     * else the first.
     */
    public function link(string $locale): string
    {
        $locale = strtolower(str_replace('_', '-', $locale));

        return $this->links[$locale]
            ?? $this->links[explode('-', $locale)[0]]
            ?? $this->links[self::ANY_LANGUAGE]
            ?? array_first($this->links);
    }

    private static function address(string $link): string
    {
        return HttpsAddress::of($link)
            ?? throw InvalidCategory::because(\sprintf('The official list of a risk notice is at an "https" address; "%s" is not one.', $link));
    }
}
