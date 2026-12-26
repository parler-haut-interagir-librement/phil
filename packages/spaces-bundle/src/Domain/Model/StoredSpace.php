<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\Spaces\SpaceRef;

/**
 * What a space chose, one row per space: the document of the library's codec, and the version that guards it.
 *
 * The key is a hash of the kind and the identifier: a database that compares texts without case or accents would
 * otherwise take two spaces for one.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class StoredSpace
{
    public const string TABLE = 'phil_spaces_space';

    #[ORM\Id]
    #[ORM\Column(name: 'space_key', length: 64, options: ['fixed' => true])]
    private string $key;

    #[ORM\Column(name: 'kind', length: 64)]
    private string $kind;

    #[ORM\Column(name: 'space_id', length: 191)]
    private string $spaceId;

    public function __construct(
        SpaceRef $space,
        #[ORM\Column(name: 'version', type: 'integer')]
        private int $version,
        // Longer than the 64 KiB of a TEXT of MySQL, which the document may pass.
        #[ORM\Column(name: 'document', type: 'text', length: 16_777_215)]
        private string $document,
    ) {
        $this->key = self::keyOf($space);
        $this->kind = $space->kind;
        $this->spaceId = $space->id;
    }

    public static function keyOf(SpaceRef $space): string
    {
        return hash('sha256', $space->key());
    }

    public function document(): string
    {
        return $this->document;
    }

    /**
     * @return array<string, int|string> the values by column
     */
    public function row(): array
    {
        return [
            'space_key' => $this->key,
            'kind' => $this->kind,
            'space_id' => $this->spaceId,
            'version' => $this->version,
            'document' => $this->document,
        ];
    }
}
