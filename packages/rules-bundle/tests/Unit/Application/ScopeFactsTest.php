<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Application;

use Phil\RulesBundle\Application\Exception\ConflictingFact;
use Phil\RulesBundle\Application\ScopeFacts;
use Phil\RulesBundle\Tests\Fixtures\RecordingFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ScopeFacts::class)]
#[CoversClass(ConflictingFact::class)]
final class ScopeFactsTest extends TestCase
{
    public function testTheFactsOfEveryProviderAreJoinedWithTheGivenOnes(): void
    {
        $subject = new stdClass();
        $roles = new RecordingFacts(['role' => 'student']);
        $lessons = new RecordingFacts(['completed_lessons' => static fn (): array => ['intro']]);
        $facts = new ScopeFacts([$roles, $lessons])->of('course.access', $subject, 'ada', ['day' => '2026-11-28']);

        self::assertSame('student', $facts->get('role'));
        self::assertSame(['intro'], $facts->get('completed_lessons'));
        self::assertSame('2026-11-28', $facts->get('day'));
        self::assertSame([['course.access', $subject, 'ada']], $roles->asked);
        self::assertSame([['course.access', $subject, 'ada']], $lessons->asked);
    }

    public function testWithoutProvidersOnlyTheGivenFacts(): void
    {
        $facts = new ScopeFacts()->of('course.access', null, null, ['role' => 'guest']);

        self::assertTrue($facts->has('role'));
        self::assertFalse($facts->has('completed_lessons'));
    }

    public function testTwoProvidersOfOneFactAreRefused(): void
    {
        $this->expectException(ConflictingFact::class);
        $this->expectExceptionMessageIsOrContains('Two fact providers give the fact "role" in the scope "course.access"; one fact has one provider.');

        new ScopeFacts([new RecordingFacts(['role' => 'a']), new RecordingFacts(['role' => 'b'])])->of('course.access', null, null);
    }

    public function testAProviderCannotReplaceAGivenFact(): void
    {
        $this->expectException(ConflictingFact::class);

        new ScopeFacts([new RecordingFacts(['role' => 'admin'])])->of('course.access', null, null, ['role' => 'guest']);
    }
}
