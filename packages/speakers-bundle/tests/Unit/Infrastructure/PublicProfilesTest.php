<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Profiles\PublicProfiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(PublicProfiles::class)]
final class PublicProfilesTest extends TestCase
{
    private Profiles $profiles;

    private ProfilePages $pages;

    #[Override]
    protected function setUp(): void
    {
        $repository = new InMemoryProfileRepository();
        $fields = new FieldDefinitions([]);
        $this->profiles = new Profiles($repository, $fields, new MockClock());
        $this->pages = new ProfilePages($repository, $fields, new OpenProfileAccess());
    }

    public function testTheProfileAsAVisitorReadsIt(): void
    {
        $this->profiles->create('ana', 'Ana', Audience::Public);
        $this->profiles->changeLinks('ana', ['https://example.org/ana', 'https://'.str_repeat('a', 60).'.'.str_repeat('b', 60).'.org/'], Audience::Public);
        $this->profiles->changePronouns('ana', 'she/her', Audience::Public);
        $this->profiles->changeBio('ana', 'Maps', Audience::Public);

        $links = [new ProfileLink('example.org', 'https://example.org/ana'), new ProfileLink(substr(str_repeat('a', 60).'.'.str_repeat('b', 60), 0, ProfileLink::MAX_LABEL), 'https://'.str_repeat('a', 60).'.'.str_repeat('b', 60).'.org/')];
        self::assertEquals(new SpeakerProfile('Ana', 'she/her', biography: 'Maps', links: $links), $this->read('ana'));

        $this->profiles->changePronouns('ana', 'she/her', Audience::Members);
        $this->profiles->changeBio('ana', 'Maps', Audience::Members);
        $this->profiles->changeLinks('ana', ['https://example.org/ana'], Audience::Members);
        self::assertEquals(new SpeakerProfile('Ana'), $this->read('ana'));

        $this->profiles->changeAudience('ana', Audience::Members);
        self::assertNull($this->read('ana'));
        $this->profiles->changeAudience('ana', Audience::Public);
        self::assertNotNull($this->read('ana'));
        $this->profiles->erase('ana');
        self::assertNull($this->read('ana'));
    }

    /**
     * The longest profile fits: a member is never refused as a speaker for what their profile accepts.
     */
    public function testTheLongestProfileFits(): void
    {
        $links = array_map(static fn (int $one): string => 'https://example.org/'.$one, range(1, Profile::MAX_LINKS));
        $this->profiles->create('ana', str_repeat('é', Identifier::MAX_DISPLAY_NAME_LENGTH), Audience::Public);
        $this->profiles->changeLinks('ana', $links, Audience::Public);
        $this->profiles->changePronouns('ana', str_repeat('é', Identifier::MAX_PRONOUNS_LENGTH), Audience::Public);
        $this->profiles->changeBio('ana', str_repeat('a', Identifier::MAX_BIO_LENGTH), Audience::Public);
        self::assertSame($links, array_map(static fn (ProfileLink $link): string => $link->url, $this->read('ana')->links ?? []));

        $this->profiles->rename('ana', "\u{00A0}");
        self::assertNull($this->read('ana'));
    }

    public function testAnAccountThatHasNoProfile(): void
    {
        $this->profiles->create('ana', 'Ana', Audience::Public);
        self::assertNull($this->read('ben'));
        self::assertNull($this->read(' '));
        self::assertNull($this->read('ana', 'group'));
        self::assertNull(new PublicProfiles($this->pages, 'member')->publicProfile(ResourceReference::of('user', 'ana')));
        self::assertNotNull(new PublicProfiles($this->pages, 'member')->publicProfile(ResourceReference::of('member', 'ana')));
    }

    private function read(string $id, string $kind = 'user'): ?SpeakerProfile
    {
        return new PublicProfiles($this->pages)->publicProfile(ResourceReference::of($kind, $id));
    }
}
