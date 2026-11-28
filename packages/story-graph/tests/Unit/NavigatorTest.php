<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\Rules\Exception\MissingFact;
use Phil\Rules\Fact\Facts;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\ChoiceOption;
use Phil\StoryGraph\Effect;
use Phil\StoryGraph\Exception\ChoiceUnavailable;
use Phil\StoryGraph\Exception\InvalidReading;
use Phil\StoryGraph\Limits;
use Phil\StoryGraph\Names;
use Phil\StoryGraph\Navigator;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Reading;
use Phil\StoryGraph\ReadingFacts;
use Phil\StoryGraph\Step;
use Phil\StoryGraph\Story;
use Phil\StoryGraph\WhenLocked;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Navigator::class)]
#[CoversClass(ChoiceOption::class)]
#[CoversClass(ReadingFacts::class)]
final class NavigatorTest extends TestCase
{
    private Navigator $navigator;

    protected function setUp(): void
    {
        $this->navigator = new Navigator();
    }

    public function testAReadingStartsAtTheStartWithTheInitialVariables(): void
    {
        $story = Lesson::story();
        $reading = $this->navigator->start($story);

        self::assertSame('lesson-1', $reading->storyId);
        self::assertSame('1', $reading->revision);
        self::assertSame('Intro', $reading->node);
        self::assertSame(['score' => 0, 'readCase' => false, 'name' => ''], $reading->variables);
        self::assertSame(1, $reading->visitsOf('Intro'));
        self::assertSame(0, $reading->turns);
        self::assertSame([], $reading->history);
        self::assertSame('Intro', $this->navigator->current($story, $reading)->id);
        self::assertFalse($this->navigator->isFinished($story, $reading));
    }

    public function testTheEffectsOfTheStartAreApplied(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [new Choice('go', 'Go', 'B')], effects: [Effect::add('n', 5)]),
            new Node('B', NodeKind::Ending),
        ], ['n' => 1]);

        self::assertSame(['n' => 6], $this->navigator->start($story)->variables);
    }

    public function testALockedChoiceShownCarriesItsExplanation(): void
    {
        $story = Lesson::story();
        $options = $this->navigator->choices($story, $this->navigator->start($story));

        self::assertCount(2, $options);
        self::assertSame('read', $options[0]->choice->id);
        self::assertTrue($options[0]->open);
        self::assertNull($options[0]->result);
        self::assertSame('quiz', $options[1]->choice->id);
        self::assertFalse($options[1]->open);
        self::assertNotNull($options[1]->result);
        self::assertFalse($options[1]->result->passed);
        self::assertSame('/condition', $options[1]->result->explanation()[0]->path);
    }

    public function testTakingAChoiceAppliesItsEffectsThenThoseOfItsTarget(): void
    {
        $story = Lesson::story();
        $reading = $this->navigator->choose($story, $this->navigator->start($story), 'read');

        self::assertSame('Case', $reading->node);
        self::assertTrue($reading->variables['readCase']);
        self::assertSame(1, $reading->variables['score']);
        self::assertSame(1, $reading->turns);
        self::assertSame(1, $reading->visitsOf('Case'));
        self::assertEquals([new Step('Intro', 'read', 'Case')], $reading->history);
        self::assertSame(['Intro', 'Case'], $reading->visitedNodes());
    }

    public function testAnOnceOnlyChoiceIsLeftOutOnceTaken(): void
    {
        $story = Lesson::story();
        $navigator = $this->navigator;
        $reading = $navigator->choose($story, $navigator->start($story), 'read');
        $reading = $navigator->choose($story, $reading, 'back');

        self::assertTrue($reading->hasUsed('Case', 'back'));
        self::assertSame(2, $reading->visitsOf('Intro'));

        $reading = $navigator->choose($story, $reading, 'read');

        self::assertSame(2, $reading->variables['score']);
        self::assertSame(['quiz'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $navigator->choices($story, $reading)));

        try {
            $navigator->choose($story, $reading, 'back');
            self::fail('A used choice is refused.');
        } catch (ChoiceUnavailable $choiceUnavailable) {
            self::assertSame(ChoiceUnavailable::USED, $choiceUnavailable->reason);
            self::assertSame('The choice "back" of the node "Case" may be taken once and was taken.', $choiceUnavailable->getMessage());
        }
    }

    public function testTheConditionOpensOnceTheVariablesAllowIt(): void
    {
        $story = Lesson::story();
        $navigator = $this->navigator;
        $reading = $navigator->choose($story, $navigator->start($story), 'read');
        $reading = $navigator->choose($story, $reading, 'back');

        $options = $navigator->choices($story, $reading);

        self::assertTrue($options[1]->open);
        self::assertNotNull($options[1]->result);
        self::assertTrue($options[1]->result->passed);

        $reading = $navigator->choose($story, $reading, 'quiz');
        self::assertSame(['guess'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $navigator->choices($story, $reading)));

        $reading = $navigator->choose($story, $navigator->choose($story, $navigator->choose($story, $navigator->start($story), 'read'), 'back'), 'read');
        $reading = $navigator->choose($story, $reading, 'quiz');
        self::assertSame(['right', 'guess'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $navigator->choices($story, $reading)));

        $reading = $navigator->choose($story, $reading, 'right');
        self::assertTrue($navigator->isFinished($story, $reading));
        self::assertSame('passed', $navigator->current($story, $reading)->outcome);
        self::assertSame([], $navigator->choices($story, $reading));
    }

    public function testALockedChoiceIsRefusedWithItsReason(): void
    {
        $story = Lesson::story();

        try {
            $this->navigator->choose($story, $this->navigator->start($story), 'quiz');
            self::fail('A locked choice is refused.');
        } catch (ChoiceUnavailable $choiceUnavailable) {
            self::assertSame(ChoiceUnavailable::LOCKED, $choiceUnavailable->reason);
            self::assertSame('The choice "quiz" of the node "Intro" is locked: its condition fails.', $choiceUnavailable->getMessage());
        }
    }

    public function testAHiddenLockedChoiceIsRefusedAsLocked(): void
    {
        $story = Lesson::story();
        $reading = $this->navigator->choose($story, $this->navigator->choose($story, $this->navigator->start($story), 'read'), 'quiz');

        $this->expectExceptionObject(ChoiceUnavailable::locked('Quiz', 'right'));
        $this->navigator->choose($story, $reading, 'right');
    }

    public function testAnUnknownChoiceIsRefused(): void
    {
        $story = Lesson::story();

        try {
            $this->navigator->choose($story, $this->navigator->start($story), 'nowhere');
            self::fail('An unknown choice is refused.');
        } catch (ChoiceUnavailable $choiceUnavailable) {
            self::assertSame(ChoiceUnavailable::UNKNOWN, $choiceUnavailable->reason);
            self::assertSame('The node "Intro" holds no choice "nowhere".', $choiceUnavailable->getMessage());
        }
    }

    public function testAnEndingRefusesEveryChoice(): void
    {
        $story = Lesson::story();
        $reading = new Reading('lesson-1', '1', 'Failed');

        try {
            $this->navigator->choose($story, $reading, 'guess');
            self::fail('An ending refuses choices.');
        } catch (ChoiceUnavailable $choiceUnavailable) {
            self::assertSame(ChoiceUnavailable::ENDED, $choiceUnavailable->reason);
            self::assertSame('The reading has reached the ending "Failed": no choice remains.', $choiceUnavailable->getMessage());
        }
    }

    public function testAFallbackOpensOnlyWhenNoOtherChoiceIs(): void
    {
        $locked = Lesson::rule('{"type": "fact.equals", "operands": {"fact": "var.key", "value": true}}');
        $story = new Story('s', 'Door', [
            new Node('Door', choices: [
                new Choice('open', 'Open the door', 'Hall', $locked),
                new Choice('shown', 'Knock', 'Hall', $locked, whenLocked: WhenLocked::Show),
                new Choice('leave', 'Leave', 'Out', fallback: true),
            ]),
            new Node('Hall', NodeKind::Ending),
            new Node('Out', NodeKind::Ending),
        ], ['key' => false]);
        $reading = $this->navigator->start($story);
        $options = $this->navigator->choices($story, $reading);

        self::assertSame(['shown', 'leave'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $options));
        self::assertFalse($options[0]->open);
        self::assertTrue($options[1]->open);
        self::assertSame('Out', $this->navigator->choose($story, $reading, 'leave')->node);

        $withKey = new Reading('s', '1', 'Door', ['key' => true], ['Door' => 1]);
        self::assertSame(['open', 'shown'], array_map(static fn (ChoiceOption $option): string => $option->choice->id, $this->navigator->choices($story, $withKey)));

        try {
            $this->navigator->choose($story, $withKey, 'leave');
            self::fail('A fallback is refused while another choice is open.');
        } catch (ChoiceUnavailable $choiceUnavailable) {
            self::assertSame(ChoiceUnavailable::FALLBACK, $choiceUnavailable->reason);
        }
    }

    public function testALockedFallbackIsRefusedAsLocked(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [
                new Choice('go', 'Go', 'B'),
                new Choice('back', 'Back', 'B', Lesson::rule('{"type": "fact.equals", "operands": {"fact": "var.flag", "value": true}}'), fallback: true),
            ]),
            new Node('B', NodeKind::Ending),
        ], ['flag' => false]);

        $this->expectExceptionObject(ChoiceUnavailable::locked('A', 'back'));
        $this->navigator->choose($story, $this->navigator->start($story), 'back');
    }

    public function testTheFactsOfTheReadingAndOfTheApplicationReachTheConditions(): void
    {
        $story = new Story('s', 'A', [
            new Node('A', choices: [
                new Choice('visits', 'Visits', 'B', Lesson::rule('{"type": "fact.compare", "operands": {"fact": "visits.A", "operator": "gte", "value": 1}}')),
                new Choice('node', 'Node', 'B', Lesson::rule('{"type": "fact.equals", "operands": {"fact": "story.node", "value": "A"}}')),
                new Choice('turns', 'Turns', 'B', Lesson::rule('{"type": "fact.equals", "operands": {"fact": "story.turns", "value": 0}}')),
                new Choice('quiz', 'Quiz', 'B', Lesson::rule('{"type": "fact.compare", "operands": {"fact": "quiz.score", "operator": "gte", "value": 80}}')),
                new Choice('shadow', 'Shadow', 'B', Lesson::rule('{"type": "fact.present", "operands": {"fact": "story.other"}}')),
                new Choice('never', 'Never', 'B', Lesson::rule('{"type": "fact.equals", "operands": {"fact": "visits.B", "value": 1}}')),
            ]),
            new Node('B', NodeKind::Ending),
        ]);
        $reading = $this->navigator->start($story);
        $application = Facts::of(['quiz.score' => 90, 'story.other' => 1, 'var.x' => 1, 'visits.Z' => 3]);
        $open = static fn (array $options): array => array_map(static fn (ChoiceOption $option): string => $option->choice->id, $options);

        self::assertSame(['visits', 'node', 'turns', 'quiz'], $open($this->navigator->choices($story, $reading, $application)));
        self::assertSame(['visits', 'node', 'turns'], $open($this->navigator->choices($story, $reading)));
    }

    public function testReadingFactsAnswerByTheirPrefix(): void
    {
        $story = Lesson::story();
        $reading = new Reading('lesson-1', '1', 'Case', ['score' => 3, 'readCase' => true, 'name' => ''], ['Intro' => 1, 'Case' => 2], [], 4);
        $facts = new ReadingFacts($story, $reading, Facts::of(['var.score' => 99, 'visits.Case' => 99, 'story.node' => 'x', 'story.extra' => 1, 'other' => 'yes']));

        self::assertTrue($facts->has('var.score'));
        self::assertSame(3, $facts->get('var.score'));
        self::assertFalse($facts->has('var.missing'));
        self::assertSame(2, $facts->get('visits.Case'));
        self::assertSame(0, $facts->get('visits.Quiz'));
        self::assertFalse($facts->has('visits.Nowhere'));
        self::assertSame('Case', $facts->get('story.node'));
        self::assertSame(4, $facts->get('story.turns'));
        self::assertFalse($facts->has('story.extra'));
        self::assertSame('yes', $facts->get('other'));
        self::assertFalse(new ReadingFacts($story, $reading)->has('other'));

        $this->expectException(MissingFact::class);
        $facts->get('story.extra');
    }

    public function testAReadingOfAnotherRevisionMustBeAdopted(): void
    {
        $reading = $this->navigator->start(Lesson::story());

        $this->expectException(InvalidReading::class);
        $this->expectExceptionMessageIsOrContains('The reading is refused: the reading is of the story "lesson-1" at revision "1", not "lesson-1" at revision "2": adopt it first.');
        $this->navigator->choices(Lesson::story('2'), $reading);
    }

    public function testAReadingOfAnotherStoryIsRefused(): void
    {
        $reading = new Reading('other', '1', 'Intro');

        $this->expectException(InvalidReading::class);
        $this->navigator->current(Lesson::story(), $reading);
    }

    public function testAReadingStandingOutsideTheStoryIsRefused(): void
    {
        $this->expectException(InvalidReading::class);
        $this->expectExceptionMessageIsOrContains('the current node "Gone" is not in the story');
        $this->navigator->current(Lesson::story(), new Reading('lesson-1', '1', 'Gone'));
    }

    public function testAdoptingAReadingOfTheSameRevisionGivesItBack(): void
    {
        $reading = $this->navigator->start(Lesson::story());

        self::assertSame($reading, $this->navigator->adopt(Lesson::story(), $reading));
    }

    public function testAdoptingReconcilesVariablesVisitsAndUsedChoices(): void
    {
        $old = new Reading(
            'lesson-1',
            '0',
            'Case',
            ['score' => 4, 'readCase' => 'yes', 'removed' => 1],
            ['Intro' => 2, 'Case' => 1, 'Gone' => 3],
            ['Case' => ['back', 'quiz'], 'Gone' => ['x'], 'Intro' => ['read']],
            7,
            [new Step('Intro', 'read', 'Case')],
        );
        $adopted = $this->navigator->adopt(Lesson::story('2'), $old);

        self::assertSame('2', $adopted->revision);
        self::assertSame('Case', $adopted->node);
        self::assertSame(['score' => 4, 'readCase' => false, 'name' => ''], $adopted->variables);
        self::assertSame(['Intro' => 2, 'Case' => 1], $adopted->visits());
        self::assertSame(['Case' => ['back']], $adopted->used());
        self::assertSame(7, $adopted->turns);
        self::assertEquals($old->history, $adopted->history);
    }

    public function testAdoptingIntoAnotherStoryOrAMissingNodeIsRefused(): void
    {
        try {
            $this->navigator->adopt(Lesson::story(), new Reading('other', '1', 'Intro'));
            self::fail('A reading of another story is refused.');
        } catch (InvalidReading $invalidReading) {
            self::assertSame('The reading is refused: the reading is of the story "other", not "lesson-1".', $invalidReading->getMessage());
        }

        $this->expectException(InvalidReading::class);
        $this->expectExceptionMessageIsOrContains('the reading stands on "Gone", which the story no longer holds');
        $this->navigator->adopt(Lesson::story('2'), new Reading('lesson-1', '1', 'Gone'));
    }

    public function testTheHistoryKeepsTheLatestStepsWithinTheLimit(): void
    {
        $story = new Story('s', 'A', [new Node('A', choices: [new Choice('loop', 'Loop', 'A')])], [], null, '1', new Limits(maxHistory: 2));
        $reading = $this->navigator->start($story);

        for ($i = 0; $i < 3; ++$i) {
            $reading = $this->navigator->choose($story, $reading, 'loop');
        }

        self::assertCount(2, $reading->history);
        self::assertSame(3, $reading->turns);
        self::assertSame(4, $reading->visitsOf('A'));

        $none = new Story('s', 'A', [new Node('A', choices: [new Choice('loop', 'Loop', 'A')])], [], null, '1', new Limits(maxHistory: 0));
        self::assertSame([], $this->navigator->choose($none, $this->navigator->start($none), 'loop')->history);
    }

    public function testTheChainIsReadToItsEnd(): void
    {
        $story = Lesson::chain(5);
        $reading = $this->navigator->start($story);

        for ($i = 1; $i < 5; ++$i) {
            $reading = $this->navigator->choose($story, $reading, 'next');
        }

        self::assertTrue($this->navigator->isFinished($story, $reading));
        self::assertSame(4, $reading->variables['steps']);
        self::assertSame('node 1', $this->navigator->choose($story, new Reading('chain', '1', 'node 3', ['steps' => 0]), 'restart')->node);
    }

    public function testCountsSaturateAtTheIntegerBound(): void
    {
        $story = new Story('s', 'A', [new Node('A', choices: [new Choice('loop', 'Loop', 'A')])]);
        $reading = new Reading('s', '1', 'A', [], ['A' => Names::INTEGER_BOUND], [], Names::INTEGER_BOUND);
        $next = $this->navigator->choose($story, $reading, 'loop');

        self::assertSame(Names::INTEGER_BOUND, $next->visitsOf('A'));
        self::assertSame(Names::INTEGER_BOUND, $next->turns);
    }
}
