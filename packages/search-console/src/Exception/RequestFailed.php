<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use RuntimeException;

/**
 * Google answered with an error: the token was refused (401), the account may not read the property (403), the quota
 * is spent (429), or Google failed (5xx). Its status, its reason and its message, cut to 300 characters and stripped of
 * control characters, are kept; a 429 or a 5xx is worth trying again, after `retryAfter` seconds when Google gave them.
 */
final class RequestFailed extends RuntimeException implements SearchConsoleException
{
    private const int MESSAGE_LENGTH = 300;

    public function __construct(
        string $message,
        public readonly string $endpoint,
        public readonly int $status,
        public readonly ?string $googleStatus,
        public readonly ?string $reason,
        public readonly ?int $retryAfter,
    ) {
        parent::__construct($message, $status);
    }

    public static function answered(string $endpoint, int $status, ?string $googleStatus, ?string $reason, ?string $googleMessage, ?int $retryAfter): self
    {
        $googleStatus = null !== $googleStatus && 1 === preg_match('/^[A-Z_]{1,64}$/D', $googleStatus) ? $googleStatus : null;
        $reason = null !== $reason && 1 === preg_match('/^[A-Za-z_]{1,64}$/D', $reason) ? $reason : null;
        $googleMessage = null === $googleMessage ? '' : mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $googleMessage)), 0, self::MESSAGE_LENGTH);

        return new self(
            \sprintf('Google answered %s with status %d%s%s', $endpoint, $status, null === $googleStatus ? '' : ' ('.$googleStatus.')', '' === $googleMessage ? '.' : ': '.$googleMessage),
            $endpoint,
            $status,
            $googleStatus,
            $reason,
            $retryAfter,
        );
    }

    /**
     * Whether the same request may succeed later: the quota is spent, or Google failed.
     */
    public function isRetryable(): bool
    {
        return 429 === $this->status || $this->status >= 500;
    }

    /**
     * Whether the token was refused: the application has to authorize again.
     */
    public function isUnauthorized(): bool
    {
        return 401 === $this->status;
    }

    /**
     * Whether the account may not read the property, or the property is not one of its own.
     */
    public function isForbidden(): bool
    {
        return 403 === $this->status;
    }
}
