<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Special characters, in easy read only: the semicolon, "&", "%", "§", "#", "*", the ellipsis, written "…" or "...",
 * and brackets. The easy-to-read rules avoid them; a sentence says the same in words. Each sentence that holds any is
 * found once, its excerpt the characters found.
 */
final readonly class SpecialCharacters implements RuleInterface
{
    public const string ID = 'special-characters';

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        if (Level::EasyRead !== $level) {
            return;
        }

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            preg_match_all('/\.{3}|[;&%§#*…(\[{]/u', $sentence->text, $matches);

            if ([] !== $matches[0]) {
                yield new Finding(self::ID, $p, $s, implode(' ', array_unique($matches[0])));
            }
        }
    }
}
