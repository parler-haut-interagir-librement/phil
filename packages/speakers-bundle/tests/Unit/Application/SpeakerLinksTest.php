<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use LogicException;
use Override;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\IssuedLink;
use Phil\AccessLinks\TokenHasher;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpeakerLinks::class)]
final class SpeakerLinksTest extends TestCase
{
    use Refused;

    private World $world;

    private string $ana;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->ana = $this->world->speaker('Ana', 'spring')->id;
    }

    public function testALinkOpensTheSpaceOfOneSpeakerUntilLongAfterTheEvent(): void
    {
        $issued = $this->world->links->issue('spring', strtoupper($this->ana));

        self::assertSame('https://example.org/speakers/space?token='.$issued->token, $issued->url->toString());
        self::assertSame('2027-07-10 18:00', $issued->invitation->expiresAt->setTimezone(World::moment('now')->getTimezone())->format('Y-m-d H:i'));
        self::assertSame('speakers:spring', $issued->invitation->campaign);
        self::assertStringNotContainsString($this->ana, $issued->invitation->recipient);
        self::assertSame($this->ana, $this->world->links->open($issued->token)?->speaker);
        self::assertNull($this->world->links->open('unknown'));

        $this->world->clock->modify('2027-07-10 21:59:59');
        self::assertNotNull($this->world->links->open($issued->token));
        $this->world->clock->modify('2027-07-10 22:00:00');
        self::assertNull($this->world->links->open($issued->token));
    }

    public function testEveryLinkIssuedKeepsOpeningUntilTheSixteenAreUsedUp(): void
    {
        $issued = array_map(fn (): IssuedLink => $this->world->links->issue('spring', $this->ana), range(1, 16));
        self::assertCount(1, array_unique(array_map(static fn (IssuedLink $one): string => $one->invitation->id, $issued)));
        self::assertNotNull($this->world->links->open($issued[0]->token));

        $next = $this->world->links->issue('spring', $this->ana);
        self::assertNotSame($issued[0]->invitation->id, $next->invitation->id);
        self::assertNull($this->world->links->open($issued[15]->token));
        self::assertSame($this->ana, $this->world->links->open($next->token)?->speaker);
    }

    public function testALinkAfterARevocation(): void
    {
        self::assertFalse($this->world->links->revoke('spring', $this->ana));
        $token = $this->world->token($this->ana);

        self::assertTrue($this->world->links->revoke('spring', $this->ana));
        self::assertNull($this->world->links->open($token));
        self::assertFalse($this->world->links->revoke('autumn', $this->ana));
        self::assertFalse($this->world->links->revokeInvitation(str_repeat('0', 32)));

        $again = $this->world->token($this->ana);
        self::assertNotNull($this->world->links->open($again));
        self::assertNull($this->world->links->open($token));
        self::assertTrue($this->world->links->close($this->world->events->participations('spring')[0]));
        self::assertNull($this->world->links->open($again));
    }

    /**
     * An event put off by a year: a link sent again opens until it is over, and the one sent before closes.
     */
    public function testALinkIssuedAfterTheEventWasPutOff(): void
    {
        $before = $this->world->token($this->ana);
        $this->world->events->save('spring', 'Spring', 'America/Toronto', World::moment('2028-04-10 09:00'), World::moment('2028-04-11 18:00'));
        $after = $this->world->token($this->ana);

        self::assertNull($this->world->links->open($before));
        $this->world->clock->modify('2028-05-01');
        self::assertNotNull($this->world->links->open($after));
    }

    public function testAPostponementTheLinksOutliveKeepsThem(): void
    {
        $before = $this->world->links->issue('spring', $this->ana);
        // To the very instant they expire.
        $end = $before->invitation->expiresAt;
        $this->world->events->save('spring', 'Spring', 'America/Toronto', $end->modify('-1 day'), $end);
        self::assertSame($before->invitation->id, $this->world->links->issue('spring', $this->ana)->invitation->id);

        $this->world->events->save('spring', 'Spring', 'America/Toronto', $end->modify('-1 day'), $end->modify('+1 second'));
        self::assertNotSame($before->invitation->id, $this->world->links->issue('spring', $this->ana)->invitation->id);
    }

    public function testALinkOnceTheEventIsOver(): void
    {
        $this->world->token($this->ana);
        $this->world->clock->modify('2028-01-01 00:00');

        $issued = $this->world->links->issue('spring', $this->ana);

        self::assertNotNull($this->world->links->open($issued->token));
        self::assertSame('2028-03-31', $issued->invitation->expiresAt->format('Y-m-d'));
    }

    /**
     * Two links issued at once: the invitation written first stays, with a link for each request.
     */
    public function testTwoLinksAtOnceShareOneInvitation(): void
    {
        $read = $this->world->participationRows->of('spring', $this->ana);
        self::assertInstanceOf(Participation::class, $read);
        $late = clone $read;
        $first = $this->world->links->issue('spring', $this->ana);
        $second = $this->world->links->issueTo($late);

        self::assertSame($first->invitation->id, $second->invitation->id);
        self::assertNotSame($first->token, $second->token);
        self::assertNotNull($this->world->links->open($first->token));
        self::assertNotNull($this->world->links->open($second->token));
        self::assertSame(1, $this->world->count(DbalInvitationStore::INVITATION_TABLE.' WHERE revoked_at IS NULL'));
    }

    public function testNobodyWhoIsNotInvitedHasALink(): void
    {
        self::assertNotFound('participation', fn (): IssuedLink => $this->world->links->issue('autumn', $this->ana));
        self::assertNotFound('participation', fn () => $this->world->links->send('spring', 'unknown'));
        $participation = $this->world->events->participations('spring')[0];
        $this->world->events->remove('spring');
        self::assertNotFound('event', fn (): IssuedLink => $this->world->links->issueTo($participation));
    }

    public function testALinkIsSentThroughTheBus(): void
    {
        $this->world->links->send('spring', $this->ana);
        self::assertEquals([new SendSpeakerLink($this->world->events->participations('spring')[0]->id)], $this->world->bus->messages);

        $this->expectExceptionObject(new LogicException('Sending a link needs symfony/messenger, symfony/mailer and symfony/translation.'));
        new SpeakerLinks(new AccessLinks($this->world->invitations, new TokenHasher(World::KEY), $this->world->format, $this->world->clock), $this->world->participationRows, $this->world->eventRows, $this->world->clock)->send('spring', $this->ana);
    }
}
