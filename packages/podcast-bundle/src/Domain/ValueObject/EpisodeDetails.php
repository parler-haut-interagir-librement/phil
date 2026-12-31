<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Html;
use Phil\PodcastBundle\Domain\Text;

/**
 * What an episode says of itself, checked: everything its author may change, except its audio.
 */
final readonly class EpisodeDetails
{
    public const int MAX_TITLE = 255;

    public const int MAX_NOTES = 20000;

    public const int MAX_RICH_NOTES = 100000;

    public const int MAX_NUMBER = 99999;

    public const int MAX_PERSONS = 30;

    public string $title;

    public ?string $notes;

    public ?string $image;

    /** @var list<Person> */
    public array $persons;

    /** Safe HTML: a page writes it as it is. */
    public ?string $richNotes;

    /**
     * @param string|null  $notes     plain text; the addresses in it stay text
     * @param bool|null    $explicit  whether it holds explicit content; as the podcast says when null
     * @param string|null  $image     the address of its own cover; the podcast's when null
     * @param list<Person> $persons   the people of this episode; those of the podcast when empty
     * @param string|null  $richNotes the same notes in HTML, made safe here; its links and its images keep their address
     *                                when it is absolute
     *
     * @throws InputRefused
     */
    public function __construct(
        string $title,
        ?string $notes = null,
        public EpisodeType $type = EpisodeType::Full,
        public ?int $season = null,
        public ?int $number = null,
        public ?bool $explicit = null,
        ?string $image = null,
        array $persons = [],
        public Audience $audience = Audience::Everyone,
        ?string $richNotes = null,
    ) {
        $this->title = Text::line($title, self::MAX_TITLE);
        $this->notes = Text::optionalText($notes, self::MAX_NOTES);
        $this->image = Text::optionalAddress($image);
        $this->persons = Text::atMost($persons, self::MAX_PERSONS);
        $this->richNotes = Html::optional($richNotes, self::MAX_RICH_NOTES);

        self::number($season);
        self::number($number);
    }

    /**
     * With the rich notes the table holds, made safe when they were written: made safe again, they would take nine tenths
     * of the time a feed is written in.
     *
     * @internal
     */
    public function withKeptRichNotes(string $richNotes): self
    {
        return clone($this, ['richNotes' => $richNotes]);
    }

    /**
     * The number of a season or of an episode, checked.
     *
     * @throws InputRefused
     */
    public static function number(?int $number): ?int
    {
        return null === $number || ($number >= 1 && $number <= self::MAX_NUMBER) ? $number : throw InputRefused::because(Refusal::Number, ['%max%' => self::MAX_NUMBER]);
    }
}
