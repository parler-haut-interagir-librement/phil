<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * Where a filled template goes in content that already has text: before it, after it, or in its place. A blank line
 * separates the two texts; empty content takes the template alone.
 */
enum Insertion: string
{
    case Before = 'before';
    case After = 'after';
    case Replace = 'replace';

    public function apply(string $existing, string $inserted): string
    {
        if (self::Replace === $this || '' === trim($existing)) {
            return $inserted;
        }

        if ('' === trim($inserted)) {
            return $existing;
        }

        return self::Before === $this
            ? rtrim($inserted, "\r\n")."\n\n".ltrim($existing, "\r\n")
            : rtrim($existing, "\r\n")."\n\n".ltrim($inserted, "\r\n");
    }
}
