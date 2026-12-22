<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\RelMeReader;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Symfony\Component\Clock\MockClock;

/**
 * What the pages ask most, over the in-memory store, so that the library's own work shows: the marks shown beside a
 * name, whether an account is automated, and a large page searched for its link back — a home page of 200 links, the
 * link back last.
 */
#[Groups('verification-marks')]
final readonly class VerificationMarksBench
{
    private VerificationMarks $marks;

    private SubjectRef $author;

    private RelMeReader $reader;

    private string $page;

    public function __construct()
    {
        $this->marks = new VerificationMarks(new InMemoryVerificationMarksStore(), new MockClock('2026-12-05 10:00:00'), null, new NamedVerifiers(['ver']));
        $this->author = new SubjectRef('author', 'ana');

        // A thousand authors, each with a statement and every tenth automated, then the one read with ten statements.
        for ($i = 1; $i <= 1000; ++$i) {
            $subject = new SubjectRef('author', (string) $i);
            $this->marks->grant('ver', $subject, 'Author of book '.$i);

            if (0 === $i % 10) {
                $this->marks->declareAutomated($subject);
            }
        }

        for ($i = 1; $i <= 10; ++$i) {
            $this->marks->grant('ver', $this->author, 'Author of book '.$i);
        }

        $this->reader = new RelMeReader();
        $this->page = '<html><head><title>Ana</title></head><body>'
            .str_repeat('<p><a href="https://example.org/post">A post</a> and <a rel="me" href="https://other.example/@ana">elsewhere</a>.</p>', 99)
            .'<a rel="me" href="https://social.example/@ana">Ana on the network</a></body></html>';
    }

    public function benchMarksBesideAName(): void
    {
        $this->marks->marksOf($this->author);
    }

    public function benchIsAutomated(): void
    {
        $this->marks->isAutomated($this->author);
    }

    public function benchAutomatedAccounts(): void
    {
        $this->marks->subjectsWith(Kind::Automated);
    }

    public function benchFindTheLinkBack(): void
    {
        $this->reader->linksBack($this->page, 'https://ana.example/', 'https://social.example/@ana');
    }
}
