<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * A member's profile: the name they go by, their pronouns, their bio and their links, each shown to the audience the
 * member chooses, and whether the page appears in the directory. One per member; the fields the application declares
 * are rows of their own.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_profiles_profile_directory', columns: ['listed', 'sort_key'])]
final class Profile
{
    public const string TABLE = 'phil_profiles_profile';

    /** The most links one profile shows. */
    public const int MAX_LINKS = 10;

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'display_name', length: Identifier::MAX_DISPLAY_NAME_LENGTH)]
    private string $displayName;

    #[ORM\Column(name: 'sort_key', length: Identifier::MAX_SORT_KEY_LENGTH)]
    private string $sortKey;

    #[ORM\Column(name: 'audience', length: 16)]
    private string $audience;

    #[ORM\Column(name: 'listed')]
    private bool $listed = false;

    #[ORM\Column(name: 'pronouns', length: Identifier::MAX_PRONOUNS_LENGTH, nullable: true)]
    private ?string $pronouns = null;

    #[ORM\Column(name: 'pronouns_audience', length: 16)]
    private string $pronounsAudience;

    #[ORM\Column(name: 'bio', type: 'text', nullable: true)]
    private ?string $bio = null;

    #[ORM\Column(name: 'bio_audience', length: 16)]
    private string $bioAudience;

    /** @var list<array{url: string, verified_at: ?string}> */
    #[ORM\Column(name: 'links', type: 'json')]
    private array $links = [];

    #[ORM\Column(name: 'links_audience', length: 16)]
    private string $linksAudience;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        string $member,
        string $displayName,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt,
        Audience $audience = Audience::Members,
    ) {
        $this->member = Identifier::member($member);
        $this->displayName = $this->checkedName($displayName);
        $this->sortKey = Identifier::key($this->displayName, Identifier::MAX_SORT_KEY_LENGTH);
        $this->audience = $audience->value;
        $this->pronounsAudience = Audience::OnlyMe->value;
        $this->bioAudience = Audience::OnlyMe->value;
        $this->linksAudience = Audience::OnlyMe->value;
        $this->updatedAt = $createdAt;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }

    /**
     * The name changed; the name it replaces when it differs, null when it is the same.
     */
    public function rename(string $displayName, DateTimeImmutable $at): ?string
    {
        $displayName = $this->checkedName($displayName);

        if ($displayName === $this->displayName) {
            return null;
        }

        $previous = $this->displayName;
        $this->displayName = $displayName;
        $this->sortKey = Identifier::key($displayName, Identifier::MAX_SORT_KEY_LENGTH);
        $this->updatedAt = $at;

        return $previous;
    }

    public function audience(): Audience
    {
        return Audience::from($this->audience);
    }

    public function changeAudience(Audience $audience, DateTimeImmutable $at): void
    {
        $this->audience = $audience->value;
        $this->updatedAt = $at;
    }

    /**
     * Whether the page appears in the directory, by the member's choice; off until they turn it on.
     */
    public function isListed(): bool
    {
        return $this->listed;
    }

    public function list(bool $listed, DateTimeImmutable $at): void
    {
        $this->listed = $listed;
        $this->updatedAt = $at;
    }

    public function pronouns(): ?string
    {
        return $this->pronouns;
    }

    public function pronounsAudience(): Audience
    {
        return Audience::from($this->pronounsAudience);
    }

    public function changePronouns(?string $pronouns, Audience $audience, DateTimeImmutable $at): void
    {
        $this->pronouns = null === $pronouns || '' === trim($pronouns) ? null : Identifier::line($pronouns, Identifier::MAX_PRONOUNS_LENGTH, 'pronouns');
        $this->pronounsAudience = $audience->value;
        $this->updatedAt = $at;
    }

    public function bio(): ?string
    {
        return $this->bio;
    }

    public function bioAudience(): Audience
    {
        return Audience::from($this->bioAudience);
    }

    public function changeBio(?string $bio, Audience $audience, DateTimeImmutable $at): void
    {
        $this->bio = null === $bio || '' === trim($bio) ? null : Identifier::text($bio, Identifier::MAX_BIO_LENGTH, 'bio');
        $this->bioAudience = $audience->value;
        $this->updatedAt = $at;
    }

    /**
     * The links, in the member's order, each with the moment its page was found to link back, or null.
     *
     * @return list<array{url: string, verified_at: ?DateTimeImmutable}>
     */
    public function links(): array
    {
        return array_map(
            static fn (array $link): array => ['url' => $link['url'], 'verified_at' => null === $link['verified_at'] ? null : new DateTimeImmutable($link['verified_at'])],
            $this->links,
        );
    }

    public function linksAudience(): Audience
    {
        return Audience::from($this->linksAudience);
    }

    /**
     * The links replaced: each a web address read by phil/url, at most ten, without duplicates. A link kept keeps its
     * verification; a new one waits for the next.
     *
     * @param list<string> $urls
     */
    public function changeLinks(array $urls, Audience $audience, DateTimeImmutable $at): void
    {
        $verified = array_column($this->links, 'verified_at', 'url');
        $links = [];

        foreach ($urls as $text) {
            try {
                $url = Url::fromString($text)->toString();
            } catch (InvalidUrl) {
                throw InvalidProfile::because('A link is a web address, http or https, on a public host.');
            }

            if (\strlen($url) > Identifier::MAX_LINE_LENGTH) {
                throw InvalidProfile::because(\sprintf('A link is %d characters at most.', Identifier::MAX_LINE_LENGTH));
            }

            $links[$url] = ['url' => $url, 'verified_at' => $verified[$url] ?? null];
        }

        if (\count($links) > self::MAX_LINKS) {
            throw InvalidProfile::because(\sprintf('A profile shows %d links at most.', self::MAX_LINKS));
        }

        $this->links = array_values($links);
        $this->linksAudience = $audience->value;
        $this->updatedAt = $at;
    }

    /**
     * The links whose page links back marked verified at the moment given; the others lose their mark.
     *
     * @param list<string> $verified the canonical addresses found to link back
     */
    public function markVerified(array $verified, DateTimeImmutable $at): void
    {
        $this->links = array_map(
            static fn (array $link): array => ['url' => $link['url'], 'verified_at' => \in_array($link['url'], $verified, true) ? $at->format(\DATE_ATOM) : null],
            $this->links,
        );
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Marks the profile changed by a field of its own.
     */
    public function touch(DateTimeImmutable $at): void
    {
        $this->updatedAt = $at;
    }

    private function checkedName(string $displayName): string
    {
        return Identifier::line($displayName, Identifier::MAX_DISPLAY_NAME_LENGTH, 'display name');
    }
}
