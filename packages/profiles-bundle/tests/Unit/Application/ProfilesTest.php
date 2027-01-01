<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Application;

use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Event\DisplayNameChanged;
use Phil\ProfilesBundle\Domain\Event\ProfileCreated;
use Phil\ProfilesBundle\Domain\Event\ProfileErased;
use Phil\ProfilesBundle\Domain\Event\ProfileUpdated;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Exception\ProfileExists;
use Phil\ProfilesBundle\Domain\Exception\ProfileNotFound;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ProfilesBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\ProfilesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Profiles::class)]
final class ProfilesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testACreation(): void
    {
        $profile = $this->world->profiles->create('ana', 'Ana');

        self::assertSame($profile, $this->world->repository->find('ana'));
        self::assertSame(Audience::Members, $profile->audience());
        self::assertEquals($this->world->clock->now(), $profile->createdAt());
        self::assertEquals([new ProfileCreated('ana')], $this->world->events->all());
        self::assertSame(Audience::Public, $this->world->profiles->create('bo', 'Bo', Audience::Public)->audience());
    }

    public function testAMemberHasOneProfile(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->events->clear();

        self::assertThrown(ProfileExists::class, '"ana"', fn (): mixed => $this->world->profiles->create('ana', 'Other'));
        self::assertSame('Ana', $this->world->repository->find('ana')?->displayName());
        self::assertSame([], $this->world->events->all());
        self::assertThrown(InvalidProfile::class, 'A member', fn (): mixed => $this->world->profiles->create('a@b', 'Ana'));
    }

    public function testARenameKeepsTheNameLeft(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->events->clear();
        $this->world->clock->sleep(60);

        $this->world->profiles->rename('ana', 'Ana Lopes');

        self::assertSame('Ana Lopes', $this->world->repository->find('ana')?->displayName());
        $changes = $this->world->repository->nameChanges('ana', 10);
        self::assertCount(1, $changes);
        self::assertSame('Ana', $changes[0]->previous());
        self::assertEquals($this->world->clock->now(), $changes[0]->changedAt());
        self::assertSame(26, \strlen($changes[0]->id()));
        self::assertEquals([new DisplayNameChanged('ana'), new ProfileUpdated('ana')], $this->world->events->all());
    }

    public function testTheSameNameChangesNothing(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->events->clear();

        $this->world->profiles->rename('ana', ' Ana ');

        self::assertSame([], $this->world->repository->nameChanges('ana', 10));
        self::assertSame([], $this->world->events->all());
    }

    public function testTheHistoryIsBounded(): void
    {
        $world = new World(nameHistory: 2);
        $world->profiles->create('ana', 'A0');

        foreach (['A1', 'A2', 'A3'] as $name) {
            $world->clock->sleep(1);
            $world->profiles->rename('ana', $name);
        }

        self::assertSame(['A2', 'A1'], array_map(static fn (DisplayNameChange $change): string => $change->previous(), $world->repository->nameChanges('ana', 10)));
    }

    public function testTheBoundOfTheHistory(): void
    {
        $repository = new InMemoryProfileRepository();
        $clock = new MockClock();

        self::assertInstanceOf(Profiles::class, new Profiles($repository, new FieldDefinitions(), $clock, null, 1));
        self::assertInstanceOf(Profiles::class, new Profiles($repository, new FieldDefinitions(), $clock, null, 100));
        self::assertThrown(InvalidProfile::class, 'The history keeps 1 to 100 names per member.', static fn (): Profiles => new Profiles($repository, new FieldDefinitions(), $clock, null, 0));
        self::assertThrown(InvalidProfile::class, 'The history keeps', static fn (): Profiles => new Profiles($repository, new FieldDefinitions(), $clock, null, 101));
    }

    public function testTheParts(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->events->clear();
        $this->world->clock->sleep(60);

        $profiles = $this->world->profiles;

        $profiles->changeAudience('ana', Audience::Public);
        $profiles->list('ana', true);
        $profiles->changePronouns('ana', 'she/her', Audience::Public);
        $profiles->changeBio('ana', 'Teacher.', Audience::OnlyMe);
        $profiles->changeLinks('ana', ['https://example.org'], Audience::Public);

        $profile = $this->world->repository->find('ana');
        self::assertNotNull($profile);
        self::assertSame(Audience::Public, $profile->audience());
        self::assertTrue($profile->isListed());
        self::assertSame('she/her', $profile->pronouns());
        self::assertSame(Audience::Public, $profile->pronounsAudience());
        self::assertSame('Teacher.', $profile->bio());
        self::assertSame(Audience::OnlyMe, $profile->bioAudience());
        self::assertSame('https://example.org/', $profile->links()[0]['url']);
        self::assertSame(Audience::Public, $profile->linksAudience());
        self::assertEquals($this->world->clock->now(), $profile->updatedAt());
        self::assertEquals(array_fill(0, 5, new ProfileUpdated('ana')), $this->world->events->all());
    }

    public function testThePartsStartAtTheMemberAloneAndKeepTheAudienceChosen(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $profiles = $this->world->profiles;
        $audiences = function (): array {
            $profile = $this->world->repository->find('ana');

            return [$profile?->pronounsAudience(), $profile?->bioAudience(), $profile?->linksAudience()];
        };
        $change = static function (?Audience $audience = null) use ($profiles): void {
            $profiles->changePronouns('ana', 'she/her', $audience);
            $profiles->changeBio('ana', 'Teacher.', $audience);
            $profiles->changeLinks('ana', ['https://example.org'], $audience);
        };

        $change();
        $profiles->changeField('ana', 'city', 'Laval');
        self::assertSame([Audience::OnlyMe, Audience::OnlyMe, Audience::OnlyMe], $audiences());
        $view = $this->world->pages->view('ana', Viewer::member('bo'));
        self::assertSame(['Ana', null, null, [], []], [$view?->displayName, $view?->pronouns, $view?->bio, $view?->links, $view?->fields]);

        $change(Audience::Public);
        $change();
        self::assertSame([Audience::Public, Audience::Public, Audience::Public], $audiences());
    }

    public function testAnUnknownMember(): void
    {
        $profiles = $this->world->profiles;

        foreach ([
            static fn () => $profiles->rename('ghost', 'Ghost'),
            static fn () => $profiles->changeAudience('ghost', Audience::Public),
            static fn () => $profiles->list('ghost', true),
            static fn () => $profiles->changePronouns('ghost', 'they'),
            static fn () => $profiles->changeBio('ghost', 'Boo'),
            static fn () => $profiles->changeLinks('ghost', []),
            static fn () => $profiles->changeField('ghost', 'city', 'Laval'),
        ] as $call) {
            self::assertThrown(ProfileNotFound::class, 'The member "ghost" has no profile.', $call);
        }

        self::assertThrown(InvalidProfile::class, 'A member', static fn () => $profiles->rename('', 'Ghost'));
    }

    public function testAField(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->events->clear();
        $this->world->clock->sleep(60);

        $this->world->profiles->changeField('ana', 'city', ' Laval ');

        $field = $this->world->repository->field('ana', 'city');
        self::assertNotNull($field);
        self::assertSame('Laval', $field->value());
        self::assertSame(Audience::OnlyMe, $field->audience());
        self::assertEquals($this->world->clock->now(), $this->world->repository->find('ana')?->updatedAt());

        $this->world->profiles->changeField('ana', 'website', 'https://example.org');
        self::assertSame(Audience::Public, $this->world->repository->field('ana', 'website')?->audience());

        $this->world->profiles->changeField('ana', 'city', 'Montréal', Audience::Public);
        $field = $this->world->repository->field('ana', 'city');
        self::assertNotNull($field);
        self::assertSame(['Montréal', Audience::Public], [$field->value(), $field->audience()]);

        $this->world->profiles->changeField('ana', 'city', 'Québec');
        $field = $this->world->repository->field('ana', 'city');
        self::assertNotNull($field);
        self::assertSame(['Québec', Audience::Public], [$field->value(), $field->audience()]);

        self::assertEquals(array_fill(0, 4, new ProfileUpdated('ana')), $this->world->events->all());
    }

    public function testEveryChangeIsWrittenToTheStore(): void
    {
        $repository = new RecordingRepository($this->world->repository);
        $profiles = new Profiles($repository, $this->world->fields, $this->world->clock);
        $profiles->create('ana', 'Ana');
        self::assertSame(1, $repository->writes('save'));

        $repository->reset();
        $profiles->rename('ana', 'Ana Lopes');
        self::assertSame([1, 1], [$repository->writes('save'), $repository->writes('addNameChange')]);

        foreach ([
            static fn () => $profiles->changeAudience('ana', Audience::Public),
            static fn () => $profiles->list('ana', true),
            static fn () => $profiles->changePronouns('ana', 'she/her'),
            static fn () => $profiles->changeBio('ana', 'Teacher.'),
            static fn () => $profiles->changeLinks('ana', []),
        ] as $change) {
            $repository->reset();
            $change();
            self::assertSame(1, $repository->writes('save'));
        }

        $repository->reset();
        $profiles->changeField('ana', 'city', 'Laval');
        self::assertSame([1, 1], [$repository->writes('saveField'), $repository->writes('save')]);

        $repository->reset();
        $profiles->changeField('ana', 'city', 'Québec');
        self::assertSame([1, 1], [$repository->writes('saveField'), $repository->writes('save')]);

        $repository->reset();
        $profiles->changeField('ana', 'city', null);
        self::assertSame([0, 1, 1], [$repository->writes('removeField'), $repository->writes('saveField'), $repository->writes('save')]);
    }

    public function testANewFieldTakesTheAudienceGivenBeforeTheDefault(): void
    {
        $this->world->profiles->create('ana', 'Ana');

        $this->world->profiles->changeField('ana', 'website', 'https://example.org', Audience::OnlyMe);

        self::assertSame(Audience::OnlyMe, $this->world->repository->field('ana', 'website')?->audience());
    }

    public function testAFieldRemoved(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->profiles->changeField('ana', 'city', 'Laval');
        $this->world->profiles->changeField('ana', 'level', 'expert');
        $this->world->events->clear();

        $this->world->profiles->changeField('ana', 'city', ' ');
        $this->world->profiles->changeField('ana', 'level', null);

        self::assertSame([['', null], ['', null]], array_map(static fn (ProfileField $field): array => [$field->value(), $field->filterKey()], $this->world->repository->fields('ana')));
        self::assertEquals([new ProfileUpdated('ana'), new ProfileUpdated('ana')], $this->world->events->all());
        self::assertSame([], $this->world->pages->view('ana', Viewer::member('ana'))?->fields);

        $this->world->events->clear();
        $this->world->profiles->changeField('ana', 'city', null);
        $this->world->profiles->changeField('ana', 'city', '');
        $this->world->profiles->changeField('ana', 'about_work', null, Audience::OnlyMe);
        self::assertSame([], $this->world->events->all());
        self::assertNull($this->world->repository->field('ana', 'about_work'));
    }

    public function testAFieldEmptiedThenFilledAgainKeepsTheAudienceChosen(): void
    {
        $profiles = $this->world->profiles;
        $audience = fn (): ?Audience => $this->world->repository->field('ana', 'website')?->audience();
        $profiles->create('ana', 'Ana');
        $profiles->changeField('ana', 'website', 'https://example.org', Audience::OnlyMe);

        $profiles->changeField('ana', 'website', null);
        $profiles->changeField('ana', 'website', 'https://example.net');
        self::assertSame(Audience::OnlyMe, $audience());

        $profiles->changeField('ana', 'website', '', Audience::Members);
        $profiles->changeField('ana', 'website', 'https://example.net');
        self::assertSame(Audience::Members, $audience());

        $profiles->changeField('ana', 'website', null);
        $this->world->events->clear();
        $profiles->changeField('ana', 'website', null, Audience::OnlyMe);
        self::assertSame(Audience::OnlyMe, $audience());
        self::assertEquals([new ProfileUpdated('ana')], $this->world->events->all());

        $profiles->erase('ana');
        self::assertSame([], $this->world->repository->fields('ana'));
    }

    public function testAnUndeclaredOrBadField(): void
    {
        $this->world->profiles->create('ana', 'Ana');

        self::assertThrown(InvalidProfile::class, 'The application declares no field "town".', fn () => $this->world->profiles->changeField('ana', 'town', 'Laval'));
        self::assertThrown(InvalidProfile::class, 'The field "level" is one of its 2 values.', fn () => $this->world->profiles->changeField('ana', 'level', 'guru'));
        self::assertSame([], $this->world->repository->fields('ana'));
    }

    public function testAnErasure(): void
    {
        $this->world->profiles->create('ana', 'Ana');
        $this->world->profiles->changeField('ana', 'city', 'Laval');
        $this->world->profiles->rename('ana', 'Ana Lopes');
        $this->world->events->clear();

        $this->world->profiles->erase('ana');

        self::assertNull($this->world->repository->find('ana'));
        self::assertSame([], $this->world->repository->fields('ana'));
        self::assertSame([], $this->world->pages->nameHistory('ana', Viewer::moderator('mod')));
        self::assertEquals([new ProfileErased('ana')], $this->world->events->all());

        $this->world->events->clear();
        $this->world->profiles->erase('ana');
        self::assertSame([], $this->world->events->all());
        self::assertThrown(InvalidProfile::class, 'A member', fn () => $this->world->profiles->erase(''));
    }

    public function testAnErasureCutShortIsFinishedByTheNextOne(): void
    {
        $this->world->repository->addNameChange(new DisplayNameChange('01JKPXFX000000000000000001', 'ana', 'Ana', $this->world->clock->now()), 20);

        $this->world->profiles->erase('ana');

        self::assertSame([], $this->world->repository->nameChanges('ana', 20));
        self::assertSame([], $this->world->events->all());
    }

    public function testWithoutADispatcher(): void
    {
        $repository = new InMemoryProfileRepository();
        $profiles = new Profiles($repository, $this->world->fields, new MockClock());
        $profiles->create('ana', 'Ana');
        $profiles->rename('ana', 'Ana Lopes');
        $profiles->list('ana', true);
        $profiles->erase('ana');

        self::assertNull($repository->find('ana'));
    }
}
