<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\QaPages;
use Phil\QaBundle\Application\QuestionPage;
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QaPages::class)]
#[CoversClass(QuestionPage::class)]
final class QaPagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    /**
     * @param list<Question|Answer> $posts
     *
     * @return list<string>
     */
    private function ids(array $posts): array
    {
        return array_map(static fn (Question|Answer $post): string => $post->id(), $posts);
    }

    public function testTheQuestionsOfASection(): void
    {
        $old = $this->world->questions->ask('ana', 'course-1', 'An old question here', 'Body.');
        $this->world->clock->modify('+1 hour');
        $new = $this->world->questions->ask('bob', 'course-1', 'A new question here', 'Body.');
        $this->world->questions->ask('cy', 'course-2', 'Another section here', 'Body.');

        self::assertSame([$new->id(), $old->id()], $this->ids($this->world->pages->questions('course-1', QuestionSort::Newest)));
        self::assertSame([$new->id(), $old->id()], $this->ids($this->world->pages->questions('course-1')), 'Hot by default: the newer is hotter.');
        self::assertSame([$old->id()], $this->ids($this->world->pages->questions('course-1', QuestionSort::Newest, 1, 1)));
        self::assertSame([$new->id()], $this->ids($this->world->pages->questions('course-1', QuestionSort::Newest, 1)));
    }

    public function testTheBoundsOfAListing(): void
    {
        self::assertThrown(InvalidQa::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', fn (): array => $this->world->pages->questions('course-1', QuestionSort::Newest, 0));
        self::assertThrown(InvalidQa::class, 'A listing returns', fn (): array => $this->world->pages->questions('course-1', QuestionSort::Newest, 201));
        self::assertThrown(InvalidQa::class, 'A listing returns', fn (): array => $this->world->pages->questions('course-1', QuestionSort::Newest, 10, -1));
        self::assertSame([], $this->world->pages->questions('course-1', QuestionSort::Newest, 200, 0));
        self::assertThrown(InvalidQa::class, 'A section', fn (): array => $this->world->pages->questions('', QuestionSort::Newest));
    }

    public function testThePageSortsTheAnswersByVotesWithTheAcceptedFirst(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $first = $this->world->answers->answer($question->id(), 'bob', 'First.');
        $this->world->clock->modify('+1 minute');
        $second = $this->world->answers->answer($question->id(), 'cy', 'Second.');
        $this->world->clock->modify('+1 minute');
        $third = $this->world->answers->answer($question->id(), 'dee', 'Third.');

        foreach (['v1', 'v2', 'v3'] as $voter) {
            $this->world->votes->vote($first->id(), $voter);
        }

        $this->world->votes->vote($second->id(), 'v1');
        $this->world->answers->accept($third->id(), 'ana');

        $page = $this->world->pages->page($question->id());

        self::assertSame($question, $page->question);
        self::assertSame($third, $page->accepted);
        self::assertSame([$first->id(), $second->id()], $this->ids($page->answers));
        self::assertSame([$third->id(), $first->id(), $second->id()], $this->ids($page->all()));
        self::assertSame([$question->id(), $third->id(), $first->id(), $second->id()], $page->postIds());
        self::assertSame([$second->id(), $first->id()], $this->ids($this->world->pages->page($question->id(), AnswerSort::Newest)->answers));
        self::assertSame([$first->id(), $second->id()], $this->ids($this->world->pages->page($question->id(), AnswerSort::Oldest)->answers));
    }

    public function testAnswersOfTheSameInstantFallToTheIdentifier(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $at = $this->world->clock->now();
        $this->world->repository->saveAnswer($b = new Answer('01JKA00000000000000000000B', $question->id(), 'bob', 'B.', $at));
        $this->world->repository->saveAnswer($a = new Answer('01JKA00000000000000000000A', $question->id(), 'cy', 'A.', $at));

        self::assertSame([$a->id(), $b->id()], $this->ids($this->world->pages->page($question->id(), AnswerSort::Oldest)->answers));
        self::assertSame([$b->id(), $a->id()], $this->ids($this->world->pages->page($question->id(), AnswerSort::Newest)->answers));
    }

    public function testAPageWithoutAnswers(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');

        $page = $this->world->pages->page($question->id());

        self::assertNull($page->accepted);
        self::assertSame([], $page->answers);
        self::assertSame([], $page->all());
        self::assertSame([$question->id()], $page->postIds());
    }

    public function testAnUnknownPage(): void
    {
        self::assertThrown(QuestionNotFound::class, 'No question goes by', fn (): QuestionPage => $this->world->pages->page('01JKQ0000000000000000000ZZ'));
    }

    public function testThePostsAMemberVotedFor(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $first = $this->world->answers->answer($question->id(), 'bob', 'First.');
        $this->world->answers->answer($question->id(), 'cy', 'Second.');
        $this->world->votes->vote($first->id(), 'dee');
        $this->world->votes->vote($question->id(), 'dee');

        $page = $this->world->pages->page($question->id());

        self::assertSame([$question->id(), $first->id()], $this->world->pages->votedBy('dee', $page));
        self::assertSame([], $this->world->pages->votedBy('eve', $page));
    }

    public function testAListingReturnsThirtyQuestionsByDefault(): void
    {
        for ($i = 0; $i < 31; ++$i) {
            $this->world->questions->ask('ana', 'course-1', 'Question number '.$i, 'Body.');
        }

        self::assertCount(30, $this->world->pages->questions('course-1'));
    }

    public function testManyAnswersOfTheSameInstantFallToTheIdentifier(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $at = $this->world->clock->now();

        foreach (['C', 'A', 'D', 'B'] as $letter) {
            $this->world->repository->saveAnswer(new Answer('01JKA0000000000000000000'.$letter.'0', $question->id(), 'bob'.$letter, 'Answer.', $at));
        }

        $ids = array_map(static fn (string $letter): string => '01JKA0000000000000000000'.$letter.'0', ['A', 'B', 'C', 'D']);

        self::assertSame($ids, $this->ids($this->world->pages->page($question->id(), AnswerSort::Oldest)->answers));
        self::assertSame(array_reverse($ids), $this->ids($this->world->pages->page($question->id(), AnswerSort::Newest)->answers));

        $this->world->repository->answersBackwards = true;

        self::assertSame($ids, $this->ids($this->world->pages->page($question->id(), AnswerSort::Oldest)->answers));
        self::assertSame(array_reverse($ids), $this->ids($this->world->pages->page($question->id(), AnswerSort::Newest)->answers));
    }
}
