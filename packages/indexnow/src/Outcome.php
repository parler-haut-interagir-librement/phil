<?php

declare(strict_types=1);

namespace Phil\Indexnow;

/**
 * What an endpoint answered a submission, read from its status code as the protocol defines them.
 */
enum Outcome: string
{
    /** 200: the addresses are taken. */
    case Accepted = 'accepted';

    /** 202: the addresses are taken; the key file is still to be checked. */
    case KeyPending = 'key_pending';

    /** 400: the request is malformed. */
    case BadRequest = 'bad_request';

    /** 403: the key file was not found, or does not hold the key. */
    case KeyInvalid = 'key_invalid';

    /** 422: an address is not of the host, or the key does not vouch for it. */
    case UrlsRefused = 'urls_refused';

    /** 429: too many requests, a sign of spam to the endpoint. */
    case Throttled = 'throttled';

    /** Any other answer, a server error among them. */
    case Failed = 'failed';

    /** No answer: the endpoint could not be reached. */
    case Unreachable = 'unreachable';

    public static function fromStatus(int $status): self
    {
        return match ($status) {
            200 => self::Accepted,
            202 => self::KeyPending,
            400 => self::BadRequest,
            403 => self::KeyInvalid,
            422 => self::UrlsRefused,
            429 => self::Throttled,
            default => self::Failed,
        };
    }

    /**
     * Whether the endpoint took the addresses.
     */
    public function isTaken(): bool
    {
        return self::Accepted === $this || self::KeyPending === $this;
    }

    /**
     * Whether the same addresses may be submitted again later: the endpoint was busy, failed or out of reach. A
     * submission refused for what it holds is not retried, since it would be refused again.
     */
    public function isRetryable(): bool
    {
        return self::Throttled === $this || self::Failed === $this || self::Unreachable === $this;
    }
}
