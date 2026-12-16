<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * A package could not be pulled from a source site: the source is not configured or not on HTTPS, the site refused or did not
 * answer, or what it answered is not a package of the site it claims to be. Nothing was kept.
 */
final class PullFailed extends RuntimeException implements ContentTransferBundleExceptionInterface
{
    public static function unknownSource(string $source): self
    {
        return new self(\sprintf('No source site is configured under the name "%s".', $source));
    }

    public static function insecure(string $source): self
    {
        return new self(\sprintf('The export of the source site "%s" is not on HTTPS: its token is not sent in clear.', $source));
    }

    public static function unreachable(string $source, Throwable $previous): self
    {
        return new self(\sprintf('The source site "%s" could not be reached: %s', $source, $previous->getMessage()), previous: $previous);
    }

    public static function status(string $source, int $status): self
    {
        return new self(\sprintf('The source site "%s" answered with the status %d.', $source, $status));
    }

    public static function notJson(string $source, ?string $type): self
    {
        return new self(\sprintf('The source site "%s" answered with "%s", not "application/json".', $source, $type ?? 'no media type'));
    }

    public static function truncated(string $source): self
    {
        return new self(\sprintf('The package of the source site "%s" is larger than the client reads.', $source));
    }
}
