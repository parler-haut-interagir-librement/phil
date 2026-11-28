<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit\Plan;

use DateTimeImmutable;
use Phil\Competencies\Exception\InvalidPlan;
use Phil\Competencies\Plan\LearningPlan;
use Phil\Competencies\Plan\LearningPlanTemplate;
use Phil\Competencies\Plan\PlanEvaluator;
use Phil\Competencies\Plan\PlanProgress;
use Phil\Competencies\Plan\Target;
use Phil\Competencies\Plan\TargetProgress;
use Phil\Competencies\Plan\Targets;
use Phil\Competencies\Proficiencies;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\Rating;
use Phil\Competencies\Tests\Unit\ProficiencyCalculatorTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LearningPlan::class)]
#[CoversClass(LearningPlanTemplate::class)]
#[CoversClass(PlanEvaluator::class)]
#[CoversClass(PlanProgress::class)]
#[CoversClass(Target::class)]
#[CoversClass(TargetProgress::class)]
#[CoversClass(Targets::class)]
#[CoversClass(InvalidPlan::class)]
final class PlanTest extends TestCase
{
    private function template(): LearningPlanTemplate
    {
        return new LearningPlanTemplate('tpl', 'Onboarding', 'fw', [new Target('a1'), new Target('a2', 'expert'), new Target('c', 'beginner')]);
    }

    private function proficiencies(Rating ...$ratings): Proficiencies
    {
        return new ProficiencyCalculator()->evaluate(ProficiencyCalculatorTest::framework(), $ratings);
    }

    private function rating(string $competency, string $level): Rating
    {
        return new Rating($competency, $level, new DateTimeImmutable('2026-11-10T00:00:00+00:00'));
    }

    public function testAPlanCopiesItsTemplate(): void
    {
        $due = new DateTimeImmutable('2026-12-31T00:00:00+00:00');
        $plan = LearningPlan::fromTemplate($this->template(), 'plan-1', 'learner-1', $due);

        self::assertSame('plan-1', $plan->id);
        self::assertSame('learner-1', $plan->learnerId);
        self::assertSame('fw', $plan->frameworkId);
        self::assertSame('tpl', $plan->templateId);
        self::assertSame($due, $plan->dueAt);
        self::assertEquals($this->template()->targets, $plan->targets);
        self::assertSame('Onboarding', $this->template()->name);
        self::assertNull(LearningPlan::fromTemplate($this->template(), 'p', 'l')->dueAt);
        self::assertNull(new LearningPlan('p', 'l', 'fw', [new Target('c')])->templateId);
    }

    public function testTargetsAreReplacedAddedAndRemoved(): void
    {
        $plan = LearningPlan::fromTemplate($this->template(), 'plan-1', 'learner-1', new DateTimeImmutable('2026-12-31T00:00:00+00:00'));

        $replaced = $plan->withTarget(new Target('a2', 'competent'));
        self::assertSame(['a1', 'a2', 'c'], array_map(static fn (Target $target): string => $target->competencyId, $replaced->targets));
        self::assertSame('competent', $replaced->targets[1]->requiredLevel);
        self::assertSame('expert', $plan->targets[1]->requiredLevel);
        self::assertSame('tpl', $replaced->templateId);
        self::assertSame($plan->dueAt, $replaced->dueAt);

        $added = $plan->withTarget(new Target('b'));
        self::assertSame(['a1', 'a2', 'c', 'b'], array_map(static fn (Target $target): string => $target->competencyId, $added->targets));

        $removed = $plan->withoutTarget('a2');
        self::assertSame(['a1', 'c'], array_map(static fn (Target $target): string => $target->competencyId, $removed->targets));
        self::assertSame('learner-1', $removed->learnerId);
        self::assertSame('tpl', $removed->templateId);
        self::assertSame($plan->dueAt, $removed->dueAt);

        self::assertNull($plan->withDueAt(null)->dueAt);
        self::assertSame($plan->targets, $plan->withDueAt(null)->targets);
        self::assertSame('tpl', $plan->withDueAt(null)->templateId);
    }

    public function testTheLastTargetIsNeverRemoved(): void
    {
        $this->expectExceptionMessageIsOrContains('The learning plan is refused: a plan aims at one competency at least.');

        new LearningPlan('p', 'l', 'fw', [new Target('c')])->withoutTarget('c');
    }

    public function testATargetIsAimedAtOnce(): void
    {
        $this->expectExceptionMessageIsOrContains('a plan aims at the competency "c" once');

        new LearningPlanTemplate('tpl', 'T', 'fw', [new Target('c'), new Target('c', 'expert')]);
    }

    public function testTargetsAreBounded(): void
    {
        $targets = array_map(static fn (int $i): Target => new Target('c'.$i), range(1, 500));

        self::assertCount(500, new LearningPlanTemplate('tpl', 'T', 'fw', $targets)->targets);

        $targets[] = new Target('c501');

        $this->expectExceptionMessageIsOrContains('a plan aims at 500 competencies at most');

        new LearningPlanTemplate('tpl', 'T', 'fw', $targets);
    }

    public function testTheFieldsAreChecked(): void
    {
        foreach ([
            'the identifier of the template is empty' => static fn (): LearningPlanTemplate => new LearningPlanTemplate('', 'T', 'fw', [new Target('c')]),
            'the identifier of the framework is empty' => static fn (): LearningPlanTemplate => new LearningPlanTemplate('t', 'T', '', [new Target('c')]),
            'the name of the template "t" is empty' => static fn (): LearningPlanTemplate => new LearningPlanTemplate('t', '', 'fw', [new Target('c')]),
            'the name of the template "t" is longer than 255 bytes' => static fn (): LearningPlanTemplate => new LearningPlanTemplate('t', str_repeat('n', 256), 'fw', [new Target('c')]),
            'the identifier of the plan is empty' => static fn (): LearningPlan => new LearningPlan('', 'l', 'fw', [new Target('c')]),
            'the identifier of the learner is empty' => static fn (): LearningPlan => new LearningPlan('p', '', 'fw', [new Target('c')]),
            'the identifier of the template holds a control character' => static fn (): LearningPlan => new LearningPlan('p', 'l', 'fw', [new Target('c')], "t\n"),
            'the identifier of the competency of a target is empty' => static fn (): Target => new Target(''),
            'the identifier of the required level of a target is empty' => static fn (): Target => new Target('c', ''),
        ] as $problem => $build) {
            try {
                $build();
                self::fail('The plan is accepted.');
            } catch (InvalidPlan $invalidPlan) {
                self::assertSame('The learning plan is refused: '.$problem.'.', $invalidPlan->getMessage());
            }
        }

        self::assertSame(255, \strlen(new LearningPlanTemplate('t', str_repeat('n', 255), 'fw', [new Target('c')])->name));
    }

    public function testATargetIsMetByProficiencyOrByItsLevel(): void
    {
        $plan = LearningPlan::fromTemplate($this->template(), 'plan-1', 'learner-1');
        $progress = new PlanEvaluator()->evaluate($plan, ProficiencyCalculatorTest::framework(), $this->proficiencies($this->rating('a1', 'competent'), $this->rating('a2', 'competent'), $this->rating('c', 'beginner')));

        self::assertSame('plan-1', $progress->planId);
        self::assertSame(3, $progress->total());
        self::assertSame(2, $progress->met());
        self::assertFalse($progress->isComplete());

        [$a1, $a2, $c] = $progress->targets;
        self::assertTrue($a1->met);
        self::assertSame('competent', $a1->requiredLevel);
        self::assertSame('competent', $a1->level);
        self::assertSame('a1', $a1->target->competencyId);
        self::assertFalse($a2->met);
        self::assertSame('expert', $a2->requiredLevel);
        self::assertSame('competent', $a2->level);
        self::assertTrue($c->met);
        self::assertSame('beginner', $c->requiredLevel);
        self::assertSame([$a2], $progress->remaining());
    }

    public function testATargetOnANeverRatedCompetencyIsNotMet(): void
    {
        $plan = new LearningPlan('p', 'l', 'fw', [new Target('c', 'novice'), new Target('a3')]);
        $progress = new PlanEvaluator()->evaluate($plan, ProficiencyCalculatorTest::framework(), $this->proficiencies());

        self::assertSame(0, $progress->met());
        self::assertNull($progress->targets[0]->level);
        self::assertFalse($progress->targets[0]->met);
    }

    public function testACompletePlanIsNeverOverdue(): void
    {
        $due = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
        $plan = new LearningPlan('p', 'l', 'fw', [new Target('c')], null, $due);
        $framework = ProficiencyCalculatorTest::framework();
        $evaluator = new PlanEvaluator();

        $open = $evaluator->evaluate($plan, $framework, $this->proficiencies());
        self::assertSame($due, $open->dueAt);
        self::assertFalse($open->isOverdue(new DateTimeImmutable('2026-12-01T00:00:00+00:00')));
        self::assertTrue($open->isOverdue(new DateTimeImmutable('2026-12-01T00:00:01+00:00')));

        $done = $evaluator->evaluate($plan, $framework, $this->proficiencies($this->rating('c', 'expert')));
        self::assertTrue($done->isComplete());
        self::assertSame([], $done->remaining());
        self::assertFalse($done->isOverdue(new DateTimeImmutable('2027-01-01T00:00:00+00:00')));

        $undated = $evaluator->evaluate($plan->withDueAt(null), $framework, $this->proficiencies());
        self::assertFalse($undated->isOverdue(new DateTimeImmutable('2030-01-01T00:00:00+00:00')));
    }

    public function testAPlanIsCheckedAgainstItsFramework(): void
    {
        $framework = ProficiencyCalculatorTest::framework();
        $evaluator = new PlanEvaluator();
        $evaluator->check($this->template(), $framework);

        foreach ([
            'the plan reads the framework "other", not "fw"' => new LearningPlanTemplate('t', 'T', 'other', [new Target('c')]),
            'the framework "fw" holds no competency "zz"' => new LearningPlanTemplate('t', 'T', 'fw', [new Target('c'), new Target('zz')]),
            'the scale of the framework "fw" holds no level "master"' => new LearningPlanTemplate('t', 'T', 'fw', [new Target('c'), new Target('a1', 'master')]),
        ] as $problem => $template) {
            try {
                $evaluator->check($template, $framework);
                self::fail('The template is accepted.');
            } catch (InvalidPlan $invalidPlan) {
                self::assertSame('The learning plan is refused: '.$problem.'.', $invalidPlan->getMessage());
            }
        }
    }

    public function testProficienciesOfAnotherFrameworkAreRefused(): void
    {
        $framework = ProficiencyCalculatorTest::framework();

        $this->expectExceptionMessageIsOrContains('the proficiencies read the framework "other", not "fw"');

        new PlanEvaluator()->evaluate(new LearningPlan('p', 'l', 'fw', [new Target('c')]), $framework, new Proficiencies('other', []));
    }

    public function testAnEvaluatedPlanIsChecked(): void
    {
        try {
            new PlanEvaluator()->evaluate(new LearningPlan('p', 'l', 'fw', [new Target('zz')]), ProficiencyCalculatorTest::framework(), $this->proficiencies());
            self::fail('The plan is accepted.');
        } catch (InvalidPlan $invalidPlan) {
            self::assertSame('The learning plan is refused: the framework "fw" holds no competency "zz".', $invalidPlan->getMessage());
        }
    }
}
