<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Application;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Score\Decimal;
use Phil\AssessmentBundle\Application\View\AttemptPresenter;
use Phil\AssessmentBundle\Application\View\AttemptView;
use Phil\AssessmentBundle\Application\View\ItemView;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttemptPresenter::class)]
#[CoversClass(AttemptView::class)]
#[CoversClass(ItemView::class)]
final class PresenterTest extends TestCase
{
    public function testAnOpenDeferredAttemptShowsNoFeedbackAndNoSolution(): void
    {
        $stage = new Stage();
        $attempt = $stage->service->start($stage->assessments->find('quiz') ?? self::fail(), 'ada');
        $attempt = $stage->service->answer($attempt->id, ['lyon', 'Hugo'], [], null, false)->attempt;

        $stage->clock->modify('+100 seconds');
        $view = $stage->presenter->present($attempt, 'Quiz', [2 => 'answer.not_a_number']);

        self::assertSame('Quiz', $view->title);
        self::assertSame(500, $view->secondsLeft);
        self::assertFalse($view->isInteractive());
        self::assertFalse($view->isEnded());
        self::assertNull($view->result);
        self::assertSame($attempt, $view->attempt);

        $capital = $view->items[0];
        self::assertSame(0, $capital->position);
        self::assertSame('capital', $capital->question);
        self::assertSame(1, $capital->version);
        self::assertSame('single_choice', $capital->type);
        self::assertSame('Which city is the capital of France?', $capital->stem);
        self::assertSame('1', $capital->points);
        self::assertSame(['lyon'], $capital->answer);
        self::assertTrue($capital->chose('lyon'));
        self::assertFalse($capital->chose('paris'));
        self::assertNull($capital->feedback);
        self::assertNull($capital->solution);
        self::assertFalse($capital->final);
        self::assertSame(1, $capital->triesUsed);
        self::assertSame(0, $capital->triesLeft);
        self::assertFalse($capital->asksCertainty);
        self::assertNull($capital->certainty);
        self::assertNull($capital->stimulus);
        self::assertSame('answer.not_a_number', $view->items[2]->refused);
        self::assertNull($view->items[1]->refused);
        self::assertSame('Hugo', $view->items[1]->answer);
        self::assertTrue($view->items[1]->chose('Hugo'));
        self::assertSame('', $view->items[1]->answerFor('x'));
        self::assertSame(['title' => 'The solar system', 'text' => 'The planets go round the Sun.'], $view->items[3]->stimulus);
        self::assertNull($view->items[4]->stimulus);
        self::assertSame(1, $view->items[3]->triesLeft);
    }

    public function testAnInteractiveTryShowsItsCreditAndTheSolutionOnceFinal(): void
    {
        $stage = new Stage();
        $attempt = $stage->service->start($stage->assessments->find('drill') ?? self::fail(), 'ada');
        $attempt = $stage->service->answer($attempt->id, ['lyon'], [], 0, false)->attempt;

        $view = $stage->presenter->present($attempt, 'Drill');

        self::assertTrue($view->isInteractive());
        self::assertNull($view->secondsLeft);
        self::assertSame(['full' => false, 'share' => '0', 'steps' => $view->items[0]->feedback['steps'] ?? [], 'text' => ''], $view->items[0]->feedback);
        self::assertNull($view->items[0]->solution);
        self::assertSame(1, $view->items[0]->triesLeft);
        self::assertNull($view->items[1]->feedback);

        $attempt = $stage->service->answer($attempt->id, ['paris'], [], 0, false)->attempt;
        $view = $stage->presenter->present($attempt, 'Drill');

        self::assertTrue($view->items[0]->final);
        self::assertTrue($view->items[0]->feedback['full'] ?? false);
        self::assertSame('Paris has been the capital since 987.', $view->items[0]->feedback['text'] ?? null);
        self::assertSame(['correct' => ['paris']], $view->items[0]->solution);
    }

    public function testAnEndedAttemptShowsEverythingWithItsResult(): void
    {
        $stage = new Stage();
        $attempt = $stage->service->start($stage->assessments->find('quiz') ?? self::fail(), 'ada');
        $attempt = $stage->service->answer($attempt->id, [4 => ['earth' => 'one'], 8 => 'Text'], [], null, true)->attempt;

        $result = $stage->marking->grade($attempt);
        $view = $stage->presenter->present($attempt, 'Quiz', [], $result);

        self::assertTrue($view->isEnded());
        self::assertNull($view->secondsLeft);
        self::assertSame($result, $view->result);
        self::assertSame(0, $view->items[0]->triesLeft);
        self::assertTrue($view->items[0]->final);
        self::assertNull($view->items[0]->feedback);
        self::assertSame(['correct' => ['paris']], $view->items[0]->solution);
        self::assertSame('one', $view->items[4]->answerFor('earth'));
        self::assertSame('1/2', $view->items[4]->feedback['share'] ?? null);
        self::assertSame('pending', $view->items[8]->feedback['share'] ?? null);
        self::assertSame([], $view->items[8]->solution);
    }

    public function testCertaintyIsAskedBesideTheAnswersThatTakeIt(): void
    {
        $stage = new Stage();
        $attempt = $stage->service->start($stage->assessments->find('sure') ?? self::fail(), 'ada');
        $attempt = $stage->service->answer($attempt->id, ['true'], ['2'], null, false)->attempt;

        $item = $stage->presenter->present($attempt, 'Sure')->items[0];

        self::assertTrue($item->asksCertainty);
        self::assertSame(2, $item->certainty);
    }

    public function testAStimulusWithoutItsVersionIsNotShown(): void
    {
        $stage = new Stage();
        $attempt = new Attempt('a', 'quiz', 'ada', $stage->clock->now(), null, Behaviour::deferred(), 1, [new AttemptItem('order', 1, Decimal::fromInt(1), 'passage')]);

        self::assertNull($stage->presenter->present($attempt, 'Quiz')->items[0]->stimulus);
    }

    public function testALostVersionIsSaid(): void
    {
        $stage = new Stage();
        $lost = new Attempt('a', 'quiz', 'ada', $stage->clock->now(), null, Behaviour::deferred(), 1, [new AttemptItem('capital', 9, Decimal::fromInt(1))]);

        try {
            $stage->presenter->present($lost, 'Quiz');
            self::fail('Lost.');
        } catch (UnknownQuestion $unknownQuestion) {
            self::assertSame('The bank holds no version 9 of the question "capital".', $unknownQuestion->getMessage());
        }

        $this->expectExceptionObject(UnknownQuestion::stimulus('passage', 4));

        $stage->presenter->present(new Attempt('a', 'quiz', 'ada', $stage->clock->now(), null, Behaviour::deferred(), 1, [new AttemptItem('order', 1, Decimal::fromInt(1), 'passage', 4)]), 'Quiz');
    }
}
