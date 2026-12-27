<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;

/**
 * The slides of a talk: a web address, or a file kept by the `SlideStorage`.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_speakers_slides_talk', columns: ['talk_id'])]
final class Slides
{
    public const string TABLE = 'phil_speakers_slides';

    public const int MAX_LABEL = 120;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'talk_id', length: 36, options: ['fixed' => true])]
        public readonly string $talk,
        #[ORM\Column(name: 'label', length: self::MAX_LABEL)]
        public readonly string $label,
        #[ORM\Column(name: 'audience', length: 16, enumType: SlidesAudience::class)]
        public readonly SlidesAudience $audience,
        #[ORM\Column(name: 'added_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $addedAt,
        #[ORM\Column(name: 'url', length: 2048, nullable: true)]
        public readonly ?string $url = null,
        #[ORM\Column(name: 'file', length: 100, nullable: true)]
        public readonly ?string $file = null,
        #[ORM\Column(name: 'mime_type', length: 100, nullable: true)]
        public readonly ?string $mimeType = null,
        #[ORM\Column(name: 'size', type: 'integer', nullable: true)]
        public readonly ?int $size = null,
    ) {
    }

    /**
     * @throws InputRefused
     */
    public static function at(string $id, string $talk, string $label, string $url, SlidesAudience $audience, DateTimeImmutable $now): self
    {
        return new self(Text::uuid($id), Text::uuid($talk), Text::line($label, self::MAX_LABEL), $audience, Text::utc($now), ProfileLink::address($url));
    }

    /**
     * @param string $file the key of the file in the storage
     *
     * @throws InputRefused
     */
    public static function file(string $id, string $talk, string $label, string $file, string $mimeType, int $size, SlidesAudience $audience, DateTimeImmutable $now): self
    {
        return new self(Text::uuid($id), Text::uuid($talk), Text::line($label, self::MAX_LABEL), $audience, Text::utc($now), null, $file, $mimeType, $size);
    }
}
