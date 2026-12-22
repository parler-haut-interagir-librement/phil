<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\Url\Url;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a profile takes on each request, over a memory store: the page of a profile that fills the fifty fields an
 * application may declare, a page of the directory filtered on a field among 2,000 listed profiles, and the reading of
 * the `rel="me"` links of a page of 512 KiB.
 */
#[Groups('profiles-bundle')]
final readonly class ProfilesBundleBench
{
    private ProfilePages $pages;

    private string $html;

    private Url $page;

    public function __construct()
    {
        $definitions = [new FieldDefinition('city', FieldType::Line, 80, [], true)];

        for ($i = 1; $i < FieldDefinitions::MAX_FIELDS; ++$i) {
            $definitions[] = new FieldDefinition('field_'.$i, FieldType::Line, 80);
        }

        $fields = new FieldDefinitions($definitions);
        $repository = new InMemoryProfileRepository();
        $profiles = new Profiles($repository, $fields, new MockClock('2026-12-02 10:00:00'));
        $this->pages = new ProfilePages($repository, $fields, new OpenProfileAccess());

        for ($member = 0; $member < 2000; ++$member) {
            $profiles->create('member-'.$member, 'Member '.$member, Audience::Public);
            $profiles->list('member-'.$member, true);
            $profiles->changeField('member-'.$member, 'city', 0 === $member % 10 ? 'Laval' : 'Québec', Audience::Public);
        }

        foreach ($definitions as $definition) {
            $profiles->changeField('member-1', $definition->name, 'Value of '.$definition->name, Audience::Members);
        }

        $this->html = str_pad('<a rel="me" href="https://site.example/members/ana">Me</a>', RelMe::MAX_BYTES, '<p>Text of the page.</p>');
        $this->page = Url::fromString('https://blog.example/');
    }

    #[Revs(200)]
    #[Iterations(5)]
    public function benchPage(): void
    {
        $this->pages->view('member-1', Viewer::member('member-2'));
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchDirectory(): void
    {
        $this->pages->directory(Viewer::member('member-2'), ['city' => 'laval'], 20, 40);
    }

    #[Revs(10)]
    #[Iterations(5)]
    public function benchRelMe(): void
    {
        RelMe::links($this->html, $this->page);
    }
}
