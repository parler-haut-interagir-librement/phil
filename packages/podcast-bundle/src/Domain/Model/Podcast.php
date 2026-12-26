<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

/**
 * A podcast. Its slug names it in its addresses and its `guid` in the directories: neither ever changes, and the `guid`
 * follows it from one host to the next. It remembers the feed it was imported from, and the one it left for.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_podcast_show_slug', columns: ['slug'])]
final class Podcast
{
    public const string TABLE = 'phil_podcast_show';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'slug', length: Text::MAX_SLUG)]
    public readonly string $slug;

    #[ORM\Column(name: 'guid', length: 36, options: ['fixed' => true])]
    public readonly string $guid;

    #[ORM\Column(name: 'title', length: ShowDetails::MAX_TITLE)]
    private string $title;

    #[ORM\Column(name: 'description', type: 'text')]
    private string $description;

    #[ORM\Column(name: 'language', length: Text::MAX_LANGUAGE)]
    private string $language;

    #[ORM\Column(name: 'author', length: ShowDetails::MAX_AUTHOR)]
    private string $author;

    #[ORM\Column(name: 'image', length: 2048)]
    private string $image;

    /** @var list<array{string, string|null}> */
    #[ORM\Column(name: 'categories', type: 'json')]
    private array $categories;

    #[ORM\Column(name: 'explicit_content', type: 'boolean')]
    private bool $explicit;

    #[ORM\Column(name: 'type', length: 16, enumType: ShowType::class)]
    private ShowType $type;

    #[ORM\Column(name: 'website', length: 2048, nullable: true)]
    private ?string $website;

    #[ORM\Column(name: 'copyright', length: ShowDetails::MAX_COPYRIGHT, nullable: true)]
    private ?string $copyright;

    /** @var list<array{url: string, label: string}> */
    #[ORM\Column(name: 'funding', type: 'json')]
    private array $funding;

    /** @var list<array{name: string, role: string, group: string, url: string|null, image: string|null}> */
    #[ORM\Column(name: 'persons', type: 'json')]
    private array $persons;

    #[ORM\Column(name: 'locked', type: 'boolean')]
    private bool $locked;

    #[ORM\Column(name: 'moved_from', length: 2048, nullable: true)]
    public readonly ?string $movedFrom;

    #[ORM\Column(name: 'moved_to', length: 2048, nullable: true)]
    private ?string $movedTo = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * @param string|null $movedFrom the address of the feed it is imported from
     *
     * @throws InputRefused
     */
    public function __construct(string $id, string $slug, string $guid, ShowDetails $details, DateTimeImmutable $now, ?string $movedFrom = null)
    {
        $this->id = Text::uuid($id);
        $this->slug = Text::slug($slug);
        $this->guid = Text::uuid($guid);
        $this->movedFrom = Text::optionalAddress($movedFrom);
        $this->describe($details, $now);
    }

    public function describe(ShowDetails $details, DateTimeImmutable $now): void
    {
        $this->title = $details->title;
        $this->description = $details->description;
        $this->language = $details->language;
        $this->author = $details->author;
        $this->image = $details->image;
        $this->categories = array_map(static fn (Category $one): array => [$one->name, $one->subcategory], $details->categories);
        $this->explicit = $details->explicit;
        $this->type = $details->type;
        $this->website = $details->website;
        $this->copyright = $details->copyright;
        $this->funding = array_map(static fn (Funding $one): array => ['url' => $one->url, 'label' => $one->label], $details->funding);
        $this->persons = PersonRecord::toRows($details->persons);
        $this->locked = $details->locked;
        $this->updatedAt = Text::utc($now);
    }

    public function details(): ShowDetails
    {
        return new ShowDetails(
            $this->title,
            $this->description,
            $this->language,
            $this->author,
            $this->image,
            array_map(static fn (array $one): Category => new Category($one[0], $one[1]), $this->categories),
            $this->explicit,
            $this->type,
            $this->website,
            $this->copyright,
            array_map(static fn (array $one): Funding => new Funding($one['url'], $one['label']), $this->funding),
            PersonRecord::fromRows($this->persons),
            $this->locked,
        );
    }

    /**
     * Its public feed is now at this address, or here again when null.
     *
     * @throws InputRefused when it is not a web address
     */
    public function moveTo(?string $address, DateTimeImmutable $now): void
    {
        $this->movedTo = Text::optionalAddress($address);
        $this->updatedAt = Text::utc($now);
    }

    public function movedTo(): ?string
    {
        return $this->movedTo;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
