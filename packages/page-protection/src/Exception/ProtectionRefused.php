<?php

declare(strict_types=1);

namespace Phil\PageProtection\Exception;

use RuntimeException;

/**
 * The person does not pass a level that protecting, changing or lifting asks: nobody keeps others from what they
 * cannot do themselves.
 */
final class ProtectionRefused extends RuntimeException implements PageProtectionExceptionInterface
{
    public function __construct(public readonly string $level, string $message)
    {
        parent::__construct($message);
    }

    public static function anonymous(): self
    {
        return new self('', 'Only a signed-in member protects a page.');
    }

    public static function level(string $level): self
    {
        return new self($level, \sprintf('The member does not pass the level "%s".', $level));
    }
}
