<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Functional\App;

use DateTimeImmutable;
use Override;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

/**
 * The members of the application: what the trust levels measure of them, and the target the moderation reports.
 */
final readonly class Members implements ActivitySourceInterface, ModerationTarget
{
    #[Override]
    public function activityOf(string $member): ?Activity
    {
        return 'stranger' === $member ? null : new Activity(new DateTimeImmutable('2020-01-01 00:00:00 UTC'), ['answers' => 1]);
    }

    #[Override]
    public function members(?string $after, int $limit): array
    {
        return null === $after ? ['ada', 'bob'] : [];
    }

    #[Override]
    public function type(): string
    {
        return 'member';
    }

    #[Override]
    public function describe(string $id): TargetView
    {
        return new TargetView($id);
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
    }
}
