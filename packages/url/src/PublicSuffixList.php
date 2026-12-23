<?php

declare(strict_types=1);

namespace Phil\Url;

use Phil\Url\Exception\InvalidUrl;

/**
 * The public suffixes — `com`, `qc.ca`, `co.uk`, `github.io` —, under which anyone can register a name, read from the
 * Public Suffix List of Mozilla (https://publicsuffix.org/list/public_suffix_list.dat) that the application keeps
 * up to date: the package ships no copy of it, which would age between two releases. The registrable domain of a host
 * is its public suffix and the label before it, `example.co.uk` for `shop.example.co.uk`: what two hosts must share to
 * belong to one owner, where `isOn()` alone would put `a.github.io` and `b.github.io` together.
 *
 * The rules are matched as the list's own algorithm says: the longest rule that matches wins, a wildcard `*.ck` matches
 * one label, an exception `!www.ck` wins over any rule and gives back its first label, and a host no rule matches has
 * its last label for suffix. The ICANN and the private sections both count. A rule in Unicode is kept in its ASCII form,
 * as `Url` keeps its host.
 */
final readonly class PublicSuffixList
{
    /**
     * @param array<string, int> $rules      the plain rules, `co.uk`, as keys
     * @param array<string, int> $wildcards  what follows `*.` in the wildcard rules, `ck` for `*.ck`, as keys
     * @param array<string, int> $exceptions what follows `!` in the exception rules, `www.ck`, as keys
     */
    private function __construct(
        private array $rules,
        private array $wildcards,
        private array $exceptions,
    ) {
    }

    /**
     * @param string $list the list in its own format: a rule per line, its first word only, `//` before a comment
     *
     * @throws InvalidUrl when the list holds no rule
     */
    public static function fromString(string $list): self
    {
        $rules = [];
        $wildcards = [];
        $exceptions = [];
        foreach (explode("\n", str_replace("\r", "\n", $list)) as $line) {
            // The first word of the line, after any indentation: strtok() skips the delimiters before it.
            $word = strtok($line, " \t");

            if (false === $word || str_starts_with($word, '//')) {
                continue;
            }

            // IDNA writes each label in lowercase, as `Url` writes its host.
            $rule = $word;

            match (true) {
                str_starts_with($rule, '!') => $exceptions[] = self::ascii(substr($rule, 1)),
                str_starts_with($rule, '*.') => $wildcards[] = self::ascii(substr($rule, 2)),
                default => $rules[] = self::ascii($rule),
            };
        }

        if ([] === $rules && [] === $wildcards && [] === $exceptions) {
            throw InvalidUrl::publicSuffixList();
        }

        return new self(array_flip($rules), array_flip($wildcards), array_flip($exceptions));
    }

    /**
     * @throws InvalidUrl when the file cannot be read or holds no rule
     */
    public static function fromFile(string $path): self
    {
        $list = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        return self::fromString(false === $list ? '' : $list);
    }

    /**
     * The public suffix of a host: `co.uk` for `shop.example.co.uk`.
     */
    public function publicSuffix(Url $url): string
    {
        $labels = explode('.', $url->host);

        return implode('.', \array_slice($labels, \count($labels) - $this->suffixLength($labels)));
    }

    /**
     * The registrable domain of a host, `example.co.uk` for `shop.example.co.uk`; `null` for a public suffix itself,
     * `co.uk`, which nobody owns.
     */
    public function registrableDomain(Url $url): ?string
    {
        $labels = explode('.', $url->host);
        $position = $this->suffixLength($labels) + 1;

        return $position > \count($labels) ? null : implode('.', \array_slice($labels, \count($labels) - $position));
    }

    /**
     * Whether two addresses are on one registrable domain, `shop.example.com` and `www.example.com`, which RFC 6265 calls
     * one site; two hosts that are public suffixes are never on one.
     */
    public function sameSite(Url $first, Url $second): bool
    {
        $domain = $this->registrableDomain($first);

        return null !== $domain && $domain === $this->registrableDomain($second);
    }

    /**
     * How many labels, counted from the right, the prevailing rule covers.
     *
     * @param list<string> $labels
     */
    private function suffixLength(array $labels): int
    {
        // Every suffix of the host, the longest first: `a.b.ck`, `b.ck`, `ck`.
        $suffixes = [];

        for ($remaining = $labels; [] !== $remaining; array_shift($remaining)) {
            $suffixes[] = implode('.', $remaining);
        }

        // An exception wins over every other rule, and gives back its first label.
        foreach ($suffixes as $position => $suffix) {
            if (isset($this->exceptions[$suffix])) {
                return \count($suffixes) - $position - 1;
            }
        }

        // The first rule that matches is the longest; a wildcard matches the label before its suffix.
        foreach ($suffixes as $position => $suffix) {
            if (isset($this->rules[$suffix]) || isset($this->wildcards[$suffixes[$position + 1] ?? ''])) {
                return \count($suffixes) - $position;
            }
        }

        return 1;
    }

    private static function ascii(string $rule): string
    {
        // Lowercase letters, digits and hyphens, `xn--` labels included, are what IDNA writes: it gives them back as they
        // are, or refuses them, and they stay too. Most rules are such, and converting them was most of the reading.
        if (1 === preg_match('/^[a-z0-9.-]+$/', $rule)) {
            return $rule;
        }

        // Each label alone: a wildcard is no label IDNA accepts. A label IDNA refuses can match no host, and stays.
        return implode('.', array_map(static function (string $label): string {
            // ICU refuses an empty label with a ValueError, not with false: `*.` or `a..b` must not stop the reading.
            if ('' === $label) {
                return $label;
            }

            $ascii = idn_to_ascii($label, \IDNA_NONTRANSITIONAL_TO_ASCII, \INTL_IDNA_VARIANT_UTS46);

            return false === $ascii ? $label : $ascii;
        }, explode('.', $rule)));
    }
}
