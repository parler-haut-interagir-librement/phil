<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

/**
 * One section of a landing page.
 */
interface Section
{
    public function kind(): SectionKind;

    /**
     * Every text of the section, for the limits.
     *
     * @return list<string>
     */
    public function texts(): array;

    /**
     * The testimonials, benefits or questions the section lists; 0 for a section without a list.
     */
    public function itemCount(): int;
}
