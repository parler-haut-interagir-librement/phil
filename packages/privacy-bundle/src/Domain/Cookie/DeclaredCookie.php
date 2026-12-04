<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain\Cookie;

use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;

/**
 * One line of the cookie inventory: what a site, or a service it embeds, writes in the visitor's browser, under which
 * consent category, why and for how long.
 *
 * A name that ends with `*` covers a family (`_pk_id.*` covers `_pk_id.1.1fff`): a prefix, never a pattern, so that
 * matching stays one comparison. The duration is an ISO 8601 duration or `session`, until the browser closes.
 *
 * A cookie without a category is the one the consent itself writes: it keeps the choice, and no choice can refuse it.
 *
 * A cookie also names where it lives: the paths it is set under, `/` by default, and the domains it is set for, none by
 * default — a cookie of the host alone. A browser keeps one cookie per name, domain and path: when a consent is
 * withdrawn, every one of these variants is expired, so that a cookie set under `/shop` does not outlive the choice.
 */
final readonly class DeclaredCookie
{
    public const string NAME_PATTERN = '/^[!#$%&\'+.0-9A-Z^_`a-z|~-]{1,128}\*?$/D';

    public const string DURATION_PATTERN = '/^(session|P(?!$)(\d+Y)?(\d+M)?(\d+W)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?)$/D';

    public const int MAX_TEXT = 500;

    /** A path: `/`, then the characters a `Path` attribute takes, at most 1024 in all. */
    public const string PATH_PATTERN = '{^/[!-:<-~]{0,1023}$}D';

    /** A domain: labels of letters, digits and hyphens, a leading dot allowed, at most 253 characters. */
    public const string DOMAIN_PATTERN = '/^\.?(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/D';

    private string $fallback;

    /**
     * @param array<string, string> $purposes by locale
     * @param string|null           $provider who writes it, when it is not the site itself
     * @param list<string>          $paths    the paths it is set under; a cookie only
     * @param list<string>          $domains  the domains it is set for, the host alone when empty; a cookie only
     */
    public function __construct(
        public string $name,
        public ?string $category,
        public array $purposes,
        public string $duration,
        public ?string $provider = null,
        public CookieStorage $storage = CookieStorage::Cookie,
        public array $paths = ['/'],
        public array $domains = [],
    ) {
        if (1 !== preg_match(self::NAME_PATTERN, $name) || '*' === $name) {
            throw InvalidPrivacyValue::because(\sprintf('"%s" is not a cookie name: the characters of a cookie name, at most 128, maybe ending with "*" for a family.', $name));
        }

        if ('' === $category) {
            throw InvalidPrivacyValue::because(\sprintf('The cookie "%s" names an empty category.', $name));
        }

        if (1 !== preg_match(self::DURATION_PATTERN, $duration)) {
            throw InvalidPrivacyValue::because(\sprintf('The duration of the cookie "%s" is "session" or an ISO 8601 duration such as "P13M".', $name));
        }

        if ([] === $purposes) {
            throw InvalidPrivacyValue::because(\sprintf('The cookie "%s" states no purpose: the person who reads the policy is owed one.', $name));
        }

        foreach ($purposes as $locale => $purpose) {
            $this->text(\sprintf('The purpose of the cookie "%s" in "%s"', $name, $locale), $purpose);
        }

        if (null !== $provider) {
            $this->text(\sprintf('The provider of the cookie "%s"', $name), $provider);
        }

        $this->places($name, $paths, $domains);

        $this->fallback = $purposes['en'] ?? reset($purposes);
    }

    /**
     * Every place the browser may keep this cookie under one of its names: each path, `/` always among them, with each
     * domain and with the host alone (`null`). Empty for local and session storage, which have no such places.
     *
     * @return list<array{string, string|null}> the path and the domain of each variant
     */
    public function variants(): array
    {
        if (CookieStorage::Cookie !== $this->storage) {
            return [];
        }

        $variants = [];

        foreach (array_unique(['/', ...$this->paths]) as $path) {
            foreach ([null, ...array_unique(array_map(static fn (string $domain): string => strtolower(ltrim($domain, '.')), $this->domains))] as $domain) {
                $variants[] = [$path, $domain];
            }
        }

        return $variants;
    }

    public function isFamily(): bool
    {
        return str_ends_with($this->name, '*');
    }

    /**
     * Whether a name the browser received is this cookie, or one of its family.
     */
    public function matches(string $name): bool
    {
        return $this->isFamily() ? str_starts_with($name, substr($this->name, 0, -1)) : $name === $this->name;
    }

    public function purpose(string $locale): string
    {
        return $this->purposes[$locale] ?? $this->fallback;
    }

    public function isSession(): bool
    {
        return 'session' === $this->duration;
    }

    /**
     * @param list<string> $paths
     * @param list<string> $domains
     */
    private function places(string $name, array $paths, array $domains): void
    {
        if (CookieStorage::Cookie !== $this->storage && (['/'] !== $paths || [] !== $domains)) {
            throw InvalidPrivacyValue::because(\sprintf('"%s" is kept in %s: only a cookie has a path and a domain.', $name, $this->storage->value));
        }

        if ([] === $paths) {
            throw InvalidPrivacyValue::because(\sprintf('The cookie "%s" names no path: "/" is the default.', $name));
        }

        foreach ($paths as $path) {
            if (1 !== preg_match(self::PATH_PATTERN, $path)) {
                throw InvalidPrivacyValue::because(\sprintf('"%s" is not a path of the cookie "%s": it starts with "/", without ";", spaces nor control characters, at most 1024 characters.', $path, $name));
            }
        }

        foreach ($domains as $domain) {
            if (1 !== preg_match(self::DOMAIN_PATTERN, $domain)) {
                throw InvalidPrivacyValue::because(\sprintf('"%s" is not a domain of the cookie "%s".', $domain, $name));
            }
        }
    }

    private function text(string $what, string $value): void
    {
        if ('' === trim($value) || mb_strlen($value) > self::MAX_TEXT || 1 === preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw InvalidPrivacyValue::because(\sprintf('%s is one line of at most %d characters.', $what, self::MAX_TEXT));
        }
    }
}
