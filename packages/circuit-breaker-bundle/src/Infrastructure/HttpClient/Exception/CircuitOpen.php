<?php

declare(strict_types=1);

namespace Phil\CircuitBreakerBundle\Infrastructure\HttpClient\Exception;

use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * A request not sent because its circuit is open: the third party failed too often, or an operator forced the
 * circuit open. It is a transport error, so that code which already handles an unreachable host handles it too.
 *
 * The message, which a log may keep, shows the URL by its origin alone — the scheme, the host and the port —, `/…`
 * standing for its user information, path, query and fragment, where a token or an e-mail address often is; a URL
 * relative to the client's `base_uri` is `…`, the circuit naming the service.
 */
final class CircuitOpen extends RuntimeException implements TransportExceptionInterface
{
    public static function for(string $key, string $method, string $url): self
    {
        return new self(\sprintf('The circuit "%s" is open: %s %s was not sent.', $key, $method, self::shown($url)));
    }

    private static function shown(string $url): string
    {
        $url = (string) preg_replace('/[\x00-\x1F\x7F]++/', '', $url);

        if (1 !== preg_match('~^([a-z][a-z0-9+.\-]*+://)(?:([^/\\\\?#]*)@)?([^/\\\\?#@]*+)(.*+)$~is', $url, $match)) {
            return '…';
        }

        $hidden = '' !== $match[2] || ('' !== $match[4] && '/' !== $match[4]);

        return substr($match[1].$match[3].($hidden ? '/…' : $match[4]), 0, 100);
    }
}
