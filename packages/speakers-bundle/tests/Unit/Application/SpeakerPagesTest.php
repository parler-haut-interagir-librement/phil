<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\View\ProgrammeSpeaker;
use Phil\SpeakersBundle\Application\View\PublicTalk;
use Phil\SpeakersBundle\Application\View\SpeakerPage;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpeakerPages::class)]
#[CoversClass(SpeakerPage::class)]
#[CoversClass(PublicTalk::class)]
#[CoversClass(ProgrammeSpeaker::class)]
final class SpeakerPagesTest extends TestCase
{
    private World $world;

    private string $ana;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->ana = $this->world->speaker('Ana', 'spring')->id;
    }

    public function testThePageOfASpeakerWhoAskedForOne(): void
    {
        self::assertNull($this->world->pages->page($this->ana));
        self::assertNull($this->world->pages->page('unknown'));
        $this->world->speakers->publish($this->ana, true);
        self::assertSame([], $this->world->pages->page($this->ana)?->talks);

        $this->world->events->save('autumn', 'Autumn Days', 'Europe/Paris', World::moment('2027-10-10 09:00', 'Europe/Paris'), World::moment('2027-10-11 18:00', 'Europe/Paris'));
        $this->world->events->invite('autumn', $this->ana);

        $spring = $this->world->talk($this->ana);
        $autumn = $this->world->talks->create('autumn', 'Maps again', 'By hand', [$this->ana]);
        $this->world->talks->schedule($autumn->id, World::span('2027-10-10 10:00', '2027-10-10 11:00'), 'Room A');
        $this->world->talks->create('spring', 'A draft', null, [$this->ana]);

        $untimed = $this->world->talks->create('spring', 'Without a time', null, [$this->ana]);

        foreach ([$autumn, $untimed] as $talk) {
            $this->world->talks->publish($talk->id, true);
        }

        $this->world->slides->addAddress($spring->id, 'Kept', 'https://example.org/kept');
        $open = $this->world->slides->addAddress($spring->id, 'Open', 'https://example.org/open', SlidesAudience::Everyone);
        $page = $this->world->pages->page(strtoupper($this->ana));

        self::assertInstanceOf(SpeakerPage::class, $page);
        self::assertSame([$this->ana, 'Ana'], [$page->id, $page->profile->name]);
        self::assertSame([$autumn->id, $spring->id, $untimed->id], array_map(static fn (PublicTalk $talk): string => $talk->id, $page->talks));
        self::assertSame(['Maps again', 'By hand', 'Autumn Days', '2027-10-10 16:00 Europe/Paris'], [$page->talks[0]->title, $page->talks[0]->description, $page->talks[0]->event, $page->talks[0]->interval?->start->format('Y-m-d H:i e')]);
        self::assertSame([[], [$open->id], []], array_map(static fn (PublicTalk $talk): array => array_map(static fn (Slides $one): string => $one->id, $talk->slides), $page->talks));

        // A talk whose event went by another way is not shown.
        $this->world->connection->executeStatement("DELETE FROM phil_speakers_event WHERE id = 'spring'");
        self::assertCount(1, $this->world->pages->page($this->ana)->talks ?? []);
    }

    public function testTheSpeakersOfAProgramme(): void
    {
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->speakers->revise($this->ana, new SpeakerProfile('Ana Lopes', 'she/her', 'Cartographer', 'Everywhere'), true);
        $this->world->speakers->revise($ben, new SpeakerProfile('Ben', biography: 'His own'));
        $this->world->events->writeBiography('spring', $this->ana, 'Here');

        $talk = $this->world->talk($ben, $this->ana)->id;
        $alone = $this->world->talk()->id;
        $draft = $this->world->talks->create('spring', 'A draft', null, [$this->ana])->id;
        $this->world->event('autumn');
        $this->world->events->invite('autumn', $this->ana);

        $elsewhere = $this->world->talks->publish($this->world->talks->create('autumn', 'Maps', null, [$this->ana])->id, true)->id;

        self::assertEquals([
            $talk => [new ProgrammeSpeaker($ben, 'Ben', null, null, 'His own', false), new ProgrammeSpeaker($this->ana, 'Ana Lopes', 'she/her', 'Cartographer', 'Here', true)],
            $elsewhere => [new ProgrammeSpeaker($this->ana, 'Ana Lopes', 'she/her', 'Cartographer', 'Everywhere', true)],
        ], $this->world->pages->programme([$talk, $alone, $draft, $elsewhere, 'unknown']));
        self::assertSame([], $this->world->pages->programme([]));

        // A participation whose row went by another way: the biography is the one of the profile.
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_participation');
        self::assertSame(['His own', 'Everywhere'], array_map(static fn (ProgrammeSpeaker $one): ?string => $one->biography, $this->world->pages->programme([$talk])[$talk]));

        // A speaker whose row went by another way is not named.
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_speaker WHERE id = ?', [$ben]);
        self::assertSame(['Ana Lopes'], array_map(static fn (ProgrammeSpeaker $one): string => $one->name, $this->world->pages->programme([$talk])[$talk]));
    }
}
