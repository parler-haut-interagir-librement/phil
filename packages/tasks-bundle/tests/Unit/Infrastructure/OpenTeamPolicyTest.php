<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure;

use Phil\TasksBundle\Infrastructure\Policy\OpenTeamPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenTeamPolicy::class)]
final class OpenTeamPolicyTest extends TestCase
{
    public function testEveryMemberBelongsToEveryTeamAndManagesIt(): void
    {
        $policy = new OpenTeamPolicy();

        self::assertTrue($policy->canSee('ana', 'crew'));
        self::assertTrue($policy->canManage('ana', 'crew'));
    }
}
