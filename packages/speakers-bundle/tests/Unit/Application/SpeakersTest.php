<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\SpeakerErased;
use Phil\SpeakersBundle\Domain\Event\SpeakerUpdated;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Speakers::class)]
#[CoversClass(DoctrineSpeakerRepository::class)]
#[CoversClass(SpeakerUpdated::class)]
#[CoversClass(SpeakerErased::class)]
final class SpeakersTest extends TestCase
{
    use Refused;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
    }

    public function testASpeakerIsFoundAgain(): void
    {
        $speakers = $this->world->speakers;
        $account = ResourceReference::of('user', 'ana');
        $ana = $speakers->reuseOrCreate(new SpeakerProfile('Ana'), 'Ana@example.org', $account, 'fr');

        self::assertSame($ana->id, $speakers->reuseOrCreate(new SpeakerProfile('Other'), 'other@example.org', $account)->id);
        self::assertSame($ana->id, $speakers->reuseOrCreate(new SpeakerProfile('Other'), 'ANA@example.org')->id);
        self::assertSame($ana->id, $speakers->reuseOrCreate(new SpeakerProfile('Other'), 'ana@example.org', ResourceReference::of('user', 'unknown'))->id);
        self::assertSame(['Ana', 'fr'], [$speakers->get(strtoupper($ana->id))->name(), $speakers->get($ana->id)->locale()]);
        self::assertNotSame($ana->id, $speakers->reuseOrCreate(new SpeakerProfile('Nobody'))->id);
        self::assertSame(['SpeakerCreated', 'SpeakerCreated'], $this->world->heard());
        self::assertRefused(Refusal::Email, static fn (): Speaker => $speakers->reuseOrCreate(new SpeakerProfile('Other'), 'ana', $account));
    }

    public function testAnAddressAndAnAccountBelongToOneSpeaker(): void
    {
        $speakers = $this->world->speakers;
        $speakers->create(new SpeakerProfile('Ana'), 'ana@example.org', ResourceReference::of('user', 'ana'));

        $ben = $speakers->create(new SpeakerProfile('Ben'), 'ben@example.org', ResourceReference::of('user', 'Ana'));

        self::assertRefused(Refusal::EmailTaken, static fn (): Speaker => $speakers->create(new SpeakerProfile('Cleo'), 'ana@example.org'));
        self::assertRefused(Refusal::AccountTaken, static fn (): Speaker => $speakers->create(new SpeakerProfile('Cleo'), null, ResourceReference::of('user', 'ana')));
        self::assertRefused(Refusal::EmailTaken, static fn (): Speaker => $speakers->contact($ben->id, 'ana@example.org'));
        self::assertRefused(Refusal::AccountTaken, static fn (): Speaker => $speakers->contact($ben->id, null, ResourceReference::of('user', 'ana')));
        self::assertSame('ben@example.org', $speakers->get($ben->id)->email());

        $this->world->clock->modify('+1 day');
        $speakers->contact($ben->id, 'Benoit@example.org', ResourceReference::of('user', 'ben'), 'fr');
        $changed = $speakers->get($ben->id);
        self::assertSame(['benoit@example.org', 'user:ben', 'fr', '2027-03-02'], [$changed->email(), $changed->account()?->toString(), $changed->locale(), $changed->updatedAt()->format('Y-m-d')]);
        self::assertSame(['SpeakerCreated', 'SpeakerCreated', 'SpeakerUpdated'], $this->world->heard());
        self::assertEquals(new SpeakerUpdated($ben->id), $this->world->listeners->heard()[2]);
    }

    public function testTheProfileAndThePublicPageAreChanged(): void
    {
        $speakers = $this->world->speakers;
        $ana = $speakers->create(new SpeakerProfile('Ana'));
        $this->world->clock->modify('+1 day');

        self::assertSame('Anna', $speakers->revise($ana->id, new SpeakerProfile('Anna'))->name());
        self::assertFalse($speakers->get($ana->id)->isPublished());
        self::assertTrue($speakers->publish($ana->id, true)->isPublished());
        self::assertTrue($speakers->revise($ana->id, new SpeakerProfile('Annie'))->isPublished());
        self::assertFalse($speakers->revise($ana->id, new SpeakerProfile('Annie'), false)->isPublished());
        self::assertSame('2027-03-02', $speakers->get($ana->id)->updatedAt()->format('Y-m-d'));
        self::assertSame(['SpeakerCreated', 'SpeakerUpdated', 'SpeakerUpdated', 'SpeakerUpdated', 'SpeakerUpdated'], $this->world->heard());

        self::assertNotFound('speaker', static fn (): Speaker => $speakers->get('unknown'));
        self::assertNotFound('speaker', static fn (): Speaker => $speakers->revise('unknown', new SpeakerProfile('A')));
    }

    public function testTheSearchReadsTheTextAsItIs(): void
    {
        $speakers = $this->world->speakers;

        foreach (['Ana 100%', 'Ben_', 'Cleo!', 'Zoé'] as $name) {
            $speakers->create(new SpeakerProfile($name));
        }

        $names = static fn (string $text): array => array_map(static fn (Speaker $one): string => $one->name(), $speakers->search($text));
        self::assertSame(['Ana 100%', 'Ben_', 'Cleo!', 'Zoé'], $names(''));
        self::assertSame(['Ana 100%'], $names('%'));
        self::assertSame(['Ben_'], $names('_'));
        self::assertSame(['Cleo!'], $names('!'));
        self::assertSame(['Zoé'], $names('ZO'));
        self::assertSame([], $names("Ana\0"));
        self::assertSame([], $names("\xFF"));
        self::assertSame([], $names(str_repeat('a', 121)));
    }

    /**
     * The text searched is cut at the length of a name, in characters.
     */
    public function testASearchAsLongAsAName(): void
    {
        foreach (['a', 'b'] as $last) {
            $this->world->speakers->create(new SpeakerProfile(str_repeat('é', 119).$last));
        }

        self::assertSame([str_repeat('é', 119).'b'], array_map(static fn (Speaker $one): string => $one->name(), $this->world->speakers->search(str_repeat('é', 119).'b and more')));
    }

    public function testAHundredSpeakersAreFoundAtMost(): void
    {
        foreach (range(1, 101) as $number) {
            $this->world->speakerRows->add(new Speaker(\sprintf('0192d3a4-5b6c-7def-8123-%012d', $number), new SpeakerProfile(str_repeat('n', 120)), $this->world->clock->now()));
        }

        self::assertCount(100, $this->world->speakers->search());
        self::assertCount(100, $this->world->speakers->search(str_repeat('n', 130)));
    }

    public function testTheProfileOfAnAccountIsCopied(): void
    {
        $world = World::inMemory(new class implements MemberProfiles {
            #[Override]
            public function publicProfile(ResourceReference $account): ?SpeakerProfile
            {
                return 'ana' === $account->id ? new SpeakerProfile('Ana Lopes', 'she/her') : null;
            }
        });
        $ana = $world->speakers->create(new SpeakerProfile('Ana'), null, ResourceReference::of('user', 'ana'));
        $ben = $world->speakers->create(new SpeakerProfile('Ben'), null, ResourceReference::of('user', 'ben'));
        $cleo = $world->speakers->create(new SpeakerProfile('Cleo'));

        self::assertTrue($world->speakers->copyFromAccount($ana->id));
        self::assertFalse($world->speakers->copyFromAccount($ben->id));
        self::assertFalse($world->speakers->copyFromAccount($cleo->id));
        self::assertSame(['Ana Lopes', 'Ben', 'Cleo'], array_map(static fn (string $id): string => $world->speakers->get($id)->name(), [$ana->id, $ben->id, $cleo->id]));

        $alone = $this->world->speakers->create(new SpeakerProfile('Ana'), null, ResourceReference::of('user', 'ana'));
        self::assertFalse($this->world->speakers->copyFromAccount($alone->id));
    }

    public function testAnErasureLeavesTheTalkWithoutTheName(): void
    {
        $this->world->event();
        $this->world->event('autumn');

        $ana = $this->world->speaker('Ana', 'spring', 'autumn');
        $ben = $this->world->speaker('Ben', 'spring');
        $talk = $this->world->talk($ana->id, $ben->id);
        $tokens = [$this->world->token($ana->id), $this->world->token($ana->id, 'autumn')];
        $this->world->messages->send($talk->id, $ana->id, 'Hello', 'Come early.');
        $this->world->messages->send($talk->id, $ben->id, 'Hello', 'Come early.');
        $this->world->listeners->forget();

        self::assertTrue($this->world->speakers->erase(strtoupper($ana->id)));

        self::assertEquals([new SpeakerErased($ana->id)], $this->world->listeners->heard());
        self::assertSame([null, null], array_map($this->world->links->open(...), $tokens));
        self::assertSame([], $this->world->participationRows->ofSpeaker($ana->id));
        self::assertSame([$talk->id => [$ben->id]], $this->world->talkRows->speakers([$talk->id]));
        self::assertSame([], $this->world->messageRows->ofSpeaker($ana->id));
        self::assertCount(1, $this->world->messageRows->ofSpeaker($ben->id));
        self::assertNull($this->world->speakerRows->get($ana->id));
        self::assertFalse($this->world->speakers->erase($ana->id));
        self::assertFalse($this->world->speakers->erase("\0"));
        self::assertCount(1, $this->world->listeners->heard());
    }

    /**
     * An invitation of access-links outlives nothing of a speaker erased.
     */
    public function testAnErasureClosesTheInvitations(): void
    {
        $this->world->event();
        $ana = $this->world->speaker('Ana', 'spring');
        $invitation = $this->world->links->issue('spring', $ana->id)->invitation->id;

        $this->world->speakers->erase($ana->id);

        self::assertNotNull($this->world->invitations->get($invitation)?->revokedAt);
    }
}
