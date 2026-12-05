<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Generator;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Key;

/**
 * Printable material for a secret read from an environment variable or typed into a provider's console: random bytes
 * in unpadded base64url, cut to `length` characters, 6 bits each — 43 characters by default, 258 bits.
 */
final readonly class RandomText implements GeneratorInterface
{
    /** @var int<22, 1024> */
    public int $length;

    public function __construct(int $length = 43)
    {
        if ($length < 22 || $length > Key::MAX_LENGTH) {
            throw InvalidConfiguration::because(\sprintf('a generated text key holds 22 to %d characters, 128 bits at least; got %d', Key::MAX_LENGTH, $length));
        }

        $this->length = $length;
    }

    public function generate(): string
    {
        $text = sodium_bin2base64(random_bytes($this->length), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        return substr($text, 0, $this->length);
    }
}
