<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use Phil\LandingPages\Exception\InvalidLandingPage;

/**
 * The bounds of a page, checked when a page is read or written, so that a page stays no heavier than an ordinary
 * content page. The defaults hold a long campaign page many times over.
 */
final readonly class Limits
{
    /**
     * @param int $maxSections      the sections of a page
     * @param int $maxItems         the testimonials, benefits or questions of one section
     * @param int $maxTextBytes     the UTF-8 bytes of one text
     * @param int $maxDocumentBytes the bytes of a page written as JSON, and of a document read
     *
     * @throws InvalidLandingPage when a limit is under 1
     */
    public function __construct(
        public int $maxSections = 40,
        public int $maxItems = 50,
        public int $maxTextBytes = 10_000,
        public int $maxDocumentBytes = 512 * 1024,
    ) {
        foreach (get_object_vars($this) as $name => $limit) {
            if ($limit < 1) {
                throw InvalidLandingPage::because(\sprintf('The limit %s is at least 1.', $name));
            }
        }
    }

    /**
     * @throws InvalidLandingPage
     */
    public function check(LandingPage $page): void
    {
        if (\count($page->sections) > $this->maxSections) {
            throw InvalidLandingPage::because(\sprintf('A page holds at most %d sections.', $this->maxSections));
        }

        foreach ($page->sections as $section) {
            if ($section->itemCount() > $this->maxItems) {
                throw InvalidLandingPage::because(\sprintf('A section lists at most %d items.', $this->maxItems));
            }
        }

        foreach ($page->texts() as $text) {
            if (\strlen($text) > $this->maxTextBytes) {
                throw InvalidLandingPage::because(\sprintf('A text has at most %d bytes.', $this->maxTextBytes));
            }
        }
    }
}
