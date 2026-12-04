<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Exception;

use RuntimeException;

/**
 * A request body past the ceiling `RequestBody::read()` was given: declared so by its `Content-Length`, or found so
 * once one byte past the ceiling was read. The caller answers it, a `413` most often.
 *
 * Its message names the ceiling, never a byte of the body.
 */
final class RequestBodyTooLarge extends RuntimeException implements SafeHttpException
{
    /**
     * @param int $maxBytes the ceiling the body passed
     */
    public function __construct(
        string $message,
        public readonly int $maxBytes,
    ) {
        parent::__construct($message);
    }

    public static function declared(int $maxBytes): self
    {
        return new self(\sprintf('The Content-Length of the request declares more than %d bytes.', $maxBytes), $maxBytes);
    }

    public static function read(int $maxBytes): self
    {
        return new self(\sprintf('The body of the request holds more than %d bytes.', $maxBytes), $maxBytes);
    }
}
