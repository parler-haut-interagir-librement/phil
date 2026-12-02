<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Profile::class)]
#[CoversClass(ProfileField::class)]
#[CoversClass(DisplayNameChange::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    public function testANewProfile(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00');
        $profile = new Profile('ana', ' Ana Lopes ', $at);

        self::assertSame('ana', $profile->member());
        self::assertSame('Ana Lopes', $profile->displayName());
        self::assertSame(Audience::Members, $profile->audience());
        self::assertFalse($profile->isListed());
        self::assertNull($profile->pronouns());
        self::assertSame(Audience::Members, $profile->pronounsAudience());
        self::assertNull($profile->bio());
        self::assertSame(Audience::Members, $profile->bioAudience());
        self::assertSame([], $profile->links());
        self::assertSame(Audience::Members, $profile->linksAudience());
        self::assertSame($at, $profile->createdAt());
        self::assertSame($at, $profile->updatedAt());
        self::assertSame(Audience::Public, new Profile('bo', 'Bo', $at, Audience::Public)->audience());
    }

    public function testAProfileChecksItsValues(): void
    {
        $at = new DateTimeImmutable();

        self::assertThrown(InvalidProfile::class, 'A member', static fn (): Profile => new Profile('', 'Ana', $at));
        self::assertThrown(InvalidProfile::class, 'A display name is 1 to 80 characters', static fn (): Profile => new Profile('ana', str_repeat('a', 81), $at));
        self::assertSame(str_repeat('a', 80), new Profile('ana', str_repeat('a', 80), $at)->displayName());
    }

    public function testARename(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2026-12-02');

        self::assertNull($profile->rename(' Ana ', $at));
        self::assertNotSame($at, $profile->updatedAt());
        self::assertSame('Ana', $profile->rename('Ana Lopes', $at));
        self::assertSame('Ana Lopes', $profile->displayName());
        self::assertSame($at, $profile->updatedAt());
        self::assertThrown(InvalidProfile::class, 'A display name', static fn (): ?string => $profile->rename('', $at));
    }

    public function testTheAudienceAndTheListing(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $first = new DateTimeImmutable('2026-12-02');
        $second = new DateTimeImmutable('2026-12-03');

        $profile->changeAudience(Audience::OnlyMe, $first);
        self::assertSame(Audience::OnlyMe, $profile->audience());
        self::assertSame($first, $profile->updatedAt());

        $profile->list(true, $second);
        self::assertTrue($profile->isListed());
        self::assertSame($second, $profile->updatedAt());

        $profile->list(false, $first);
        self::assertFalse($profile->isListed());
    }

    public function testThePronounsAndTheBio(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $first = new DateTimeImmutable('2026-12-02');
        $second = new DateTimeImmutable('2026-12-03');

        $profile->changePronouns(' she/her ', Audience::Public, $first);
        self::assertSame('she/her', $profile->pronouns());
        self::assertSame(Audience::Public, $profile->pronounsAudience());
        self::assertSame($first, $profile->updatedAt());

        $profile->changeBio(" Teacher.\r\nPlayer. ", Audience::OnlyMe, $second);
        self::assertSame("Teacher.\nPlayer.", $profile->bio());
        self::assertSame(Audience::OnlyMe, $profile->bioAudience());
        self::assertSame($second, $profile->updatedAt());

        $profile->changePronouns('  ', Audience::Members, $first);
        $profile->changeBio(null, Audience::Members, $first);
        self::assertNull($profile->pronouns());
        self::assertNull($profile->bio());
        $profile->changePronouns(null, Audience::Members, $first);
        $profile->changeBio(' ', Audience::Members, $first);
        self::assertNull($profile->pronouns());
        self::assertNull($profile->bio());

        self::assertThrown(InvalidProfile::class, 'A pronouns is 1 to 40 characters', static fn () => $profile->changePronouns(str_repeat('a', 41), Audience::Members, $first));
        self::assertThrown(InvalidProfile::class, 'A bio is 1 to 5000 bytes', static fn () => $profile->changeBio(str_repeat('a', 5001), Audience::Members, $first));
        $profile->changePronouns(str_repeat('a', 40), Audience::Members, $first);
        $profile->changeBio(str_repeat('a', 5000), Audience::Members, $first);
        self::assertSame(40, \strlen((string) $profile->pronouns()));
        self::assertSame(5000, \strlen((string) $profile->bio()));
    }

    public function testTheLinks(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2026-12-02 10:00:00+00:00');
        $later = new DateTimeImmutable('2026-12-03');

        $profile->changeLinks([' https://Example.org ', 'https://example.org/', 'https://social.example/@ana'], Audience::Public, $at);
        self::assertSame([
            ['url' => 'https://example.org/', 'verified_at' => null],
            ['url' => 'https://social.example/@ana', 'verified_at' => null],
        ], $profile->links());
        self::assertSame(Audience::Public, $profile->linksAudience());
        self::assertSame($at, $profile->updatedAt());

        $profile->markVerified(['https://social.example/@ana', 'https://other.example/'], $at);
        self::assertNull($profile->links()[0]['verified_at']);
        self::assertEquals($at, $profile->links()[1]['verified_at']);
        self::assertSame($at, $profile->updatedAt());

        $profile->changeLinks(['https://blog.example/', 'https://social.example/@ana'], Audience::Members, $later);
        self::assertSame('https://blog.example/', $profile->links()[0]['url']);
        self::assertNull($profile->links()[0]['verified_at']);
        self::assertEquals($at, $profile->links()[1]['verified_at']);
        self::assertSame(Audience::Members, $profile->linksAudience());

        $profile->markVerified([], $later);
        self::assertSame([null, null], array_column($profile->links(), 'verified_at'));

        $profile->changeLinks([], Audience::Members, $later);
        self::assertSame([], $profile->links());
    }

    public function testTheLinksAreChecked(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable();
        $ten = array_map(static fn (int $i): string => 'https://example.org/'.$i, range(1, 10));

        $profile->changeLinks($ten, Audience::Members, $at);
        self::assertCount(10, $profile->links());
        self::assertThrown(InvalidProfile::class, 'A profile shows 10 links at most.', static fn () => $profile->changeLinks([...$ten, 'https://example.org/11'], Audience::Members, $at));
        self::assertThrown(InvalidProfile::class, 'A link is a web address, http or https, on a public host.', static fn () => $profile->changeLinks(['ftp://example.org/'], Audience::Members, $at));
        self::assertThrown(InvalidProfile::class, 'A link is 255 characters at most.', static fn () => $profile->changeLinks(['https://example.org/'.str_repeat('a', 236)], Audience::Members, $at));
        $profile->changeLinks(['https://example.org/'.str_repeat('a', 235)], Audience::Members, $at);
        self::assertCount(1, $profile->links());
    }

    public function testATouch(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2026-12-05');
        $profile->touch($at);

        self::assertSame($at, $profile->updatedAt());
    }

    public function testAField(): void
    {
        $city = new FieldDefinition('city', FieldType::Line, 80, [], true);
        $field = new ProfileField('ana', $city, ' Trois-Rivières ', Audience::Public);

        self::assertSame('ana', $field->member());
        self::assertSame('city', $field->name());
        self::assertSame('Trois-Rivières', $field->value());
        self::assertSame('trois-rivières', $field->filterKey());
        self::assertSame(Audience::Public, $field->audience());

        $field->change($city, 'QUÉBEC', Audience::Members);
        self::assertSame('QUÉBEC', $field->value());
        self::assertSame('québec', $field->filterKey());
        self::assertSame(Audience::Members, $field->audience());

        $website = new FieldDefinition('website', FieldType::Url);
        $link = new ProfileField('ana', $website, 'https://example.org', Audience::Members);
        self::assertSame('https://example.org/', $link->value());
        self::assertNull($link->filterKey());

        $link->change($website, 'https://example.com', Audience::Public);
        self::assertNull($link->filterKey());
        self::assertSame('https://example.com/', $link->value());

        self::assertThrown(InvalidProfile::class, 'A member', static fn (): ProfileField => new ProfileField('a@b', $city, 'x', Audience::Members));
    }

    public function testANameChange(): void
    {
        $at = new DateTimeImmutable('2026-12-02');
        $change = new DisplayNameChange('01JKPXFX000000000000000001', 'ana', ' Ana ', $at);

        self::assertSame('01JKPXFX000000000000000001', $change->id());
        self::assertSame('ana', $change->member());
        self::assertSame('Ana', $change->previous());
        self::assertSame($at, $change->changedAt());
        self::assertThrown(InvalidProfile::class, 'ULID', static fn (): DisplayNameChange => new DisplayNameChange('x', 'ana', 'Ana', $at));
        self::assertThrown(InvalidProfile::class, 'A member', static fn (): DisplayNameChange => new DisplayNameChange('01JKPXFX000000000000000001', '', 'Ana', $at));
        self::assertThrown(InvalidProfile::class, 'A display name', static fn (): DisplayNameChange => new DisplayNameChange('01JKPXFX000000000000000001', 'ana', str_repeat('a', 81), $at));
    }
}
