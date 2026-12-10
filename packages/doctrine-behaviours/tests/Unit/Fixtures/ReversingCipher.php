<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures;

use Phil\DoctrineBehaviours\Contract\VersionCipher;
use RuntimeException;

/**
 * Seals a value by binding it to its key and context and reversing it: no secrecy, only what the tests check — the
 * sealed value differs from the plain one, and it opens under its own key and context only.
 */
final readonly class ReversingCipher implements VersionCipher
{
    public function __construct(
        private string $algorithm = 'reverse.v1',
        private string $key = '',
    ) {
    }

    public function algorithm(): string
    {
        return $this->algorithm;
    }

    public function seal(string $plaintext, string $context): string
    {
        return strrev($this->key.$context.'#'.$plaintext);
    }

    public function open(string $sealed, string $context): string
    {
        $opened = strrev($sealed);

        if (!str_starts_with($opened, $this->key.$context.'#')) {
            throw new RuntimeException(\sprintf('The value does not open under the key "%s" and this context.', $this->key));
        }

        return substr($opened, \strlen($this->key.$context) + 1);
    }
}
