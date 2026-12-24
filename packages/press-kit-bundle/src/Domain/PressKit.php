<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A press kit: what a journalist needs to write about a game, a book, an event or an organization, on one page and in
 * one archive. The structure is the one presskit() made common — a fact sheet, a description and its history,
 * features, logos for each background and the rules of their use, photos, the biographies of the team, press releases,
 * what the press said, awards, links and a press contact.
 *
 * A kit is found by its key, the last segment of its address. It is shown only once published; its press releases
 * each wait for their embargo. Logos, photos and portraits are media of phil/media-bundle, named by their identifier:
 * their alternative text, credit and license are those of the medium.
 */
final readonly class PressKit
{
    public const int NAME_LENGTH = 200;

    public const int DESCRIPTION_LENGTH = 10000;

    public const int GUIDELINES_LENGTH = 5000;

    public const int FEATURE_LENGTH = 300;

    public const int AWARD_LENGTH = 200;

    public const int CONTACT_LENGTH = 120;

    /** The most items of each list of a kit. */
    public const int MAX_ITEMS = 100;

    /** @var non-empty-string */
    public string $key;

    /** @var non-empty-string */
    public string $name;

    public ?string $description;

    public ?string $history;

    /** @var list<non-empty-string> */
    public array $features;

    public ?string $logoGuidelines;

    /** @var list<non-empty-string> */
    public array $awards;

    public ?string $contactName;

    public ?string $contactEmail;

    /** The language the texts of the kit are written in, null for that of the page. */
    public ?string $language;

    /**
     * @param list<Fact>         $facts
     * @param list<string>       $features
     * @param list<Logo>         $logos
     * @param list<Photo>        $photos
     * @param list<Biography>    $biographies
     * @param list<PressRelease> $releases
     * @param list<Quote>        $quotes
     * @param list<string>       $awards
     * @param list<Link>         $links
     *
     * @throws InvalidPressKit
     */
    public function __construct(
        string $key,
        string $name,
        public bool $published = false,
        public array $facts = [],
        ?string $description = null,
        ?string $history = null,
        array $features = [],
        public array $logos = [],
        ?string $logoGuidelines = null,
        public array $photos = [],
        public array $biographies = [],
        public array $releases = [],
        public array $quotes = [],
        array $awards = [],
        public array $links = [],
        ?string $contactName = null,
        ?string $contactEmail = null,
        ?string $language = null,
    ) {
        $this->key = Text::key($key, 'key of a press kit');
        $this->name = Text::of($name, self::NAME_LENGTH, 'name of a press kit');
        $this->description = Text::optionalLines($description, self::DESCRIPTION_LENGTH, 'description of a press kit');
        $this->history = Text::optionalLines($history, self::DESCRIPTION_LENGTH, 'history of a press kit');
        $this->features = array_map(static fn (string $feature): string => Text::of($feature, self::FEATURE_LENGTH, 'feature'), $features);
        $this->logoGuidelines = Text::optionalLines($logoGuidelines, self::GUIDELINES_LENGTH, 'rules of use of the logos');
        $this->awards = array_map(static fn (string $award): string => Text::of($award, self::AWARD_LENGTH, 'award'), $awards);
        $this->contactName = Text::optional($contactName, self::CONTACT_LENGTH, 'name of the press contact');
        $this->contactEmail = Text::email($contactEmail);
        $this->language = Text::language($language);

        foreach (['facts' => $facts, 'features' => $features, 'logos' => $logos, 'photos' => $photos, 'biographies' => $biographies, 'releases' => $releases, 'quotes' => $quotes, 'awards' => $awards, 'links' => $links] as $what => $list) {
            if (\count($list) > self::MAX_ITEMS) {
                throw InvalidPressKit::because(\sprintf('A press kit has %d %s at most.', self::MAX_ITEMS, $what));
            }
        }

        $keys = array_map(static fn (PressRelease $release): string => $release->key, $releases);

        if (\count($keys) !== \count(array_unique($keys))) {
            throw InvalidPressKit::because('Two press releases of a kit have the same key.');
        }
    }

    /**
     * The release of this key, embargo or not.
     */
    public function release(string $key): ?PressRelease
    {
        foreach ($this->releases as $release) {
            if ($release->key === $key) {
                return $release;
            }
        }

        return null;
    }

    /**
     * Every medium the kit names — logos, photos, portraits —, each once, in the order of the page.
     *
     * @return list<non-empty-string>
     */
    public function media(): array
    {
        $media = [
            ...array_map(static fn (Logo $logo): string => $logo->medium, $this->logos),
            ...array_map(static fn (Photo $photo): string => $photo->medium, $this->photos),
            ...array_filter(array_map(static fn (Biography $biography): ?string => $biography->portrait, $this->biographies), static fn (?string $portrait): bool => null !== $portrait),
        ];

        return array_values(array_unique($media));
    }

    /**
     * Whether the kit names this medium, as a logo, a photo or a portrait.
     */
    public function holds(string $medium): bool
    {
        return \in_array($medium, $this->media(), true);
    }

    /**
     * The same kit with these releases only.
     *
     * @param list<PressRelease> $releases
     */
    public function withReleases(array $releases): self
    {
        return self::fromArray(['releases' => array_map(static fn (PressRelease $release): array => $release->toArray(), $releases)] + $this->toArray());
    }

    /**
     * The same kit without the biographies of this person, compared without case: what the erasure of a person keeps.
     */
    public function withoutPerson(string $name): self
    {
        $biographies = array_values(array_filter($this->biographies, static fn (Biography $biography): bool => !Text::sameName($biography->name, $name)));

        return self::fromArray(['biographies' => array_map(static fn (Biography $biography): array => $biography->toArray(), $biographies)] + $this->toArray());
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(
            Values::string($values, 'key'),
            Values::string($values, 'name'),
            Values::bool($values, 'published'),
            Values::list($values, 'facts', Fact::fromArray(...)),
            Values::optional($values, 'description'),
            Values::optional($values, 'history'),
            Values::strings($values, 'features'),
            Values::list($values, 'logos', Logo::fromArray(...)),
            Values::optional($values, 'logo_guidelines'),
            Values::list($values, 'photos', Photo::fromArray(...)),
            Values::list($values, 'biographies', Biography::fromArray(...)),
            Values::list($values, 'releases', PressRelease::fromArray(...)),
            Values::list($values, 'quotes', Quote::fromArray(...)),
            Values::strings($values, 'awards'),
            Values::list($values, 'links', Link::fromArray(...)),
            Values::optional($values, 'contact_name'),
            Values::optional($values, 'contact_email'),
            Values::optional($values, 'language'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'published' => $this->published,
            'facts' => array_map(static fn (Fact $fact): array => $fact->toArray(), $this->facts),
            'description' => $this->description,
            'history' => $this->history,
            'features' => $this->features,
            'logos' => array_map(static fn (Logo $logo): array => $logo->toArray(), $this->logos),
            'logo_guidelines' => $this->logoGuidelines,
            'photos' => array_map(static fn (Photo $photo): array => $photo->toArray(), $this->photos),
            'biographies' => array_map(static fn (Biography $biography): array => $biography->toArray(), $this->biographies),
            'releases' => array_map(static fn (PressRelease $release): array => $release->toArray(), $this->releases),
            'quotes' => array_map(static fn (Quote $quote): array => $quote->toArray(), $this->quotes),
            'awards' => $this->awards,
            'links' => array_map(static fn (Link $link): array => $link->toArray(), $this->links),
            'contact_name' => $this->contactName,
            'contact_email' => $this->contactEmail,
            'language' => $this->language,
        ];
    }
}
