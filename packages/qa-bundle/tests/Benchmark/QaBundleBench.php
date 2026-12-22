<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaPages;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy;
use Phil\QaBundle\Infrastructure\Recognition\NoRecognitions;
use Phil\Ranking\Ranker;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a page takes on each request, over a memory store: the page of a question that holds the most answers it
 * may, sorted by votes, and the Hot listing of a section of 1,000 questions.
 */
#[Groups('qa-bundle')]
final readonly class QaBundleBench
{
    private QaPages $pages;

    private string $questionId;

    public function __construct()
    {
        $repository = new InMemoryQuestionRepository();
        $clock = new MockClock('2026-12-02 10:00:00 UTC');
        $ranker = new Ranker();
        $posts = new Posts($repository, new OpenQaPolicy(), new NoRecognitions(), $ranker);
        $questions = new Questions($posts, $clock);
        $answers = new Answers($posts, $clock);
        $votes = new Votes($posts, $clock);
        $this->pages = new QaPages($repository, $ranker, $clock);

        $question = $questions->ask('author', 'section', 'The fullest question', 'Body.');
        $this->questionId = $question->id();

        for ($i = 0; $i < 1000; ++$i) {
            $question = $questions->ask('author-'.$i, 'section', 'Question number '.$i, 'Body.');

            if (0 === $i % 7) {
                $votes->vote($question->id(), 'voter');
            }

            $clock->modify('+1 minute');
        }

        for ($i = 0; $i < Answers::MAX_PER_QUESTION; ++$i) {
            $answer = $answers->answer($this->questionId, 'member-'.$i, 'Answer '.$i);

            for ($voter = 0; $voter < $i % 5; ++$voter) {
                $votes->vote($answer->id(), 'voter-'.$voter);
            }
        }
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchTheFullestPage(): void
    {
        $this->pages->page($this->questionId);
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchTheHotListing(): void
    {
        $this->pages->questions('section', QuestionSort::Hot);
    }
}
