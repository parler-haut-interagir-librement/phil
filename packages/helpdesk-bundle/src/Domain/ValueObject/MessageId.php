<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\ValueObject;

/**
 * The identifier of an email, from its `Message-ID`, `In-Reply-To` or `References` (RFC 5322, section 3.6.4): without
 * angle brackets and in lowercase, so that the same mail is named the same by every server and every database
 * collation.
 */
final readonly class MessageId
{
    public const int MAX_LENGTH = 250;

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * The identifier a header gives, or null when it holds none a server could have written: empty, longer than 250
     * characters, or with a space, a control character, an angle bracket or a byte outside ASCII inside.
     */
    public static function fromHeader(string $header): ?self
    {
        $value = strtolower(trim($header, " \t\r\n<>"));

        return 1 === preg_match('/^[\x21-\x3B\x3D\x3F-\x7E]{1,250}$/D', $value) ? new self($value) : null;
    }
}
