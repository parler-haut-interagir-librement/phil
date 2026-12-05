<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Generator;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Key;

/**
 * Raw bytes from random_bytes(): 32 by default, the key of an HMAC-SHA-256 or of sodium's secretbox.
 */
final readonly class RandomBytes implements GeneratorInterface
{
    /** @var int<16, 1024> */
    public int $length;

    public function __construct(int $length = 32)
    {
        if ($length < Key::MIN_LENGTH || $length > Key::MAX_LENGTH) {
            throw InvalidConfiguration::because(\sprintf('a generated key holds %d to %d bytes; got %d', Key::MIN_LENGTH, Key::MAX_LENGTH, $length));
        }

        $this->length = $length;
    }

    public function generate(): string
    {
        return random_bytes($this->length);
    }
}
