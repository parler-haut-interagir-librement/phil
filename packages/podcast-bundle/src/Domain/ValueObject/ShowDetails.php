<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * What a podcast says of itself, checked: everything its owner may change.
 */
final readonly class ShowDetails
{
    public const int MAX_TITLE = 255;

    public const int MAX_DESCRIPTION = 4000;

    public const int MAX_AUTHOR = 255;

    public const int MAX_COPYRIGHT = 255;

    /** The directory reads three at most. */
    public const int MAX_CATEGORIES = 3;

    public const int MAX_FUNDING = 5;

    public const int MAX_PERSONS = 30;

    public string $title;

    public string $description;

    public string $language;

    public string $author;

    public string $image;

    /** @var list<Category> */
    public array $categories;

    public ?string $website;

    public ?string $copyright;

    /** @var list<Funding> */
    public array $funding;

    /** @var list<Person> */
    public array $persons;

    /**
     * @param string         $language   a BCP 47 language tag, `fr-CA`
     * @param string         $image      the address of the cover: a JPEG or PNG square of 1400 to 3000 pixels for Apple
     * @param list<Category> $categories the main one first, one at least
     * @param string|null    $website    the site of the podcast; its page in the bundle when null
     * @param list<Funding>  $funding
     * @param list<Person>   $persons
     * @param bool           $locked     whether other platforms are told not to import the feed
     *
     * @throws InputRefused
     */
    public function __construct(
        string $title,
        string $description,
        string $language,
        string $author,
        string $image,
        array $categories,
        public bool $explicit = false,
        public ShowType $type = ShowType::Episodic,
        ?string $website = null,
        ?string $copyright = null,
        array $funding = [],
        array $persons = [],
        public bool $locked = true,
    ) {
        $this->title = Text::line($title, self::MAX_TITLE);
        $this->description = Text::text($description, self::MAX_DESCRIPTION);
        $this->language = Text::language($language);
        $this->author = Text::line($author, self::MAX_AUTHOR);
        $this->image = Text::address($image);
        $this->categories = [] === $categories ? throw InputRefused::because(Refusal::Category) : Text::atMost($categories, self::MAX_CATEGORIES);
        $this->website = Text::optionalAddress($website);
        $this->copyright = Text::optionalLine($copyright, self::MAX_COPYRIGHT);
        $this->funding = Text::atMost($funding, self::MAX_FUNDING);
        $this->persons = Text::atMost($persons, self::MAX_PERSONS);
    }
}
