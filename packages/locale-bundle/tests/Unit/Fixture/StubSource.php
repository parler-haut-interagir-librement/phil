<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Fixture;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * A source that answers what the test gives it, and counts how often it was asked.
 */
final class StubSource implements LocaleSource
{
    public int $asked = 0;

    /**
     * @param list<string> $requested
     */
    public function __construct(
        private readonly string $name,
        public array $requested = [],
        private readonly bool $needsAuthentication = false,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function requested(Request $request): array
    {
        ++$this->asked;

        return $this->requested;
    }

    #[Override]
    public function vary(): array
    {
        return ['X-'.$this->name, 'X-Any'];
    }

    #[Override]
    public function needsAuthentication(): bool
    {
        return $this->needsAuthentication;
    }
}
