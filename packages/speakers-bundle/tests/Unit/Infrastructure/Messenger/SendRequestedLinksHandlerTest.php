<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Messenger;

use Phil\SpeakersBundle\Application\Message\SendRequestedLinks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendRequestedLinksHandler;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SendRequestedLinksHandler::class)]
final class SendRequestedLinksHandlerTest extends TestCase
{
    /**
     * A link for each event whose link opens now, and nothing the organisers did not give, or took back.
     */
    public function testOnlyTheLinksThatOpenAreSentAgain(): void
    {
        $world = World::inMemory();
        $events = ['never', 'revoked', 'one', 'two'];
        array_map($world->event(...), $events);
        $ana = $world->speaker('Ana', ...$events)->id;
        $world->token($world->speaker('Ben', 'one')->id, 'one');
        array_map(static fn (string $event): string => $world->token($ana, $event), ['revoked', 'one', 'two']);
        $world->links->revoke('revoked', $ana);

        $handler = new SendRequestedLinksHandler($world->speakerRows, $world->participationRows, $world->links, $world->bus);
        $handler(new SendRequestedLinks('nobody@example.org'));
        $handler(new SendRequestedLinks('ana@example.org'));
        self::assertEquals([new SendSpeakerLink((string) $world->participationRows->of('one', $ana)?->id), new SendSpeakerLink((string) $world->participationRows->of('two', $ana)?->id)], $world->bus->messages);

        $world->clock->modify('+1 year');
        $world->bus->messages = [];
        $handler(new SendRequestedLinks('ana@example.org'));
        self::assertSame([], $world->bus->messages);
    }
}
