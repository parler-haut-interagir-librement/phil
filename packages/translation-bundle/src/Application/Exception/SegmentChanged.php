<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Application\Exception;

use Phil\TranslationBundle\Domain\Exception\TranslationBundleException;
use RuntimeException;

/**
 * An approval of a text that is not the one stored: the source or the target changed since the person read them, or the
 * field holds a text nobody saved.
 */
final class SegmentChanged extends RuntimeException implements TranslationBundleException
{
    public static function source(string $key): self
    {
        return new self(\sprintf('The source of segment "%s" changed since this page was shown: nothing was approved. Read it again.', $key));
    }

    public static function target(string $key): self
    {
        return new self(\sprintf('The target of segment "%s" changed since this page was shown: nothing was approved. Read it again.', $key));
    }

    public static function unsaved(string $key): self
    {
        return new self(\sprintf('The text typed for segment "%s" is not saved: nothing was approved. Save it first.', $key));
    }

    public static function unknown(string $key): self
    {
        return new self(\sprintf('The form does not say which texts of segment "%s" were shown: nothing was approved.', $key));
    }
}
