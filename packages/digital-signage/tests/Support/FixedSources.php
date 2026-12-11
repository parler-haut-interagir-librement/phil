<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Support;

use DateTimeImmutable;
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Programme\Programme;
use Phil\DigitalSignage\Screen\AnnouncementSource;
use Phil\DigitalSignage\Screen\PostSource;
use Phil\DigitalSignage\Screen\ProgrammeSource;

/**
 * Sources that answer what they were given and count the times they were asked.
 */
final class FixedSources implements ProgrammeSource, PostSource, AnnouncementSource
{
    /** @var array<string, int> */
    public array $asked = ['programme' => 0, 'posts' => 0, 'announcements' => 0];

    /** @var list<array{DateTimeImmutable, DateTimeImmutable}> */
    public array $windows = [];

    /**
     * @param list<Post>         $posts
     * @param list<Announcement> $announcements
     */
    public function __construct(
        public ?Programme $programme = null,
        public array $posts = [],
        public array $announcements = [],
    ) {
    }

    public function programme(): ?Programme
    {
        ++$this->asked['programme'];

        return $this->programme;
    }

    public function posts(DateTimeImmutable $from, DateTimeImmutable $until): iterable
    {
        ++$this->asked['posts'];
        $this->windows[] = [$from, $until];

        yield from $this->posts;
    }

    public function announcements(DateTimeImmutable $now): iterable
    {
        ++$this->asked['announcements'];

        yield from $this->announcements;
    }
}
