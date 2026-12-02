<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Symfony\Component\Clock\MockClock;

/**
 * A memory store, a clock, the events recorded and three fields: a city the directory filters on, a website and a
 * level of experience.
 */
final readonly class World
{
    public InMemoryProfileRepository $repository;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public FieldDefinitions $fields;

    public Profiles $profiles;

    public ProfilePages $pages;

    public function __construct(?ProfileAccessInterface $access = null, int $nameHistory = Profiles::NAME_HISTORY)
    {
        $this->repository = new InMemoryProfileRepository();
        $this->clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->fields = new FieldDefinitions([
            new FieldDefinition('city', FieldType::Line, 80, [], true),
            new FieldDefinition('website', FieldType::Url, defaultAudience: Audience::Public),
            new FieldDefinition('level', FieldType::Choice, choices: ['beginner', 'expert'], filterable: true),
            new FieldDefinition('about_work', FieldType::Text, 2000),
        ]);
        $this->profiles = new Profiles($this->repository, $this->fields, $this->clock, $this->events, $nameHistory);
        $this->pages = new ProfilePages($this->repository, $this->fields, $access ?? new OpenProfileAccess());
    }
}
