<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use DateTimeImmutable;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Section\Section;

/**
 * A page of a campaign or a launch, composed by the administration from ready-made sections in the order it chooses.
 * Its structure is not locked: any section goes anywhere, and the administration may change them at any time.
 */
final readonly class LandingPage
{
    public string $slug;

    public string $title;

    public ?string $description;

    public ?string $afterExpiry;

    public ?string $campaign;

    /**
     * @param string        $slug        the page's address under the site's landing pages: lowercase letters, digits and "-"
     * @param string|null   $description what search engines and shared links show under the title
     * @param list<Section> $sections
     * @param bool          $noindex     whether search engines leave the page out, as for a page sent only by mail
     * @param string|null   $afterExpiry where an expired page sends its visitors; without it, the page is gone (410)
     * @param string|null   $campaign    the campaign name the application's analytics, such as phil/analytics-bundle, counts the visits under
     *
     * @throws InvalidLandingPage
     */
    public function __construct(
        string $slug,
        string $title,
        public array $sections,
        ?string $description = null,
        public Schedule $schedule = new Schedule(),
        public bool $noindex = false,
        ?string $afterExpiry = null,
        ?string $campaign = null,
    ) {
        if (1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || \strlen($slug) > 100) {
            throw InvalidLandingPage::because('The slug of a page is up to 100 lowercase letters and digits, in words joined by "-".');
        }

        if ([] === $sections) {
            throw InvalidLandingPage::because('A page holds at least one section.');
        }

        $this->slug = $slug;
        $this->title = Text::required($title, 'The title of a page');
        $this->description = Text::optional($description, 'The description of a page');
        $this->afterExpiry = null === $afterExpiry ? null : Href::link($afterExpiry, 'The address an expired page sends to');
        $this->campaign = Text::optional($campaign, 'The campaign of a page');
    }

    /**
     * The same page with other sections, in their new order.
     *
     * @param list<Section> $sections
     *
     * @throws InvalidLandingPage
     */
    public function withSections(array $sections): self
    {
        return new self($this->slug, $this->title, $sections, $this->description, $this->schedule, $this->noindex, $this->afterExpiry, $this->campaign);
    }

    /**
     * Whether a sitemap lists the page now: live, and not left out of search engines.
     */
    public function isIndexableAt(DateTimeImmutable $now): bool
    {
        return !$this->noindex && PageState::Live === $this->schedule->stateAt($now);
    }

    /**
     * Every text of the page, for the limits.
     *
     * @return list<string>
     */
    public function texts(): array
    {
        $texts = array_values(array_filter([$this->title, $this->description, $this->campaign], static fn (?string $text): bool => null !== $text));

        foreach ($this->sections as $section) {
            array_push($texts, ...$section->texts());
        }

        return $texts;
    }
}
