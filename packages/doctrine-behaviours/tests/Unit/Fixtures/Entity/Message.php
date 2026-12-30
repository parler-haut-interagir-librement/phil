<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\DoctrineBehaviours\Contract\AttributedVersion;
use Phil\DoctrineBehaviours\VersionableEntity;

/**
 * A message edited in place, which names the author of its text.
 */
#[ORM\Entity]
#[ORM\Table(name: 'message')]
class Message implements AttributedVersion
{
    use VersionableEntity;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 36)]
        public string $id,
        #[ORM\Column(type: Types::TEXT)]
        public string $text,
        #[ORM\Column(length: 320, nullable: true)]
        public ?string $author = null,
    ) {
    }

    public function versionSubjectId(): string
    {
        return $this->id;
    }

    public function versionAuthor(): ?string
    {
        return $this->author;
    }

    /**
     * @return array<string, mixed>
     */
    public function versionedState(): array
    {
        return ['text' => $this->text];
    }

    /**
     * @param array<string, mixed> $state
     */
    public function applyVersionedState(array $state): void
    {
        \assert(\is_string($state['text']));
        $this->text = $state['text'];
    }
}
