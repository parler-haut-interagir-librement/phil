<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\LivePreviewBundle\Tests\Functional\App\ArticleRepository;

/**
 * What the application edits: every property is a field of its form, but the editor.
 */
#[ORM\Entity(repositoryClass: ArticleRepository::class)]
class Article
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(nullable: true)]
    public ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $body = null;

    /** @var list<string> */
    #[ORM\Column]
    public array $tags = [];

    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $date = null;

    #[ORM\Column(nullable: true)]
    public ?string $editor = null;
}
