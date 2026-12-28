<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Throwable;

/**
 * An action of the application: it notes what it was applied to, or fails.
 */
final class Doing implements ExpiryAction
{
    /** @var list<array{string, string|null}> */
    public array $done = [];

    public ?Throwable $fails = null;

    public function __construct(
        private readonly string $name = 'unpublish',
        private readonly bool $hides = true,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function hides(): bool
    {
        return $this->hides;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        if ($this->fails instanceof Throwable) {
            throw $this->fails;
        }

        $this->done[] = [$publication->reference->toString().'@'.$publication->locale->value, $target];
    }
}
