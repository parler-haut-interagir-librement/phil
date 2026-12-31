<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\AudioFile;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;

/**
 * An episode of a podcast. Listeners' applications know it by the `guid` of the feed, which never changes: its
 * identifier, or the `guid` it had where it was imported from. It is out once its publication date has come; without a
 * date, it is a draft.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_podcast_episode_slug', columns: ['podcast_id', 'slug'])]
#[ORM\Index(name: 'phil_podcast_episode_published', columns: ['podcast_id', 'published_at'])]
final class Episode
{
    public const string TABLE = 'phil_podcast_episode';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'podcast_id', length: 36, options: ['fixed' => true])]
    public readonly string $podcast;

    /** The `guid` it came with, exactly as written there; null when it is the identifier. */
    #[ORM\Column(name: 'guid', type: 'text', length: 65_535, nullable: true)]
    private readonly ?string $importedGuid;

    #[ORM\Column(name: 'slug', length: Text::MAX_SLUG)]
    public readonly string $slug;

    #[ORM\Column(name: 'title', length: EpisodeDetails::MAX_TITLE)]
    private string $title;

    #[ORM\Column(name: 'notes', type: 'text', length: 16_777_215, nullable: true)]
    private ?string $notes;

    #[ORM\Column(name: 'rich_notes', type: 'text', length: 16_777_215, nullable: true)]
    private ?string $richNotes;

    #[ORM\Column(name: 'type', length: 16, enumType: EpisodeType::class)]
    private EpisodeType $type;

    #[ORM\Column(name: 'season', type: 'integer', nullable: true)]
    private ?int $season;

    #[ORM\Column(name: 'number', type: 'integer', nullable: true)]
    private ?int $number;

    #[ORM\Column(name: 'explicit_content', type: 'boolean', nullable: true)]
    private ?bool $explicit;

    #[ORM\Column(name: 'image', length: 2048, nullable: true)]
    private ?string $image;

    /** @var list<array{name: string, role: string, group: string, url: string|null, image: string|null}> */
    #[ORM\Column(name: 'persons', type: 'json')]
    private array $persons;

    #[ORM\Column(name: 'audience', length: 16, enumType: Audience::class)]
    private Audience $audience;

    #[ORM\Column(name: 'audio_format', length: 8, nullable: true, enumType: AudioFormat::class)]
    private ?AudioFormat $audioFormat = null;

    #[ORM\Column(name: 'audio_bytes', type: 'bigint', nullable: true)]
    private int|string|null $audioBytes = null;

    #[ORM\Column(name: 'audio_duration', type: 'integer', nullable: true)]
    private ?int $audioDuration = null;

    #[ORM\Column(name: 'audio_key', length: 128, nullable: true)]
    private ?string $audioKey = null;

    #[ORM\Column(name: 'audio_url', length: 2048, nullable: true)]
    private ?string $audioUrl = null;

    #[ORM\Column(name: 'published_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $publishedAt = null;

    /** When it was, or will be, out for the first time; a later withdrawal leaves it. */
    #[ORM\Column(name: 'first_published_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $firstPublishedAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * @param string|null $guid the `guid` of an episode imported from another feed; the identifier when null
     *
     * @throws InputRefused
     */
    public function __construct(string $id, string $podcast, string $slug, EpisodeDetails $details, DateTimeImmutable $now, ?string $guid = null)
    {
        $this->id = Text::uuid($id);
        $this->podcast = Text::uuid($podcast);
        $this->slug = Text::slug($slug);
        $this->importedGuid = null === $guid ? null : Text::guid($guid);
        $this->describe($details, $now);
    }

    /**
     * @throws InputRefused when it goes to the subscribers while its audio is elsewhere, open to whoever has the address
     */
    public function describe(EpisodeDetails $details, DateTimeImmutable $now): void
    {
        $this->checkReach($details->audience, $this->audioUrl);
        $this->title = $details->title;
        $this->notes = $details->notes;
        $this->richNotes = $details->richNotes;
        $this->type = $details->type;
        $this->season = $details->season;
        $this->number = $details->number;
        $this->explicit = $details->explicit;
        $this->image = $details->image;
        $this->persons = PersonRecord::toRows($details->persons);
        $this->audience = $details->audience;
        $this->updatedAt = Text::utc($now);
    }

    public function details(): EpisodeDetails
    {
        $details = new EpisodeDetails(
            $this->title,
            $this->notes,
            $this->type,
            $this->season,
            $this->number,
            $this->explicit,
            $this->image,
            PersonRecord::fromRows($this->persons),
            $this->audience,
        );

        return null === $this->richNotes ? $details : $details->withKeptRichNotes($this->richNotes);
    }

    /**
     * @throws InputRefused when the episode is for the subscribers and the audio is elsewhere
     */
    public function record(AudioFile $audio, DateTimeImmutable $now): void
    {
        $this->checkReach($this->audience, $audio->url);
        $this->audioFormat = $audio->format;
        $this->audioBytes = $audio->bytes;
        $this->audioDuration = $audio->duration;
        $this->audioKey = $audio->key;
        $this->audioUrl = $audio->url;
        $this->updatedAt = Text::utc($now);
    }

    public function audio(): ?AudioFile
    {
        if (!$this->audioFormat instanceof AudioFormat) {
            return null;
        }

        return null === $this->audioKey
            ? AudioFile::elsewhere((string) $this->audioUrl, $this->audioFormat, (int) $this->audioBytes, (int) $this->audioDuration)
            : AudioFile::kept($this->audioKey, $this->audioFormat, (int) $this->audioBytes, (int) $this->audioDuration);
    }

    /**
     * What the feed calls it.
     */
    public function guid(): string
    {
        return $this->importedGuid ?? $this->id;
    }

    /**
     * @param int|null $number the number it takes; the one it has when null
     *
     * @throws InputRefused when it has no audio yet, or when the number is out of bounds
     */
    public function publish(DateTimeImmutable $at, DateTimeImmutable $now, ?int $number = null): void
    {
        if (!$this->audioFormat instanceof AudioFormat) {
            throw InputRefused::because(Refusal::AudioMissing);
        }

        $this->number = EpisodeDetails::number($number) ?? $this->number;
        $this->publishedAt = Text::utc($at);
        $this->updatedAt = Text::utc($now);

        if (!$this->wasOut($now)) {
            $this->firstPublishedAt = $this->publishedAt;
        }
    }

    public function unpublish(DateTimeImmutable $now): void
    {
        $this->publishedAt = null;
        $this->updatedAt = Text::utc($now);

        if (!$this->wasOut($now)) {
            $this->firstPublishedAt = null;
        }
    }

    /**
     * Whether it has been out, even if it was withdrawn since: listeners may hold it, with its number.
     */
    public function wasOut(DateTimeImmutable $now): bool
    {
        return $this->firstPublishedAt instanceof DateTimeImmutable && $this->firstPublishedAt <= $now;
    }

    public function isOut(DateTimeImmutable $now): bool
    {
        return $this->publishedAt instanceof DateTimeImmutable && $this->publishedAt <= $now;
    }

    public function audience(): Audience
    {
        return $this->audience;
    }

    public function publishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function checkReach(Audience $audience, ?string $url): void
    {
        if (Audience::Subscribers === $audience && null !== $url) {
            throw InputRefused::because(Refusal::AudioElsewhere);
        }
    }
}
