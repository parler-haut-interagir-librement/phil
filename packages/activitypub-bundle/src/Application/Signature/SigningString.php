<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;

/**
 * The text a signature covers: one `name: value` line per signed header, `(request-target)` being the method in
 * lowercase and the path.
 */
final readonly class SigningString
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string> $headers by lowercase name
     * @param list<string>          $names   the signed headers, in their order
     *
     * @throws SignatureRefused when a signed header is not in the request
     */
    public static function of(string $method, string $target, array $headers, array $names): string
    {
        $lines = [];

        foreach ($names as $name) {
            $value = '(request-target)' === $name ? strtolower($method).' '.$target : ($headers[$name] ?? null);

            if (null === $value) {
                throw SignatureRefused::because(\sprintf('the signed header "%s" is not in the request', $name));
            }

            $lines[] = $name.': '.$value;
        }

        return implode("\n", $lines);
    }
}
