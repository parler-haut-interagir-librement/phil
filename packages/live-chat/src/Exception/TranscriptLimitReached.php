<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use OverflowException;

/**
 * The transcript of the chat was sent as many times as the limits allow: the form cannot be used to send mail at will.
 */
final class TranscriptLimitReached extends OverflowException implements LiveChatExceptionInterface
{
    public static function of(string $chat, int $limit): self
    {
        return new self(\sprintf('The transcript of the chat "%s" was sent %d times, the most it is sent.', $chat, $limit));
    }
}
