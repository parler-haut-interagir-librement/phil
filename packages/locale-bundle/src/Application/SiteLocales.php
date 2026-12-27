<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use InvalidArgumentException;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Exception\InvalidLocaleDimension;
use Phil\LocaleDimensions\Locale;

/**
 * The locales the site is translated into, read from the configuration, and the closest one to a language asked for.
 *
 * @phpstan-type LocaleConfig array{formats?: list<string>, fallbacks?: list<string>|null, accepts?: list<string>, host?: string|null, name?: string|null}
 */
final readonly class SiteLocales
{
    private const string HOST = '/^(?=.{1,253}$)[a-z\d](?:[a-z\d-]{0,61}[a-z\d])?(?:\.[a-z\d](?:[a-z\d-]{0,61}[a-z\d])?)*$/D';

    /** The locales with their fallback chains, for a package that reads translated content. */
    public DeclaredLocales $declared;

    public ServedLocale $default;

    /** @var array<string, ServedLocale> by locale, in the order of the configuration */
    private array $served;

    /** @var array<string, ServedLocale> by the key of the language range that names it */
    private array $ranges;

    /** @var array<string, ServedLocale> */
    private array $hosts;

    /**
     * @param array<array-key, LocaleConfig> $locales `phil_locale.locales`
     * @param string|null                    $default the locale of a visitor who asked for none served; the first when null
     *
     * @throws InvalidArgumentException when no locale is declared, or two of them claim one language or one host
     * @throws InvalidLocaleDimension   when a locale is malformed, or a fallback is not served
     */
    public function __construct(array $locales, ?string $default = null)
    {
        $this->declared = DeclaredLocales::fromArray(array_map(static fn (array $config): ?array => $config['fallbacks'] ?? null, $locales));
        $served = [];
        $hosts = [];

        foreach ($locales as $value => $config) {
            $one = self::served(Locale::fromString((string) $value), $config);
            $served[$one->locale->value] = $one;

            if (null === $one->host) {
                continue;
            }

            if (isset($hosts[$one->host])) {
                throw new InvalidArgumentException(\sprintf('The host "%s" serves both "%s" and "%s": each locale has its own.', $one->host, $hosts[$one->host]->locale->value, $one->locale->value));
            }

            $hosts[$one->host] = $one;
        }

        if ([] === $served) {
            throw new InvalidArgumentException('The site declares at least one locale.');
        }

        if ([] !== $hosts && \count($hosts) !== \count($served)) {
            throw new InvalidArgumentException('Either every locale has a host of its own, or none has.');
        }

        $this->served = $served;
        $this->hosts = $hosts;
        $this->ranges = self::ranges($served, $locales);
        $this->default = $served[$default ?? array_key_first($served)]
            ?? throw new InvalidArgumentException(\sprintf('The default locale "%s" is not one the site serves.', $default));
    }

    /**
     * @return non-empty-list<ServedLocale>
     */
    public function all(): array
    {
        /** @var non-empty-list<ServedLocale> $all */
        $all = array_values($this->served);

        return $all;
    }

    public function find(string $locale): ?ServedLocale
    {
        return $this->served[$locale] ?? null;
    }

    public function onHost(string $host): ?ServedLocale
    {
        return $this->hosts[strtolower($host)] ?? null;
    }

    /**
     * The served locale that suits the first tag which has one, or `null` when none has.
     *
     * A tag finds the locale it names, else the one that names a broader form of it, up the parents of CLDR: `fr-BE`
     * finds `fr`. It never finds a sibling: `pt-BR` finds `pt_PT` only when the configuration makes it accept `pt`. A
     * tag without a region asks for none, and finds the first locale of its language.
     *
     * @param iterable<string> $tags
     */
    public function closest(iterable $tags): ?ServedLocale
    {
        foreach ($tags as $tag) {
            $range = LanguageRange::tryFromString($tag);

            if (!$range instanceof LanguageRange) {
                continue;
            }

            foreach ([$range, ...$range->parents()] as $candidate) {
                if (isset($this->ranges[$candidate->key])) {
                    return $this->ranges[$candidate->key];
                }
            }

            foreach ($this->served as $value => $served) {
                $offered = LanguageRange::tryFromString($value);

                if ($offered instanceof LanguageRange && $range->covers($offered)) {
                    return $served;
                }
            }
        }

        return null;
    }

    /**
     * @param LocaleConfig $config
     */
    private static function served(Locale $locale, array $config): ServedLocale
    {
        $host = $config['host'] ?? null;

        if (null !== $host && 1 !== preg_match(self::HOST, $host)) {
            throw new InvalidArgumentException(\sprintf('The host of "%s" is a lowercase name without scheme, port nor path, such as "example.com"; "%s" is not.', $locale->value, $host));
        }

        $formats = array_map(Locale::fromString(...), $config['formats'] ?? []);

        foreach ($formats as $format) {
            if (!$format->sharesLanguageWith($locale)) {
                throw new InvalidArgumentException(\sprintf('The format "%s" of "%s" would write its months in another language.', $format->value, $locale->value));
            }
        }

        return new ServedLocale($locale, [] === $formats ? [$locale] : $formats, $host, $config['name'] ?? self::nameOf($locale));
    }

    /**
     * @param array<string, ServedLocale>    $served
     * @param array<array-key, LocaleConfig> $locales
     *
     * @return array<string, ServedLocale>
     */
    private static function ranges(array $served, array $locales): array
    {
        $ranges = [];

        // The locales first: what one accepts never hides another the site serves.
        foreach ($served as $value => $one) {
            $ranges[self::range($value)->key] = $one;
        }

        $own = $ranges;

        foreach ($served as $value => $one) {
            foreach ($locales[$value]['accepts'] ?? [] as $tag) {
                $key = self::range($tag)->key;

                if (isset($own[$key]) || ($ranges[$key] ?? $one) !== $one) {
                    throw new InvalidArgumentException(\sprintf('"%s" accepts "%s", which "%s" already answers.', $value, $tag, $ranges[$key]->locale->value));
                }

                $ranges[$key] = $one;
            }
        }

        return $ranges;
    }

    private static function range(string $tag): LanguageRange
    {
        return LanguageRange::tryFromString($tag)
            ?? throw new InvalidArgumentException(\sprintf('"%s" is not a language tag such as "fr" or "pt-BR".', $tag));
    }

    private static function nameOf(Locale $locale): string
    {
        $name = \Locale::getDisplayName($locale->value, $locale->value);

        return mb_ucfirst(\is_string($name) ? $name : $locale->toLanguageTag());
    }
}
