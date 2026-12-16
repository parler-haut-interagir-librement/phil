<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Fixture;

use Override;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Throwable;

/**
 * A package's content in an array: what the queue shows of each, and the actions applied to them, in order.
 */
final class FakeTarget implements ModerationTarget
{
    /** @var list<array{string, DecisionAction}> */
    public array $applied = [];

    /** Thrown by apply() instead of applying, as a storage that fails. */
    public ?Throwable $failure = null;

    /**
     * @param array<array-key, TargetView> $contents
     */
    public function __construct(
        private readonly string $type = 'forum.post',
        public array $contents = [],
    ) {
    }

    #[Override]
    public function type(): string
    {
        return $this->type;
    }

    #[Override]
    public function describe(string $id): ?TargetView
    {
        return $this->contents[$id] ?? null;
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }

        $this->applied[] = [$id, $action];
    }
}
