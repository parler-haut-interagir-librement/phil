<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

use Phil\SafeHttp\Exception\InvalidLimits;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Symfony\Component\HttpFoundation\Request;

/**
 * The body of a request another site sends — a webhook, a notification, a pushed token —, read to a ceiling before
 * anything verifies it.
 *
 * `Request::getContent()` builds the whole body in memory, however long, and a ceiling checked afterwards comes too
 * late: a `Content-Length` can be absent, false, or replaced by a chunked transfer. `read()` refuses a declared length
 * past the ceiling without reading, then reads the stream to one byte past the ceiling and no further,
 * whatever the header said.
 */
final class RequestBody
{
    /**
     * The body, at most `$maxBytes` long.
     *
     * @throws RequestBodyTooLarge when the `Content-Length` declares more than `$maxBytes`, or the stream holds more
     * @throws InvalidLimits       when `$maxBytes` lies outside 1 and `Limits::MAX_BYTES`
     */
    public static function read(Request $request, int $maxBytes): string
    {
        if ($maxBytes < 1 || $maxBytes > Limits::MAX_BYTES) {
            throw InvalidLimits::outOfRange('The bytes of a request body', $maxBytes, 1, Limits::MAX_BYTES);
        }

        if (self::declaresMore($request->headers->get('Content-Length'), $maxBytes)) {
            throw RequestBodyTooLarge::declared($maxBytes);
        }

        // stream_get_contents() grows its buffer as it reads past a few chunks: one byte past the ceiling, never more.
        $body = (string) stream_get_contents($request->getContent(true), $maxBytes + 1);

        if (\strlen($body) > $maxBytes) {
            throw RequestBodyTooLarge::read($maxBytes);
        }

        return $body;
    }

    /**
     * Whether a `Content-Length` of digits declares more than the ceiling, compared as text so that no length is too
     * long for an integer. A header absent or of other characters declares nothing: the read alone decides.
     */
    private static function declaresMore(?string $length, int $maxBytes): bool
    {
        if (null === $length || 1 !== preg_match('/^[0-9]++$/D', $length)) {
            return false;
        }

        $digits = ltrim($length, '0');
        $max = (string) $maxBytes;

        return \strlen($digits) > \strlen($max) || (\strlen($digits) === \strlen($max) && strcmp($digits, $max) > 0);
    }
}
