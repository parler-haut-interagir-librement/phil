<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\ValueObject;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;

/**
 * Which glossary, in which language: a site keeps one glossary per locale, and may keep several, as `default` and
 * `rules`. The glossary key is a lowercase ASCII letter or digit, then up to 63 lowercase letters, digits, "-" or "_";
 * the locale is a language tag such as `fr` or `fr_CA`, compared as written.
 */
final readonly class GlossaryScope
{
    public const int GLOSSARY_LENGTH = 64;

    public const int LOCALE_LENGTH = 16;

    private function __construct(
        public string $glossary,
        public string $locale,
    ) {
    }

    public static function of(string $glossary, string $locale): self
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $glossary)) {
            throw InvalidTerm::because(\sprintf('A glossary key is 1 to %d lowercase ASCII letters, digits, "-" or "_", starting with a letter or a digit; "%s" is not.', self::GLOSSARY_LENGTH, mb_substr($glossary, 0, 40)));
        }

        if (1 !== preg_match('/^[a-zA-Z]{2,3}(?:[_-][a-zA-Z0-9]{1,8}){0,3}$/D', $locale) || \strlen($locale) > self::LOCALE_LENGTH) {
            throw InvalidTerm::because(\sprintf('A locale is a language tag of up to %d characters, as "fr" or "fr_CA"; "%s" is not.', self::LOCALE_LENGTH, mb_substr($locale, 0, 40)));
        }

        return new self($glossary, $locale);
    }

    /**
     * A key for caches and memories, the same for the same scope only.
     */
    public function key(): string
    {
        return $this->glossary.'.'.$this->locale;
    }
}
