<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App\Entity;

/**
 * The capability an application adds to file its contents in sections.
 */
interface SectionCapable
{
    public function getSection(): ?string;

    public function setSection(?string $section): void;
}
