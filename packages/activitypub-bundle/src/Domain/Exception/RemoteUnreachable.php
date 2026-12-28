<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * Another server that did not answer, or not with a document: a delivery to it is tried again later.
 */
final class RemoteUnreachable extends RuntimeException implements ActivitypubException
{
    /**
     * @param ?int $status what the server answered, null when it did not
     */
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function at(string $address, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The server at "%s" did not answer as expected.', $address), previous: $previous);
    }

    public static function redirected(string $address, string $host): self
    {
        return new self(\sprintf('The server at "%s" leaves the answer to "%s", which cannot speak for it.', $address, $host));
    }

    public static function status(string $address, int $status): self
    {
        return new self(\sprintf('The server at "%s" answered %d.', $address, $status), $status);
    }
}
