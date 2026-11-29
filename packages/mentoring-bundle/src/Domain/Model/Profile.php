<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Status\Role;
use Symfony\Component\Uid\Uuid;

/**
 * What a person declares in a program, as a mentor or as a mentee: the topics they bring or seek, the languages they
 * speak, and, for a mentor, how many mentorships they hold at once. Matching reads these criteria only; nothing is
 * inferred. A closed profile is never suggested nor proposed, and keeps its mentorships.
 *
 * Topics are short keys — `public-speaking`, `php` — in lowercase; languages are ISO 639 codes — `en`, `fr`. Both are
 * kept sorted, each once.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_mentoring_profile_person', columns: ['program', 'participant', 'role'])]
#[ORM\Index(name: 'phil_mentoring_profile_open', columns: ['program', 'role', 'open'])]
final class Profile
{
    public const string TABLE = 'phil_mentoring_profile';

    /** The most topics a profile declares. */
    public const int MAX_TOPICS = 20;

    /** The most languages a profile declares. */
    public const int MAX_LANGUAGES = 10;

    /** What a topic looks like: a lowercase letter or digit, then up to 63 of them or hyphens. */
    private const string TOPIC = '/^[a-z0-9][a-z0-9-]{0,63}$/D';

    /** What a language looks like: an ISO 639-1 or 639-3 code. */
    private const string LANGUAGE = '/^[a-z]{2,3}$/D';

    #[ORM\Column(name: 'open')]
    private bool $open = true;

    /** Moved by each locked request, so that the database holds the others on this profile's row. */
    #[ORM\Column(name: 'claims', type: 'integer')]
    private int $claims = 0;

    /**
     * @param list<string> $topics
     * @param list<string> $languages
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Program::class)]
        #[ORM\JoinColumn(name: 'program', nullable: false, onDelete: 'CASCADE')]
        private Program $program,
        #[ORM\Column(name: 'participant', length: Participant::LENGTH)]
        private string $participant,
        #[ORM\Column(name: 'role', length: 8, enumType: Role::class)]
        private Role $role,
        #[ORM\Column(name: 'topics', type: 'json')]
        private array $topics,
        #[ORM\Column(name: 'languages', type: 'json')]
        private array $languages,
        #[ORM\Column(name: 'capacity')]
        private int $capacity,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param list<string> $topics    the topics brought or sought
     * @param list<string> $languages the languages spoken
     * @param int          $capacity  the mentorships held at once; always 1 for a mentee
     *
     * @throws InvalidMentoring when a value is out of bounds
     */
    public static function declare(Program $program, string $participant, Role $role, array $topics, array $languages, int $capacity, DateTimeImmutable $now): self
    {
        return new self(
            Uuid::v7()->toRfc4122(),
            $program,
            Participant::checked($participant),
            $role,
            self::topicsOf($topics),
            self::languagesOf($languages),
            self::capacityOf($role, $capacity),
            $now,
        );
    }

    public function program(): Program
    {
        return $this->program;
    }

    public function participant(): string
    {
        return $this->participant;
    }

    public function role(): Role
    {
        return $this->role;
    }

    /**
     * @return list<string> sorted, each once
     */
    public function topics(): array
    {
        return $this->topics;
    }

    /**
     * @return list<string> sorted, each once
     */
    public function languages(): array
    {
        return $this->languages;
    }

    public function capacity(): int
    {
        return $this->capacity;
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Declares other criteria; the mentorships already made are kept.
     *
     * @param list<string> $topics
     * @param list<string> $languages
     *
     * @throws InvalidMentoring when a value is out of bounds
     */
    public function redeclare(array $topics, array $languages, int $capacity): void
    {
        $this->topics = self::topicsOf($topics);
        $this->languages = self::languagesOf($languages);
        $this->capacity = self::capacityOf($this->role, $capacity);
    }

    /**
     * Opens the profile to suggestions and proposals, or closes it.
     */
    public function open(bool $open): void
    {
        $this->open = $open;
    }

    /**
     * @param list<string> $topics
     *
     * @return list<string>
     */
    private static function topicsOf(array $topics): array
    {
        return self::keys($topics, self::TOPIC, self::MAX_TOPICS, 'A topic is a lowercase key of letters, digits and hyphens, at most 64 characters.', \sprintf('A profile declares at most %d topics.', self::MAX_TOPICS));
    }

    /**
     * @param list<string> $languages
     *
     * @return list<string>
     */
    private static function languagesOf(array $languages): array
    {
        return self::keys($languages, self::LANGUAGE, self::MAX_LANGUAGES, 'A language is an ISO 639 code of two or three letters.', \sprintf('A profile declares at most %d languages.', self::MAX_LANGUAGES));
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function keys(array $values, string $pattern, int $max, string $invalid, string $tooMany): array
    {
        $keys = [];

        foreach ($values as $value) {
            $key = strtolower(trim($value));

            if (1 !== preg_match($pattern, $key)) {
                throw InvalidMentoring::because($invalid);
            }

            $keys[$key] = true;
        }

        if (\count($keys) > $max) {
            throw InvalidMentoring::because($tooMany);
        }

        $keys = array_keys($keys);
        sort($keys, \SORT_STRING);

        return array_map(strval(...), $keys);
    }

    private static function capacityOf(Role $role, int $capacity): int
    {
        if (Role::Mentee === $role) {
            return 1;
        }

        if ($capacity < 1) {
            throw InvalidMentoring::because('A mentor holds at least one mentorship.');
        }

        return $capacity;
    }
}
