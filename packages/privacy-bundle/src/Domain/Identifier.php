<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain;

use Symfony\Component\Uid\Uuid;

/**
 * The identifiers of the records of the bundle: account deletions, consent proofs, requests made without an account,
 * erasure requests and incidents.
 *
 * A new one is a UUID v7 in lowercase RFC 9562 form, 36 characters ordered by creation time. A record written before
 * 0.5.0 keeps its 32 lowercase hexadecimal characters, still accepted.
 */
final class Identifier
{
    /** The shape of an identifier: a lowercase UUID, or 32 lowercase hexadecimal characters. */
    public const string PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/D';

    /** The longest identifier, the length of its columns. */
    public const int MAX_LENGTH = 36;

    private function __construct()
    {
    }

    public static function generate(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
