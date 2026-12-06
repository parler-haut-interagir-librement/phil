<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure;

use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Infrastructure\Defaults\AllInteractions;
use Phil\ForumBundle\Infrastructure\Defaults\NoNewcomers;
use Phil\ForumBundle\Infrastructure\Policy\OpenForumPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenForumPolicy::class)]
#[CoversClass(AllInteractions::class)]
#[CoversClass(NoNewcomers::class)]
final class DefaultsTest extends TestCase
{
    public function testTheOpenPolicyRefusesNothing(): void
    {
        $policy = new OpenForumPolicy();

        foreach (ForumAction::cases() as $action) {
            self::assertNull($policy->refusal($action, 'ana', ['general']));
        }

        self::assertFalse($policy->moderates('ana', ['general']));
    }

    public function testTheModeratorsOfEveryForumAndOfAForumAndThoseUnderIt(): void
    {
        $policy = new OpenForumPolicy(['admin'], ['course' => ['tutor'], 'course/week-1' => ['helper']]);

        self::assertTrue($policy->moderates('admin', ['general']));
        self::assertTrue($policy->moderates('tutor', ['course']));
        self::assertTrue($policy->moderates('tutor', ['course', 'course/week-1']));
        self::assertFalse($policy->moderates('tutor', ['general']));
        self::assertTrue($policy->moderates('helper', ['course', 'course/week-1']));
        self::assertFalse($policy->moderates('helper', ['course']));
        self::assertFalse($policy->moderates('ana', ['course', 'course/week-1']));
    }

    public function testTheDefaultsLetEveryoneReplyAndNameNoNewAccount(): void
    {
        self::assertTrue(new AllInteractions()->mayReply('ana', 'bob'));
        self::assertFalse(new NoNewcomers()->isNewcomer('ana'));
    }
}
