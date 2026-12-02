<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Infrastructure;

use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy;
use Phil\QaBundle\Infrastructure\Recognition\NoRecognitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenQaPolicy::class)]
#[CoversClass(NoRecognitions::class)]
final class DefaultsTest extends TestCase
{
    public function testTheOpenPolicy(): void
    {
        $policy = new OpenQaPolicy(['mod']);

        foreach (QaAction::cases() as $action) {
            self::assertNull($policy->refusal($action, 'ana', 'course-1'));
        }

        self::assertTrue($policy->moderates('mod', 'course-1'));
        self::assertFalse($policy->moderates('ana', 'course-1'));
        self::assertFalse(new OpenQaPolicy()->moderates('mod', 'course-1'));
    }

    public function testNoRecognitionsDoesNothing(): void
    {
        $recognitions = new NoRecognitions();
        $recognitions->grant(RecognitionReason::AnswerAccepted, 'ana', 'bob', 'qa:answer:1');
        $recognitions->withdraw(RecognitionReason::AnswerAccepted, 'ana', 'bob', 'qa:answer:1');

        $this->expectNotToPerformAssertions();
    }
}
