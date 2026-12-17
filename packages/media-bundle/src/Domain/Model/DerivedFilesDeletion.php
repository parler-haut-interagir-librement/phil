<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/**
 * The files other packages derive from a medium, owed a deletion: noted before the medium is deleted, dropped once
 * every package has deleted them. One left behind is retried by the purge of `MediaPurge`, so that a failure, or a
 * process stopped between the record of the medium and its derived files, leaves no orphan for good.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_media_derived_deletion')]
#[ORM\Index(columns: ['tried_at'])]
final class DerivedFilesDeletion
{
    /** The longest failure kept, in characters: enough to tell the cause, never a dump. */
    public const int FAILURE_LENGTH = 255;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'media', length: 36, options: ['fixed' => true])]
        public readonly string $mediaId,
        #[ORM\Column(name: 'requested_at')]
        private DateTimeImmutable $requestedAt,
        #[ORM\Column(name: 'tried_at')]
        private DateTimeImmutable $triedAt,
        #[ORM\Column(name: 'attempts')]
        private int $attempts = 0,
        #[ORM\Column(name: 'last_failure', length: self::FAILURE_LENGTH, nullable: true)]
        private ?string $lastFailure = null,
    ) {
    }

    public static function requested(string $mediaId, DateTimeImmutable $at): self
    {
        $at = self::utc($at);

        return new self($mediaId, $at, $at);
    }

    /**
     * Owed anew from `$at`, by a medium deleted again after a deletion that stopped before its record.
     */
    public function restart(DateTimeImmutable $at): void
    {
        $this->requestedAt = self::utc($at);
        $this->triedAt = $this->requestedAt;
        $this->attempts = 0;
        $this->lastFailure = null;
    }

    /**
     * Notes a failed attempt at `$at`: the purge tries the others first.
     */
    public function failed(DateTimeImmutable $at, string $failure): void
    {
        ++$this->attempts;
        $this->triedAt = self::utc($at);
        $this->lastFailure = mb_substr($failure, 0, self::FAILURE_LENGTH);
    }

    public function requestedAt(): DateTimeImmutable
    {
        return $this->read($this->requestedAt);
    }

    public function triedAt(): DateTimeImmutable
    {
        return $this->read($this->triedAt);
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function lastFailure(): ?string
    {
        return $this->lastFailure;
    }

    private static function utc(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * A database that keeps no time zone gives back the time in the zone of PHP: it was written in UTC.
     */
    private function read(DateTimeImmutable $at): DateTimeImmutable
    {
        return new DateTimeImmutable($at->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
    }
}
