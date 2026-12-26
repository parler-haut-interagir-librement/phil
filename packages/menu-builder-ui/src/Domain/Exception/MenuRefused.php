<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Exception;

use Override;
use Phil\MenuBuilderUi\Domain\ValueObject\EntryProblem;
use RuntimeException;

/**
 * An outline that cannot be published as it is, with what is wrong of each entry.
 */
final class MenuRefused extends RuntimeException implements MenuBuilderException
{
    /**
     * @param non-empty-list<EntryProblem> $problems
     */
    public function __construct(
        string $message,
        public readonly array $problems,
    ) {
        parent::__construct($message);
    }

    /**
     * @param non-empty-list<EntryProblem> $problems
     */
    public static function on(string $menu, array $problems): self
    {
        $reasons = array_map(static fn (EntryProblem $problem): string => \sprintf('%s: %s', $problem->entry, $problem->translationKey), $problems);

        return new self(\sprintf('The menu "%s" cannot be saved: %s.', $menu, implode(', ', $reasons)), $problems);
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.entries';
    }

    #[Override]
    public function translationParameters(): array
    {
        return [];
    }
}
