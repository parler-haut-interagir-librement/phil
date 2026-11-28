<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use DomainException;

/**
 * A choice the reader may not take where the reading stands: the node holds no such choice, its condition fails, it
 * could be taken once and was, it is a fallback while another choice is open, or the reading has reached an ending.
 * The reason is a stable code an application translates.
 */
final class ChoiceUnavailable extends DomainException implements StoryGraphException
{
    public const string UNKNOWN = 'choice.unknown';

    public const string LOCKED = 'choice.locked';

    public const string USED = 'choice.used';

    public const string FALLBACK = 'choice.fallback';

    public const string ENDED = 'reading.ended';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function unknown(string $node, string $choice): self
    {
        return new self(\sprintf('The node "%s" holds no choice "%s".', $node, $choice), self::UNKNOWN);
    }

    public static function locked(string $node, string $choice): self
    {
        return new self(\sprintf('The choice "%s" of the node "%s" is locked: its condition fails.', $choice, $node), self::LOCKED);
    }

    public static function used(string $node, string $choice): self
    {
        return new self(\sprintf('The choice "%s" of the node "%s" may be taken once and was taken.', $choice, $node), self::USED);
    }

    public static function fallback(string $node, string $choice): self
    {
        return new self(\sprintf('The choice "%s" of the node "%s" is a fallback and another choice is open.', $choice, $node), self::FALLBACK);
    }

    public static function ended(string $node): self
    {
        return new self(\sprintf('The reading has reached the ending "%s": no choice remains.', $node), self::ENDED);
    }
}
