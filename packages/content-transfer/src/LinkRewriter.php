<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * Finds, in the strings of an item's fields, the addresses of the source site, and rewrites those the target site
 * has: whatever the format of the text — HTML, Markdown, plain text —, an address is a base address of the source site,
 * its scheme and host in any case, followed by the characters a path holds. It stops at a query or a fragment, which
 * stay as written after the new address; a full stop, a colon or an exclamation mark that ends it is the sentence's,
 * not the address's. A base address is followed by a slash, a query, a fragment, or a character no path holds:
 * `https://site.example.org` is not on `https://site.example`.
 *
 * Addresses are compared by their key (see `Origin::keyOf()`): `https://Site.example/a/1/` is `https://site.example/a/1`.
 * An address with no target is left as written and reported: it still points to the source site.
 */
final readonly class LinkRewriter
{
    private const string PATH = 'A-Za-z0-9\-._~%+!$&*=:@';

    private string $pattern;

    public function __construct(
        private Origin $origin,
    ) {
        $bases = implode('|', array_map(static fn (string $base): string => preg_quote($base, '#'), $origin->bases));
        $this->pattern = '#(?i:'.$bases.')(?!['.self::PATH.'])['.self::PATH.'/]*#';
    }

    /**
     * The text, its addresses of the source site rewritten by key, and those left as written, each once.
     *
     * @param array<string, string> $targets the new address of each key
     *
     * @return array{string, list<string>}
     */
    public function rewrite(string $text, array $targets): array
    {
        $remaining = [];
        $rewritten = preg_replace_callback($this->pattern, function (array $match) use ($targets, &$remaining): string {
            $address = rtrim($match[0], '.:!');
            $key = $this->origin->keyOf($address);

            if (null !== $key && isset($targets[$key])) {
                return $targets[$key].substr($match[0], \strlen($address));
            }

            $remaining[$address] = $address;

            return $match[0];
        }, $text);

        return [$rewritten ?? $text, array_values($remaining)];
    }

    /**
     * The fields, every string in them rewritten, at any depth, and the addresses left as written, each once. The
     * names of the fields and the keys of their maps are never rewritten.
     *
     * @param array<array-key, mixed> $fields
     * @param array<string, string>   $targets
     *
     * @return array{array<array-key, mixed>, list<string>}
     */
    public function rewriteFields(array $fields, array $targets): array
    {
        $remaining = [];

        foreach ($fields as $name => $value) {
            $left = [];

            if (\is_string($value)) {
                [$fields[$name], $left] = $this->rewrite($value, $targets);
            } elseif (\is_array($value)) {
                [$fields[$name], $left] = $this->rewriteFields($value, $targets);
            }

            foreach ($left as $address) {
                $remaining[$address] = $address;
            }
        }

        return [$fields, array_values($remaining)];
    }
}
