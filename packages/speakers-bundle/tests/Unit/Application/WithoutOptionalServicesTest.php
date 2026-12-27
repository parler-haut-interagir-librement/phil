<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The services of an application without an event dispatcher nor the links of the speakers.
 */
#[CoversClass(Speakers::class)]
#[CoversClass(SpeakerEvents::class)]
#[CoversClass(Talks::class)]
#[CoversClass(TalkSlides::class)]
#[CoversClass(AttendeeMessages::class)]
final class WithoutOptionalServicesTest extends TestCase
{
    public function testEveryChangeIsMade(): void
    {
        $world = World::inMemory();
        $world->event();

        $slides = new TalkSlides($world->talkRows, $world->storage, $world->clock);
        $speakers = new Speakers($world->speakerRows, $world->participationRows, $world->talkRows, $world->messageRows, $world->clock);
        $events = new SpeakerEvents($world->eventRows, $world->participationRows, $world->speakerRows, $world->talkRows, $world->clock, $slides);
        $talks = new Talks($world->talkRows, $world->eventRows, $world->participationRows, $slides);
        $messages = new AttendeeMessages($world->messageRows, $world->clock, $world->registrations, $world->bus);

        $ana = $speakers->create(new SpeakerProfile('Ana'))->id;
        $speakers->revise($ana, new SpeakerProfile('Ana Lopes'));
        $speakers->contact($ana, 'ana@example.org');
        $speakers->publish($ana, true);

        $events->invite('spring', $ana);
        $world->token($ana);
        $events->giveAvailability('spring', $ana, World::windows());
        $talk = $talks->create('spring', 'Maps', null, [$ana])->id;
        $talks->rewrite($talk, 'Atlas', null);
        $messages->send($talk, $ana, 'Hello', 'Come early.');
        $slides->remove($talk, $slides->addAddress($talk, 'Deck', 'https://example.org/deck')->id);
        $slides->remove($talk, $slides->addFile($talk, 'Deck', $world->file())->id);

        $world->removeFiles();

        self::assertSame(['Ana Lopes', 'ana@example.org', true, 'Atlas'], [$speakers->get($ana)->name(), $speakers->get($ana)->email(), $speakers->get($ana)->isPublished(), $talks->get($talk)->title()]);
        self::assertTrue($events->withdraw('spring', $ana));
        $events->invite('spring', $ana);
        self::assertSame([true, true, true], [$talks->remove($talk), $speakers->erase($ana), $events->remove('spring')]);
        self::assertSame([], $world->listeners->heard());
    }
}
