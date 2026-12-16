<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Authentication;

use Phil\InboundMailBundle\Domain\Address;

/**
 * Reads `Authentication-Results` fields (RFC 8601), keeping only those written by a trusted server.
 *
 * Any server on the way, the sender's included, can write such a field: only the fields whose authentication service
 * identifier is trusted are read, and the receiving server must remove the fields that claim its identifier from the
 * messages it accepts, as RFC 8601 requires. Comments are dropped, quoted values unquoted, and a field longer than
 * 8 KiB, a result past the 64th or a property past the 16th of a result is not read. The reader never throws.
 */
final class AuthenticationResults
{
    public const int MAX_FIELD_BYTES = 8192;

    public const int MAX_RESULTS = 64;

    public const int MAX_PROPERTIES = 16;

    /**
     * A quoted string, its quoted pairs included; one left open runs to the end of the field.
     */
    private const string QUOTED = '"(?:[^"\\\\]++|\\\\.)*+(?:"|\\z)';

    /**
     * The properties that name the domain a method speaks for, by method, in the order they are tried.
     */
    private const array DOMAIN_PROPERTIES = [
        'dkim' => ['header.d', 'header.i'],
        'spf' => ['smtp.mailfrom'],
        'dmarc' => ['header.from'],
    ];

    /**
     * @param list<string> $fields     the values of the message's `Authentication-Results` fields, in their order
     * @param list<string> $trustedIds the authentication service identifiers of the servers the application trusts
     */
    public static function read(array $fields, array $trustedIds): Authentication
    {
        $trusted = array_map(strtolower(...), $trustedIds);
        $results = [];

        foreach ($fields as $field) {
            if (\strlen($field) > self::MAX_FIELD_BYTES) {
                continue;
            }

            $segments = self::split(self::withoutComments($field), ';');
            $identity = self::tokens(array_shift($segments) ?? '')[0] ?? '';

            if (!\in_array(strtolower($identity), $trusted, true)) {
                continue;
            }

            foreach ($segments as $segment) {
                $result = self::result(self::tokens($segment));

                if ($result instanceof MethodResult) {
                    $results[] = $result;
                }
            }
        }

        return new Authentication(\array_slice($results, 0, self::MAX_RESULTS));
    }

    /**
     * @param list<string> $tokens
     */
    private static function result(array $tokens): ?MethodResult
    {
        if (1 !== preg_match('/^([a-z0-9][a-z0-9_-]{0,31})(?:\/[0-9]{1,3})?=([a-z]{1,16})\z/i', $tokens[0] ?? '', $match)) {
            return null;
        }

        $method = strtolower($match[1]);
        $properties = [];

        foreach (\array_slice($tokens, 1, self::MAX_PROPERTIES) as $token) {
            $equals = strpos($token, '=');

            if (false !== $equals) {
                $properties[strtolower(substr($token, 0, $equals))] ??= self::unquote(substr($token, $equals + 1));
            }
        }

        $domain = null;

        foreach (self::DOMAIN_PROPERTIES[$method] ?? [] as $property) {
            if (isset($properties[$property])) {
                $domain = self::domain($properties[$property]);

                break;
            }
        }

        return new MethodResult($method, strtolower($match[2]), $domain);
    }

    private static function domain(string $value): ?string
    {
        $at = strrpos($value, '@');
        $domain = rtrim(strtolower(false === $at ? $value : substr($value, $at + 1)), '.');

        return Address::isDomain($domain) ? $domain : null;
    }

    private static function unquote(string $value): string
    {
        return 1 === preg_match('/^"(.*)"\\z/', $value, $match) ? (preg_replace('/\\\\(.)/', '$1', $match[1]) ?? '') : $value;
    }

    /**
     * The field with its comments, nested or not, replaced by a space; quoted strings kept whole. A comment or a quoted
     * string left open runs to the end of the field.
     */
    private static function withoutComments(string $field): string
    {
        return preg_replace('/'.self::QUOTED.'(*SKIP)(*FAIL)|(?<comment>\\((?:[^()\\\\]++|\\\\.|(?&comment))*+(?:\\)|\\z))/s', ' ', $field) ?? '';
    }

    /**
     * The field split at a separator outside quoted strings.
     *
     * @return list<string>
     */
    private static function split(string $field, string $separator, bool $withoutEmpty = false): array
    {
        $parts = preg_split('/'.self::QUOTED.'(*SKIP)(*FAIL)|'.$separator.'/s', $field, -1, $withoutEmpty ? \PREG_SPLIT_NO_EMPTY : 0);

        return false === $parts ? [] : $parts;
    }

    /**
     * A segment split at its runs of white space outside quoted strings, without empty tokens.
     *
     * @return list<string>
     */
    private static function tokens(string $segment): array
    {
        return self::split($segment, '[ \\t\\r\\n]+', true);
    }
}
