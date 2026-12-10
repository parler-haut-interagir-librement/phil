<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use Phil\LiveChat\Exception\InvalidVisitor;

/**
 * The name a visitor may give, shown to the agents: optional, on one line, its control and formatting characters taken
 * out, its runs of white space made one space, trimmed. A name left empty is no name.
 */
final class VisitorName
{
    public const int MAX_LENGTH = 80;

    private function __construct()
    {
    }

    /**
     * @throws InvalidVisitor when the name is longer than `MAX_LENGTH` characters once cleaned
     */
    public static function normalize(?string $name): ?string
    {
        if (null === $name) {
            return null;
        }

        $name = mb_scrub($name, 'UTF-8');
        $name = trim((string) preg_replace(['/[\p{Cc}\p{Cf}\p{Co}\p{Cs}\p{Cn}\x{2028}\x{2029}]+/u', '/\s+/u'], ' ', $name));

        if ('' === $name) {
            return null;
        }

        if (mb_strlen($name, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidVisitor::name(self::MAX_LENGTH);
        }

        return $name;
    }
}
