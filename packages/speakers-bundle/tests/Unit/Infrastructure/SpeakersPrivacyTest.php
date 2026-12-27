<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Privacy\SpeakersPrivacy;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpeakersPrivacy::class)]
final class SpeakersPrivacyTest extends TestCase
{
    private World $world;

    private SpeakersPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->privacy = $this->privacy();
    }

    public function testEverythingKeptOnASpeaker(): void
    {
        $profile = new SpeakerProfile('Ana', 'she/her', 'Cartographer', 'Maps', [new ProfileLink('Site', 'https://example.org/')]);
        $ana = $this->world->speakers->create($profile, 'ana@example.org', ResourceReference::of('user', 'ana'), 'fr')->id;
        $this->world->events->invite('spring', $ana);
        $this->world->events->writeBiography('spring', $ana, 'Here');
        $this->world->events->giveAvailability('spring', $ana, World::windows('2027-04-10 09:00', '2027-04-10 12:00'));
        $this->world->event('autumn');
        $this->world->clock->sleep(60);
        $this->world->events->invite('autumn', $ana);
        $this->world->speakers->publish($ana, true);

        $talk = $this->world->talk($ana)->id;
        $this->world->messages->send($talk, $ana, 'Hello', 'Come early.');
        $this->world->registrations->people = [new Attendee('ana', 'Ana')];
        $this->world->clock->modify('2027-04-10 15:00');
        $this->world->feedback->give($talk, 'ana', 4, 'Clear', 'A.');

        $expected = [
            'speaker' => [
                'name' => 'Ana',
                'pronouns' => 'she/her',
                'headline' => 'Cartographer',
                'biography' => 'Maps',
                'links' => [['label' => 'Site', 'url' => 'https://example.org/']],
                'email' => 'ana@example.org',
                'account' => 'user:ana',
                'locale' => 'fr',
                'public_page' => true,
                'created_at' => '2027-03-01T12:00:00+00:00',
                'updated_at' => '2027-03-01T12:01:00+00:00',
                'events' => [
                    ['event' => 'spring', 'biography' => 'Here', 'added_at' => '2027-03-01T12:00:00+00:00', 'availability' => [['2027-04-10T13:00:00+00:00', '2027-04-10T16:00:00+00:00']]],
                    ['event' => 'autumn', 'biography' => null, 'added_at' => '2027-03-01T12:01:00+00:00', 'availability' => []],
                ],
                'talks' => [['event' => 'spring', 'title' => 'Maps', 'description' => null]],
                'messages' => [['talk' => $talk, 'subject' => 'Hello', 'body' => 'Come early.', 'sent_at' => '2027-03-01T12:01:00+00:00']],
            ],
            'feedback' => [['talk' => $talk, 'rating' => 4, 'comment' => 'Clear', 'signature' => 'A.', 'given_at' => '2027-04-10T15:00:00+00:00']],
        ];
        self::assertSame($expected, $this->privacy->export(DataSubject::fromString('ana')));
        self::assertSame(['speaker' => $expected['speaker']], $this->privacy->export(DataSubject::fromString('Ana@Example.org')));
        self::assertSame(['feedback' => $expected['feedback']], $this->privacy(accountKind: 'member')->export(DataSubject::fromString('ana')));
        self::assertSame(['speaker'], array_keys($this->privacy(withFeedback: false)->export(DataSubject::fromString('ana'))));

        // The account comes before the address, which may be the one of somebody else.
        $this->world->speakers->create(new SpeakerProfile('Zoé'), 'zoe@example.org');
        $this->world->speakers->create(new SpeakerProfile('Member'), null, ResourceReference::of('user', 'zoe@example.org'));
        self::assertSame([['Member', 'user:zoe@example.org'], ['Zoé', null]], array_map(function (string $kind): array {
            $speaker = $this->privacy(accountKind: $kind)->export(DataSubject::fromString('zoe@example.org'))['speaker'] ?? [];
            self::assertIsArray($speaker);

            return [$speaker['name'] ?? null, $speaker['account'] ?? null];
        }, ['user', 'member']));

        foreach (['ANA', 'nobody', 'nobody@example.org', '@'] as $other) {
            self::assertSame([], $this->privacy->export(DataSubject::fromString($other)));
        }
    }

    public function testNothingIsLeftOfAPersonErased(): void
    {
        $ana = $this->world->speakers->create(new SpeakerProfile('Ana'), 'ana@example.org', ResourceReference::of('user', 'ana'))->id;
        $ben = $this->world->speaker('Ben', 'spring')->id;
        $this->world->events->invite('spring', $ana);
        $talk = $this->world->talk($ana, $ben)->id;
        $received = $this->world->messages->send($talk, $ben, 'Hello', 'Come early.')->id;
        $this->world->messages->send($talk, $ana, 'Mine', 'Mine.');
        $this->world->messageRows->claim($received, 'ana', $this->world->clock->now());
        $this->world->messageRows->claim($received, 'zoe', $this->world->clock->now());
        $this->world->registrations->people = [new Attendee('ana', 'Ana'), new Attendee('zoe', 'Zoé')];
        $this->world->clock->modify('2027-04-10 15:00');
        $this->world->feedback->give($talk, 'ana', 4);
        $this->world->feedback->give($talk, 'zoe', 5);

        $report = $this->privacy->erase(DataSubject::fromString('ana'));
        self::assertSame(['speakers', array_fill_keys(['phil_speakers_speaker', 'phil_speakers_participation', 'phil_speakers_talk_speaker', 'phil_speakers_message', 'phil_speakers_delivery', 'phil_speakers_feedback'], ErasureEffect::Deleted)], [$report->module->value, $report->effects]);
        self::assertSame('speakers', $this->privacy->module()->value);
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ana')));
        self::assertSame([[$talk => [$ben]], 'Maps'], [$this->world->talkRows->speakers([$talk]), $this->world->talks->get($talk)->title()]);
        self::assertSame([1, 1, 1, 1], array_map($this->world->count(...), ['phil_speakers_message', 'phil_speakers_delivery', 'phil_speakers_feedback', 'phil_speakers_participation']));
        self::assertFalse($this->world->messageRows->claim($received, 'zoe', $this->world->clock->now()));

        // A person of whom nothing is kept, then one without the feedback installed.
        $this->privacy->erase(DataSubject::fromString('nobody'));
        $this->privacy(withFeedback: false)->erase(DataSubject::fromString('ben@example.org'));
        self::assertSame([[], 1], [$this->world->speakerRows->search('', 10), $this->world->count('phil_speakers_feedback')]);
    }

    private function privacy(bool $withFeedback = true, string $accountKind = 'user'): SpeakersPrivacy
    {
        return new SpeakersPrivacy($this->world->speakers, $this->world->speakerRows, $this->world->participationRows, $this->world->talkRows, $this->world->messageRows, $withFeedback ? $this->world->feedback : null, $accountKind);
    }
}
