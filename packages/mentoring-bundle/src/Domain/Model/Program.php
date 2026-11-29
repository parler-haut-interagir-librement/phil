<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Symfony\Component\Uid\Uuid;

/**
 * A mentoring program: the circle in which mentors and mentees declare themselves and are matched — a cohort, a
 * department, a community. What the application adds — a description, dates, who may join — stays in its own tables by
 * the program's identifier.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class Program
{
    public const string TABLE = 'phil_mentoring_program';

    /** The longest title, in characters. */
    public const int TITLE_LENGTH = 200;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'title', length: self::TITLE_LENGTH)]
        private string $title,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @throws InvalidMentoring when the title is empty or too long
     */
    public static function create(string $title, DateTimeImmutable $now): self
    {
        return new self(Uuid::v7()->toRfc4122(), self::checked($title), $now);
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @throws InvalidMentoring when the title is empty or too long
     */
    public function rename(string $title): void
    {
        $this->title = self::checked($title);
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    private static function checked(string $title): string
    {
        $title = trim($title);

        if ('' === $title || mb_strlen($title) > self::TITLE_LENGTH) {
            throw InvalidMentoring::because(\sprintf('A program title has 1 to %d characters.', self::TITLE_LENGTH));
        }

        return $title;
    }
}
