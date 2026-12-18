<?php

declare(strict_types=1);

namespace Phil\Url;

/**
 * The query parameters that follow a visitor from one site to another rather than name a page: a link kept in a record
 * should not carry the tracking of whoever shared it. The list is ours and short — the campaign parameters `utm_*` and
 * the click identifiers of the large advertising networks and mailers —, not a list of rules by site: a parameter
 * that a site needs to show its page is never on it. An application adds its own names.
 *
 * Names compare in lowercase, after their percent escapes are decoded: `UTM_Source` and `utm%5Fsource` are
 * `utm_source`.
 */
final readonly class TrackingParameters
{
    /** Click identifiers and mailer identifiers, each named by the network that adds it. */
    public const array NAMES = [
        'fbclid', // Meta
        'gclid', 'dclid', 'gbraid', 'wbraid', // Google Ads
        'msclkid', // Microsoft Advertising
        'twclid', // X
        'ttclid', // TikTok
        'li_fat_id', // LinkedIn
        'igshid', // Instagram
        'yclid', // Yandex
        'mc_cid', 'mc_eid', // Mailchimp
        '_hsenc', '_hsmi', // HubSpot
        'mkt_tok', // Marketo
    ];

    /** The campaign parameters of Google Analytics, which every other tool reads: `utm_source`, `utm_medium`… */
    public const array PREFIXES = ['utm_'];

    /** @var array<string, true> */
    private array $names;

    /** @var array<int, string> */
    private array $prefixes;

    /**
     * @param array<array-key, string> $names    the names removed, in any case
     * @param list<string>             $prefixes the beginnings of names removed, in any case
     */
    public function __construct(array $names = self::NAMES, array $prefixes = self::PREFIXES)
    {
        $this->names = array_fill_keys(array_map(strtolower(...), $names), true);
        $this->prefixes = array_filter(array_map(strtolower(...), $prefixes), static fn (string $prefix): bool => '' !== $prefix);
    }

    /**
     * Ours, built once: an import cleans thousands of addresses.
     */
    public static function shared(): self
    {
        static $parameters = null;

        if (!$parameters instanceof self) {
            $parameters = new self();
        }

        return $parameters;
    }

    /**
     * Ours, with the names an application adds: `TrackingParameters::with('ref', 'source')`.
     */
    public static function with(string ...$names): self
    {
        return new self([...self::NAMES, ...$names]);
    }

    /**
     * Whether a parameter, by its name as the query writes it, is a tracking parameter.
     */
    public function tracks(string $name): bool
    {
        $name = strtolower(urldecode($name));

        if (isset($this->names[$name])) {
            return true;
        }

        return array_any($this->prefixes, static fn (string $prefix): bool => str_starts_with($name, $prefix));
    }
}
