<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Application;

use Phil\ProfilesBundle\Application\DirectoryEntry;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\ProfileView;
use Phil\ProfilesBundle\Application\ShownField;
use Phil\ProfilesBundle\Application\ShownLink;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Exception\ActionNotAllowed;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ProfilesBundle\Tests\Unit\Fixture\BlockingAccess;
use Phil\ProfilesBundle\Tests\Unit\Fixture\World;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProfilePages::class)]
#[CoversClass(ProfileView::class)]
#[CoversClass(ShownField::class)]
#[CoversClass(ShownLink::class)]
#[CoversClass(DirectoryEntry::class)]
final class ProfilePagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private BlockingAccess $access;

    protected function setUp(): void
    {
        $this->access = new BlockingAccess(['ana' => ['blocked']]);
        $this->world = new World($this->access);
        $profiles = $this->world->profiles;
        $profiles->create('ana', 'Ana', Audience::Public);
        $profiles->changePronouns('ana', 'she/her', Audience::Public);
        $profiles->changeBio('ana', 'Teacher.', Audience::Members);
        $profiles->changeLinks('ana', ['https://social.example/@ana', 'https://blog.example/'], Audience::Public);
        $profiles->changeField('ana', 'website', 'https://example.org');
        $profiles->changeField('ana', 'city', 'Laval', Audience::Members);
        $profiles->changeField('ana', 'about_work', 'Private notes.', Audience::OnlyMe);
    }

    public function testWhatAVisitorSees(): void
    {
        $view = $this->world->pages->view('ana', Viewer::visitor());

        self::assertNotNull($view);
        self::assertSame('ana', $view->member);
        self::assertSame('Ana', $view->displayName);
        self::assertSame('she/her', $view->pronouns);
        self::assertNull($view->bio);
        self::assertEquals([new ShownLink('https://social.example/@ana', null), new ShownLink('https://blog.example/', null)], $view->links);
        self::assertEquals(['website' => new ShownField('website', FieldType::Url, 'https://example.org/', Audience::Public)], $view->fields);
        self::assertFalse($view->own);
    }

    public function testWhatAMemberSees(): void
    {
        $view = $this->world->pages->view('ana', Viewer::member('bo'));

        self::assertSame('Teacher.', $view?->bio);
        self::assertSame(['city', 'website'], array_keys($view->fields));
        self::assertSame('Laval', $view->fields['city']->value);
        self::assertSame(Audience::Members, $view->fields['city']->audience);
        self::assertSame(FieldType::Line, $view->fields['city']->type);
        self::assertSame('city', $view->fields['city']->name);
        self::assertFalse($view->own);
    }

    public function testWhatTheOwnerSees(): void
    {
        $view = $this->world->pages->view('ana', Viewer::member('ana'));

        self::assertSame(['city', 'website', 'about_work'], array_keys($view->fields ?? []));
        self::assertTrue($view?->own);
    }

    public function testWhatAModeratorSees(): void
    {
        $this->world->profiles->changeAudience('ana', Audience::OnlyMe);
        $view = $this->world->pages->view('ana', Viewer::moderator('mod'));

        self::assertNotNull($view);
        self::assertSame(['city', 'website'], array_keys($view->fields));
        self::assertSame('Teacher.', $view->bio);
        self::assertFalse($view->own);
    }

    public function testThePageAudience(): void
    {
        $this->world->profiles->changeAudience('ana', Audience::Members);
        self::assertNull($this->world->pages->view('ana', Viewer::visitor()));
        self::assertNotNull($this->world->pages->view('ana', Viewer::member('bo')));

        $this->world->profiles->changeAudience('ana', Audience::OnlyMe);
        self::assertNull($this->world->pages->view('ana', Viewer::member('bo')));
        self::assertNotNull($this->world->pages->view('ana', Viewer::member('ana')));
    }

    public function testAPartHiddenFromEveryoneButTheOwner(): void
    {
        $this->world->profiles->changePronouns('ana', 'she/her', Audience::OnlyMe);
        $this->world->profiles->changeLinks('ana', ['https://blog.example/'], Audience::OnlyMe);

        $view = $this->world->pages->view('ana', Viewer::moderator('mod'));
        self::assertNull($view?->pronouns);
        self::assertSame([], $view?->links);
        self::assertSame('she/her', $this->world->pages->view('ana', Viewer::member('ana'))?->pronouns);
    }

    public function testAProfileKeptFromAViewer(): void
    {
        self::assertNull($this->world->pages->view('ana', Viewer::member('blocked')));
        self::assertNotNull($this->world->pages->view('ana', Viewer::moderator('blocked')));
        self::assertNotNull($this->world->pages->view('ana', Viewer::member('bo')));
    }

    public function testTheOwnerAndTheModeratorsAreNeverAsked(): void
    {
        $this->world->pages->view('ana', Viewer::member('ana'));
        $this->world->pages->view('ana', Viewer::moderator('mod'));
        self::assertSame(0, $this->access->asked);

        $this->world->profiles->changeAudience('ana', Audience::Members);
        $this->world->pages->view('ana', Viewer::visitor());
        self::assertSame(0, $this->access->asked);
    }

    public function testNoProfile(): void
    {
        self::assertNull($this->world->pages->view('ghost', Viewer::moderator('mod')));
        self::assertThrown(InvalidProfile::class, 'A member', fn (): ?ProfileView => $this->world->pages->view('', Viewer::visitor()));
    }

    public function testAFieldNoLongerDeclaredIsNotShown(): void
    {
        $world = new World();
        $world->profiles->create('ana', 'Ana', Audience::Public);
        $world->profiles->changeField('ana', 'website', 'https://example.org');

        $other = new ProfilePages($world->repository, new FieldDefinitions(), new OpenProfileAccess());

        self::assertSame([], $other->view('ana', Viewer::member('ana'))?->fields);
    }

    public function testTheVerifiedLinks(): void
    {
        $this->world->repository->find('ana')?->markVerified(['https://blog.example/'], $this->world->clock->now());
        $links = $this->world->pages->view('ana', Viewer::visitor())->links ?? [];

        self::assertFalse($links[0]->isVerified());
        self::assertTrue($links[1]->isVerified());
        self::assertEquals($this->world->clock->now()->setTime(10, 0), $links[1]->verifiedAt);
    }

    public function testTheDirectory(): void
    {
        $profiles = $this->world->profiles;
        $profiles->list('ana', true);
        $profiles->create('bo', 'bob', Audience::Members);
        $profiles->list('bo', true);
        $profiles->changePronouns('bo', 'he/him', Audience::Members);
        $profiles->create('cy', 'Cyd', Audience::Public);
        $profiles->create('di', 'Di', Audience::OnlyMe);
        $profiles->list('di', true);
        $profiles->create('ed', 'Ed', Audience::Public);
        $profiles->list('ed', true);

        $pages = $this->world->pages;

        self::assertEquals([new DirectoryEntry('ana', 'Ana', 'she/her'), new DirectoryEntry('ed', 'Ed', null)], $pages->directory(Viewer::visitor()));
        self::assertEquals([new DirectoryEntry('ana', 'Ana', 'she/her'), new DirectoryEntry('bo', 'bob', 'he/him'), new DirectoryEntry('ed', 'Ed', null)], $pages->directory(Viewer::member('zed')));
        self::assertSame(['bo'], array_column($pages->directory(Viewer::member('zed'), [], 1, 1), 'member'));
        self::assertSame(['bo', 'ed'], array_column($pages->directory(Viewer::member('blocked')), 'member'));
        self::assertSame(['ana', 'bo', 'ed'], array_column($pages->directory(Viewer::moderator('blocked')), 'member'));
        self::assertSame(['ana', 'bo', 'ed'], array_column($pages->directory(Viewer::member('ana')), 'member'));

        $profiles->changePronouns('bo', 'he/him', Audience::OnlyMe);
        self::assertNull($pages->directory(Viewer::member('zed'))[1]->pronouns);
        self::assertSame('he/him', $pages->directory(Viewer::member('bo'))[1]->pronouns);
    }

    public function testTheDirectoryFilters(): void
    {
        $profiles = $this->world->profiles;
        $profiles->list('ana', true);
        $profiles->changeField('ana', 'level', 'expert', Audience::Public);
        $profiles->create('bo', 'Bo', Audience::Public);
        $profiles->list('bo', true);
        $profiles->changeField('bo', 'city', 'LAVAL', Audience::Public);
        $profiles->changeField('bo', 'level', 'expert', Audience::Public);

        $pages = $this->world->pages;

        self::assertSame(['ana', 'bo'], array_column($pages->directory(Viewer::member('zed'), ['city' => ' laval ']), 'member'));
        self::assertSame(['bo'], array_column($pages->directory(Viewer::visitor(), ['city' => 'Laval']), 'member'));
        self::assertSame(['ana', 'bo'], array_column($pages->directory(Viewer::visitor(), ['level' => 'expert']), 'member'));
        self::assertSame(['bo'], array_column($pages->directory(Viewer::visitor(), ['level' => 'expert', 'city' => 'Laval']), 'member'));
        self::assertSame([], $pages->directory(Viewer::visitor(), ['city' => 'Québec']));
    }

    public function testTheDirectoryRefusesABadSearch(): void
    {
        $pages = $this->world->pages;
        $viewer = Viewer::visitor();

        self::assertThrown(InvalidProfile::class, 'The directory does not filter on the field "website".', static fn (): array => $pages->directory($viewer, ['website' => 'https://example.org']));
        self::assertThrown(InvalidProfile::class, 'The application declares no field "town".', static fn (): array => $pages->directory($viewer, ['town' => 'Laval']));
        self::assertThrown(InvalidProfile::class, 'is one of its 2 values', static fn (): array => $pages->directory($viewer, ['level' => 'guru']));
        self::assertThrown(InvalidProfile::class, 'A listing returns 1 to 100 rows', static fn (): array => $pages->directory($viewer, [], 101));
        self::assertThrown(InvalidProfile::class, 'A listing returns', static fn (): array => $pages->directory($viewer, [], 1, -1));
        self::assertThrown(InvalidProfile::class, 'A search of the directory combines 5 filters at most.', static fn (): array => $pages->directory($viewer, ['a' => 'x', 'b' => 'x', 'c' => 'x', 'd' => 'x', 'e' => 'x', 'f' => 'x']));
        self::assertThrown(InvalidProfile::class, 'The application declares no field "a".', static fn (): array => $pages->directory($viewer, ['a' => 'x', 'b' => 'x', 'c' => 'x', 'd' => 'x', 'e' => 'x']));
    }

    public function testThePersonOfAPublicProfile(): void
    {
        $this->world->repository->find('ana')?->markVerified(['https://blog.example/'], $this->world->clock->now());
        $url = Url::fromString('https://site.example/members/ana');

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => 'Ana',
            'url' => 'https://site.example/members/ana',
            'sameAs' => ['https://blog.example/'],
        ], $this->world->pages->personJsonLd('ana', $url));

        $this->world->profiles->changeBio('ana', 'Teacher.', Audience::Public);
        $this->world->profiles->changeLinks('ana', ['https://social.example/@ana'], Audience::Public);
        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => 'Ana',
            'url' => 'https://site.example/members/ana',
            'description' => 'Teacher.',
        ], $this->world->pages->personJsonLd('ana', $url));

        $this->world->profiles->changeAudience('ana', Audience::Members);
        self::assertNull($this->world->pages->personJsonLd('ana', $url));
        self::assertNull($this->world->pages->personJsonLd('ghost', $url));
    }

    public function testTheHistoryOfNames(): void
    {
        foreach (['Ana Lopes', 'Ana L.', 'Ana'] as $name) {
            $this->world->clock->sleep(1);
            $this->world->profiles->rename('ana', $name);
        }

        $names = static fn (array $changes): array => array_map(static fn (DisplayNameChange $change): string => $change->previous(), $changes);

        self::assertSame(['Ana L.', 'Ana Lopes', 'Ana'], $names($this->world->pages->nameHistory('ana', Viewer::moderator('mod'))));
        self::assertSame(['Ana L.'], $names($this->world->pages->nameHistory('ana', Viewer::moderator('mod'), 1)));
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator reads the names a member went by.', fn (): array => $this->world->pages->nameHistory('ana', Viewer::member('ana')));
        self::assertThrown(InvalidProfile::class, 'A listing', fn (): array => $this->world->pages->nameHistory('ana', Viewer::moderator('mod'), 0));
        self::assertThrown(InvalidProfile::class, 'A member', fn (): array => $this->world->pages->nameHistory('', Viewer::moderator('mod')));
    }

    public function testTheDefaultSizeOfAPage(): void
    {
        $world = new World(nameHistory: 25);

        foreach (range(1, 21) as $number) {
            $member = \sprintf('m%02d', $number);
            $world->profiles->create($member, 'Member '.$number, Audience::Public);
            $world->profiles->list($member, true);
        }

        self::assertCount(20, $world->pages->directory(Viewer::visitor()));

        foreach (range(1, 21) as $number) {
            $world->clock->sleep(1);
            $world->profiles->rename('m01', 'Name '.$number);
        }

        self::assertCount(20, $world->pages->nameHistory('m01', Viewer::moderator('mod')));
    }
}
