<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Locale;
use Symfony\Component\Translation\LocaleFallbackProvider;

/**
 * A language tag as a browser, an OpenID Connect client or a configuration writes it: `fr`, `fr-CA`, `zh-Hant-TW`,
 * `es_419`. Variants and extensions are dropped: no served locale is that precise.
 *
 * The script is always known, completed from the likely subtags of CLDR when the tag leaves it out: `zh-TW` is
 * traditional Chinese, `zh` simplified, and neither stands for the other.
 */
final readonly class LanguageRange
{
    /** Longer than any registered tag without extensions. */
    private const int MAX_LENGTH = 64;

    private const string PATTERN = '/^(?<language>[a-z]{2,3})(?:[-_](?<script>[a-z]{4}))?(?:[-_](?<region>[a-z]{2}|\d{3}))?(?:[-_][a-z\d]{1,8})*$/iD';

    /** The codes ISO 639 replaced, which some systems still send. */
    private const array REPLACED = ['in' => 'id', 'iw' => 'he', 'ji' => 'yi', 'mo' => 'ro', 'tl' => 'fil'];

    /**
     * @param string      $language two or three letters
     * @param string      $value    the canonical form of what the tag says, `zh_TW`
     * @param string      $key      the same with its script, `zh_Hant_TW`: two tags with one key are one language
     * @param string|null $script   four letters, `null` for a language CLDR does not know
     * @param string|null $region   two letters, or three digits for an area such as Latin America
     */
    private function __construct(
        public string $language,
        public string $value,
        public string $key,
        public ?string $script,
        public ?string $region,
    ) {
    }

    /**
     * The range, or `null` for what cannot be one, `*` included.
     */
    public static function tryFromString(string $tag): ?self
    {
        if (\strlen($tag) > self::MAX_LENGTH || 1 !== preg_match(self::PATTERN, $tag, $parts, \PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        $language = strtolower($parts['language']);
        $language = self::REPLACED[$language] ?? $language;

        $script = null === $parts['script'] ? null : ucfirst(strtolower($parts['script']));
        $region = null === $parts['region'] ? null : strtoupper($parts['region']);
        $value = self::join($language, $script, $region);
        $script = self::likelyScript($value);

        return new self($language, $value, self::join($language, $script, $region), $script, $region);
    }

    /**
     * The broader ranges that stand for this one, the closest first, as the parent locales of CLDR give them:
     * `pt_AO` is closer to `pt_PT` than to `pt`, `es_MX` to `es_419` than to `es`. A parent in another script is left out:
     * cutting the region off `zh_TW` gives `zh`, which is simplified.
     *
     * @return list<self>
     */
    public function parents(): array
    {
        $provider = new LocaleFallbackProvider();
        $parents = [];

        foreach ([$this->value, $this->key] as $locale) {
            foreach ($provider->computeFallbackLocales($locale) as $parent) {
                $range = self::tryFromString($parent);

                if ($range instanceof self && $range->script === $this->script && $range->key !== $this->key) {
                    $parents[$range->key] = $range;
                }
            }
        }

        return array_values($parents);
    }

    /**
     * Whether the other range is this language in some region: `fr` covers `fr_CA`, and `zh` does not cover `zh_TW`. An
     * area such as Latin America, `es_419`, names no country to refuse the others for.
     */
    public function covers(self $other): bool
    {
        return (null === $this->region || ctype_digit($this->region))
            && self::join($this->language, $this->script, null) === self::join($other->language, $other->script, null);
    }

    private static function join(string $language, ?string $script, ?string $region): string
    {
        return implode('_', array_filter([$language, $script, $region], static fn (?string $part): bool => null !== $part));
    }

    private static function likelyScript(string $value): ?string
    {
        $likely = Locale::addLikelySubtags($value);
        $script = \is_string($likely) ? Locale::getScript($likely) : null;

        return null === $script || '' === $script ? null : $script;
    }
}
