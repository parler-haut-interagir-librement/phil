<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Throwable;

/**
 * Everything the library refuses.
 */
interface ContentExpiryException extends Throwable
{
    /**
     * The key of a sentence to show, in the `phil_content_expiry` domain; the exception's own message is for a log.
     */
    public function translationKey(): string;
}
