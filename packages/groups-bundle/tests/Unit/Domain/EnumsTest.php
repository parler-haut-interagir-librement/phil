<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Domain;

use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Visibility::class)]
#[CoversClass(GroupRole::class)]
final class EnumsTest extends TestCase
{
    public function testTheVisibilities(): void
    {
        $listed = [];
        $card = [];
        $content = [];

        foreach (Visibility::cases() as $visibility) {
            $listed[$visibility->value] = $visibility->isListed();
            $card[$visibility->value] = $visibility->showsCardToOutsiders();
            $content[$visibility->value] = $visibility->showsContentToOutsiders();
        }

        self::assertSame(['public' => true, 'unlisted' => false, 'private' => true, 'secret' => false], $listed);
        self::assertSame(['public' => true, 'unlisted' => true, 'private' => true, 'secret' => false], $card);
        self::assertSame(['public' => true, 'unlisted' => true, 'private' => false, 'secret' => false], $content);
    }

    public function testTheRolesThatManageMembers(): void
    {
        self::assertTrue(GroupRole::Organizer->managesMembers());
        self::assertTrue(GroupRole::CoOrganizer->managesMembers());
        self::assertFalse(GroupRole::Member->managesMembers());
    }
}
