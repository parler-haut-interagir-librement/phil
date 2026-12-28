<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App\Entity;

use Doctrine\ORM\Mapping as ORM;

trait SectionTrait
{
    #[ORM\Column(name: 'section', length: 191, nullable: true)]
    private ?string $section = null;

    public function getSection(): ?string
    {
        return $this->section;
    }

    public function setSection(?string $section): void
    {
        $this->section = $section;
    }
}
