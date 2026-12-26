<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

/**
 * A speaker the organisers manage, with or without an account: one row for all the events they speak at, so that their
 * profile and biography are written once.
 *
 * The address is where their personal link is sent; only an organiser changes it, never the holder of a link. Their
 * public page exists once they ask for it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_speakers_speaker_email', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'phil_speakers_speaker_account', columns: ['account'])]
#[ORM\Index(name: 'phil_speakers_speaker_name', columns: ['name'])]
final class Speaker
{
    public const string TABLE = 'phil_speakers_speaker';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'name', length: Text::MAX_NAME)]
    private string $name;

    #[ORM\Column(name: 'pronouns', length: SpeakerProfile::MAX_PRONOUNS, nullable: true)]
    private ?string $pronouns = null;

    #[ORM\Column(name: 'headline', length: SpeakerProfile::MAX_HEADLINE, nullable: true)]
    private ?string $headline = null;

    #[ORM\Column(name: 'biography', type: 'text', nullable: true)]
    private ?string $biography = null;

    /** @var list<array{label: string, url: string}> */
    #[ORM\Column(name: 'links', type: 'json')]
    private array $links = [];

    #[ORM\Column(name: 'email', length: 254, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(name: 'account', length: 320, nullable: true)]
    private ?string $account = null;

    #[ORM\Column(name: 'locale', length: Text::MAX_LOCALE, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column(name: 'published', type: 'boolean')]
    private bool $published = false;

    #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, SpeakerProfile $profile, DateTimeImmutable $now, ?string $email = null, ?ResourceReference $account = null, ?string $locale = null)
    {
        $this->id = Text::uuid($id);
        $this->createdAt = Text::utc($now);
        $this->updatedAt = Text::utc($now);
        $this->contact($email, $account, $locale, $now);
        $this->revise($profile, $now);
    }

    /**
     * The address as kept, in lower case with its domain in ASCII, so that one person is found again under it; `null`
     * when none is given.
     *
     * @throws InputRefused
     */
    public static function address(?string $email): ?string
    {
        if ('' === trim((string) $email)) {
            return null;
        }

        try {
            $address = strtolower(EmailAddress::parse(trim((string) $email))->toAscii());
        } catch (InvalidEmailAddress) {
            throw InputRefused::because(Refusal::Email);
        }

        return \strlen($address) <= 254 ? $address : throw InputRefused::because(Refusal::Email);
    }

    public function revise(SpeakerProfile $profile, DateTimeImmutable $now): void
    {
        $this->name = $profile->name;
        $this->pronouns = $profile->pronouns;
        $this->headline = $profile->headline;
        $this->biography = $profile->biography;
        $this->links = array_map(static fn (ProfileLink $link): array => ['label' => $link->label, 'url' => $link->url], $profile->links);
        $this->updatedAt = Text::utc($now);
    }

    /**
     * How the speaker is reached: their address, their account, the language they are written to in.
     *
     * @throws InputRefused
     */
    public function contact(?string $email, ?ResourceReference $account, ?string $locale, DateTimeImmutable $now): void
    {
        $address = self::address($email);
        $this->locale = Text::locale($locale);
        $this->email = $address;
        $this->account = $account?->toString();
        $this->updatedAt = Text::utc($now);
    }

    /**
     * Opens or closes the speaker's public page.
     */
    public function publish(bool $published, DateTimeImmutable $now): void
    {
        $this->published = $published;
        $this->updatedAt = Text::utc($now);
    }

    public function profile(): SpeakerProfile
    {
        return new SpeakerProfile($this->name, $this->pronouns, $this->headline, $this->biography, array_map(static fn (array $link): ProfileLink => new ProfileLink($link['label'], $link['url']), $this->links));
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function account(): ?ResourceReference
    {
        return null === $this->account ? null : ResourceReference::fromString($this->account);
    }

    public function locale(): ?string
    {
        return $this->locale;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
