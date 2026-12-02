<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Domain;

use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Event\DisplayNameChanged;
use Phil\ProfilesBundle\Domain\Event\ProfileCreated;
use Phil\ProfilesBundle\Domain\Event\ProfileErased;
use Phil\ProfilesBundle\Domain\Event\ProfileUpdated;
use Phil\ProfilesBundle\Domain\Exception\ActionNotAllowed;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Exception\ProfileExists;
use Phil\ProfilesBundle\Domain\Exception\ProfileNotFound;
use Phil\ProfilesBundle\Domain\Exception\ProfilesExceptionInterface;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Audience::class)]
#[CoversClass(FieldType::class)]
#[CoversClass(Viewer::class)]
#[CoversClass(ProfileCreated::class)]
#[CoversClass(ProfileUpdated::class)]
#[CoversClass(DisplayNameChanged::class)]
#[CoversClass(ProfileErased::class)]
#[CoversClass(ProfileNotFound::class)]
#[CoversClass(ProfileExists::class)]
#[CoversClass(ActionNotAllowed::class)]
final class ValuesTest extends TestCase
{
    public function testTheViewers(): void
    {
        $visitor = Viewer::visitor();
        self::assertNull($visitor->member);
        self::assertFalse($visitor->moderator);
        self::assertFalse($visitor->isSignedIn());
        self::assertFalse($visitor->is('ana'));

        $member = Viewer::member('ana');
        self::assertSame('ana', $member->member);
        self::assertFalse($member->moderator);
        self::assertTrue($member->isSignedIn());
        self::assertTrue($member->is('ana'));
        self::assertFalse($member->is('bo'));

        $moderator = Viewer::moderator('mod');
        self::assertSame('mod', $moderator->member);
        self::assertTrue($moderator->moderator);
        self::assertTrue($moderator->isSignedIn());
    }

    public function testAViewerIsAValidMember(): void
    {
        $this->expectException(InvalidProfile::class);
        Viewer::member('ana@example.org');
    }

    public function testAModeratorIsAValidMember(): void
    {
        $this->expectException(InvalidProfile::class);
        Viewer::moderator('');
    }

    public function testWhatEachAudienceAdmits(): void
    {
        $visitor = Viewer::visitor();
        $member = Viewer::member('bo');
        $owner = Viewer::member('ana');
        $moderator = Viewer::moderator('mod');

        self::assertSame([true, true, true, true], array_map(static fn (Viewer $viewer): bool => Audience::Public->admits($viewer, 'ana'), [$visitor, $member, $owner, $moderator]));
        self::assertSame([false, true, true, true], array_map(static fn (Viewer $viewer): bool => Audience::Members->admits($viewer, 'ana'), [$visitor, $member, $owner, $moderator]));
        self::assertSame([false, false, true, false], array_map(static fn (Viewer $viewer): bool => Audience::OnlyMe->admits($viewer, 'ana'), [$visitor, $member, $owner, $moderator]));
    }

    public function testTheAudiencesAListingReads(): void
    {
        self::assertSame([Audience::Public], Audience::seenBy(Viewer::visitor()));
        self::assertSame([Audience::Public, Audience::Members], Audience::seenBy(Viewer::member('bo')));
        self::assertSame(['public', 'members', 'only_me'], array_column(Audience::cases(), 'value'));
    }

    public function testTheFilterableTypes(): void
    {
        self::assertSame([true, false, false, true], array_map(static fn (FieldType $type): bool => $type->isFilterable(), FieldType::cases()));
        self::assertSame(['line', 'text', 'url', 'choice'], array_column(FieldType::cases(), 'value'));
    }

    public function testTheEventsCarryTheMember(): void
    {
        self::assertSame('ana', new ProfileCreated('ana')->member);
        self::assertSame('ana', new ProfileUpdated('ana')->member);
        self::assertSame('ana', new DisplayNameChanged('ana')->member);
        self::assertSame('ana', new ProfileErased('ana')->member);
    }

    public function testTheExceptions(): void
    {
        self::assertSame('The member "ana" has no profile.', ProfileNotFound::of('ana')->getMessage());
        self::assertSame('The member "'.str_repeat('a', 80).'" already has a profile.', ProfileExists::of(str_repeat('a', 90))->getMessage());
        self::assertSame('The member "'.str_repeat('b', 80).'" has no profile.', ProfileNotFound::of(str_repeat('b', 90))->getMessage());
        self::assertSame('No.', ActionNotAllowed::because('No.')->getMessage());
        self::assertSame('The member "x'.str_repeat('é', 79).'" already has a profile.', ProfileExists::of('x'.str_repeat('é', 100))->getMessage());
        self::assertSame('The member "x'.str_repeat('é', 79).'" has no profile.', ProfileNotFound::of('x'.str_repeat('é', 100))->getMessage());
        self::assertInstanceOf(ProfilesExceptionInterface::class, ProfileNotFound::of('ana'));
        self::assertInstanceOf(ProfilesExceptionInterface::class, ProfileExists::of('ana'));
        self::assertInstanceOf(ProfilesExceptionInterface::class, ActionNotAllowed::because('No.'));
        self::assertInstanceOf(ProfilesExceptionInterface::class, InvalidProfile::because('No.'));
    }
}
