<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\Rules\Exception\InvalidRule;
use Phil\Rules\Fact\Facts;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\Exception\BrokenRule;
use Phil\RulesBundle\Application\Exception\RuleScopeMismatch;
use Phil\RulesBundle\Application\Exception\UnknownRule;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Domain\Event\RuleDefined;
use Phil\RulesBundle\Domain\Event\RuleRemoved;
use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Tests\Fixtures\InMemoryNamedRules;
use Phil\RulesBundle\Tests\Fixtures\RecordingDispatcher;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RuleBook::class)]
#[CoversClass(UnknownRule::class)]
#[CoversClass(BrokenRule::class)]
#[CoversClass(RuleScopeMismatch::class)]
#[CoversClass(RuleDefined::class)]
#[CoversClass(RuleRemoved::class)]
final class RuleBookTest extends TestCase
{
    private InMemoryNamedRules $store;

    private MockClock $clock;

    private RecordingDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->store = new InMemoryNamedRules();
        $this->clock = new MockClock('2026-11-28 10:00:00 UTC');
        $this->dispatcher = new RecordingDispatcher();
    }

    public function testARuleIsDefinedInItsCanonicalForm(): void
    {
        $rule = $this->book()->define('intro', 'course.access', Rules::PREREQUISITES, 'Intro first');
        [$json, $fingerprint] = RuleScopes::canonical(Rules::scopes()->read('course.access', Rules::PREREQUISITES));

        self::assertSame($rule, $this->store->get('intro'));
        self::assertSame($json, $rule->definition());
        self::assertSame($fingerprint, $rule->fingerprint());
        self::assertSame('Intro first', $rule->label());
        self::assertSame('2026-11-28 10:00:00', $rule->updatedAt()->format('Y-m-d H:i:s'));
        self::assertEquals([new RuleDefined('intro', 'course.access', $rule->revision(), $fingerprint)], $this->dispatcher->events);
    }

    public function testARuleIsDefinedFromItsDecodedForm(): void
    {
        $rule = $this->book()->define('students', 'course.access', ['version' => 1, 'condition' => ['type' => 'fact.equals', 'operands' => ['fact' => 'role', 'value' => 'student']]]);

        self::assertSame(Rules::STUDENTS, $rule->definition());
        self::assertNull($rule->label());
    }

    public function testANewNameExpectsRevisionZero(): void
    {
        $this->expectException(StaleRule::class);
        $this->expectExceptionMessageIsOrContains('The rule "intro" is at revision 0, not 1');

        $this->book()->define('intro', 'course.access', Rules::PREREQUISITES, expectedRevision: 1);
    }

    public function testTheNameIsCheckedBeforeAnythingIsRead(): void
    {
        try {
            $this->book()->define('Intro', 'course.access', Rules::PREREQUISITES);
            self::fail('The name was accepted.');
        } catch (InvalidNamedRule) {
            self::assertSame(0, $this->store->reads);
        }
    }

    public function testTheScopeMustBeDeclared(): void
    {
        $this->expectException(UnknownScope::class);

        $this->book()->define('intro', 'course', Rules::PREREQUISITES);
    }

    public function testTheScopeMustAcceptTheRule(): void
    {
        try {
            $this->book()->define('intro', 'commerce.price', Rules::PREREQUISITES);
            self::fail('The rule was accepted.');
        } catch (InvalidRule) {
            self::assertNull($this->store->get('intro'));
            self::assertSame([], $this->dispatcher->events);
        }
    }

    public function testARevisionAtTheRevisionRead(): void
    {
        $book = $this->book();
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();

        $this->clock->modify('+1 day');

        $rule = $book->define('intro', 'course.access', Rules::STUDENTS, 'Students', $first);

        self::assertSame($first + 1, $rule->revision());
        self::assertSame(Rules::STUDENTS, $rule->definition());
        self::assertSame('2026-11-29', $rule->updatedAt()->format('Y-m-d'));
        self::assertCount(2, $this->dispatcher->events);
        self::assertEquals(new RuleDefined('intro', 'course.access', $first + 1, $rule->fingerprint()), $this->dispatcher->events[1]);
    }

    public function testDefiningWhatIsStoredChangesNothing(): void
    {
        $book = $this->book();
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES, 'Intro');

        $revision = $first->revision();

        $again = $book->define('intro', 'course.access', Rules::PREREQUISITES, 'Intro', $revision);

        self::assertSame($first, $again);
        self::assertSame($revision, $again->revision());
        self::assertCount(1, $this->dispatcher->events);
    }

    public function testARevisionOnAnOlderRevisionIsRefused(): void
    {
        $book = $this->book();
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $book->define('intro', 'course.access', Rules::STUDENTS, expectedRevision: $first);

        $this->expectException(StaleRule::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The rule "intro" is at revision %d, not %d', $first + 1, $first));

        $book->define('intro', 'course.access', Rules::PREREQUISITES, expectedRevision: $first);
    }

    public function testARuleDefinedAgainIsNotTheOneAnOlderFormRead(): void
    {
        $book = $this->book();
        $read = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $book->remove('intro', $read);
        $again = $book->define('intro', 'course.access', Rules::STUDENTS, 'Students');
        $revision = $again->revision();

        foreach ([
            static fn (): mixed => $book->define('intro', 'course.access', Rules::PREREQUISITES, expectedRevision: $read),
            static function () use ($book, $read): void {
                $book->remove('intro', $read);
            },
        ] as $change) {
            try {
                $change();
                self::fail('The change made on the removed rule was accepted.');
            } catch (StaleRule) {
                self::assertSame($again, $book->find('intro'));
                self::assertSame(Rules::STUDENTS, $again->definition());
                self::assertSame('Students', $again->label());
                self::assertSame($revision, $again->revision());
            }
        }
    }

    public function testANameKeepsItsScope(): void
    {
        $book = $this->book();
        $revision = $book->define('students', 'course.access', Rules::STUDENTS)->revision();

        $this->expectException(RuleScopeMismatch::class);
        $this->expectExceptionMessageIsOrContains('The rule "students" belongs to the scope "course.access", not "commerce.price".');

        $book->define('students', 'commerce.price', Rules::STUDENTS, expectedRevision: $revision);
    }

    public function testARuleIsEvaluatedByName(): void
    {
        $book = $this->book();
        $book->define('intro', 'course.access', Rules::PREREQUISITES);

        self::assertTrue($book->passes('intro', Facts::of(['completed_lessons' => ['intro'], 'role' => 'student'])));
        self::assertFalse($book->passes('intro', Facts::of(['completed_lessons' => [], 'role' => 'student'])));

        $result = $book->evaluate('intro', Facts::of(['completed_lessons' => ['intro'], 'role' => 'guest']));
        self::assertFalse($result->passed);
        self::assertSame('/condition/all/1', $result->explanation()[0]->path);
        self::assertSame('course.access', $book->scopeOf('intro'));
        self::assertSame(['lesson.completed', 'fact.equals'], $book->rule('intro')->typeNames());
    }

    public function testARuleIsReadOncePerRequest(): void
    {
        $book = $this->book();
        $book->define('intro', 'course.access', Rules::PREREQUISITES);

        $this->store->reads = 0;

        $book->rule('intro');
        $book->scopeOf('intro');
        $book->evaluate('intro', Facts::of([]));
        self::assertSame(1, $this->store->reads);

        $book->reset();
        $book->rule('intro');
        self::assertSame(2, $this->store->reads);
    }

    public function testTheOldestCompiledRuleIsForgottenPastTheCapacity(): void
    {
        $book = $this->book(2);
        $book->define('a', 'course.access', Rules::STUDENTS);
        $book->define('b', 'course.access', Rules::STUDENTS);
        $book->define('c', 'course.access', Rules::STUDENTS);

        $this->store->reads = 0;

        $book->rule('a');
        $book->rule('b');
        $book->rule('a');
        self::assertSame(2, $this->store->reads);

        $book->rule('c');
        $book->rule('b');
        self::assertSame(3, $this->store->reads);

        $book->rule('a');
        self::assertSame(4, $this->store->reads);
    }

    public function testTheDefaultCapacityIsTwoHundredAndFiftySix(): void
    {
        $book = new RuleBook($this->store, Rules::scopes(), $this->clock);

        foreach (range(1, 257) as $n) {
            $book->define(\sprintf('rule-%03d', $n), 'course.access', Rules::STUDENTS);
        }

        $this->store->reads = 0;

        foreach (range(1, 256) as $n) {
            $book->rule(\sprintf('rule-%03d', $n));
        }

        self::assertSame(256, $this->store->reads);

        foreach (range(2, 257) as $n) {
            $book->rule(\sprintf('rule-%03d', $n));
        }

        self::assertSame(257, $this->store->reads);

        $book->rule('rule-002');
        self::assertSame(257, $this->store->reads);

        $book->rule('rule-001');
        self::assertSame(258, $this->store->reads);
    }

    public function testADefinitionIsReadAgainAfterARevision(): void
    {
        $book = $this->book();
        $revision = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $book->rule('intro');

        $book->define('intro', 'course.access', Rules::STUDENTS, expectedRevision: $revision);

        self::assertSame(['fact.equals'], $book->rule('intro')->typeNames());
    }

    public function testAnUnknownRule(): void
    {
        $this->expectException(UnknownRule::class);
        $this->expectExceptionMessageIsOrContains('No rule is stored under the name "missing".');

        $this->book()->rule('missing');
    }

    public function testAStoredRuleItsScopeNoLongerAcceptsIsBroken(): void
    {
        $this->store->put(NamedRule::define('price', 'commerce.price', null, '{"version":1,"condition":{"type":"cart.gone","operands":{}}}', 'x', new DateTimeImmutable()));

        try {
            $this->book()->rule('price');
            self::fail('The broken rule was compiled.');
        } catch (BrokenRule $brokenRule) {
            self::assertInstanceOf(InvalidRule::class, $brokenRule->getPrevious());
            self::assertStringStartsWith('The stored rule "price" is no longer valid in its scope: ', $brokenRule->getMessage());
            self::assertSame(0, $brokenRule->getCode());
        }
    }

    public function testAStoredRuleOfAScopeNoLongerDeclaredIsBroken(): void
    {
        $this->store->put(NamedRule::define('old', 'retired', null, Rules::STUDENTS, 'x', new DateTimeImmutable()));

        try {
            $this->book()->scopeOf('old');
            self::fail('The broken rule was compiled.');
        } catch (BrokenRule $brokenRule) {
            self::assertInstanceOf(UnknownScope::class, $brokenRule->getPrevious());
        }
    }

    public function testARuleIsRemovedAtTheRevisionRead(): void
    {
        $book = $this->book();
        $revision = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $book->rule('intro');

        $book->remove('intro', $revision);

        self::assertNull($book->find('intro'));
        self::assertEquals(new RuleRemoved('intro', 'course.access', $revision), $this->dispatcher->events[1]);

        $this->expectException(UnknownRule::class);

        $book->rule('intro');
    }

    public function testRemovingAnUnknownRule(): void
    {
        $this->expectException(UnknownRule::class);

        $this->book()->remove('missing', 1);
    }

    public function testRemovingAtAnOlderRevisionIsRefused(): void
    {
        $book = $this->book();
        $first = $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision();
        $book->define('intro', 'course.access', Rules::STUDENTS, expectedRevision: $first);

        try {
            $book->remove('intro', $first);
            self::fail('The rule was removed.');
        } catch (StaleRule) {
            self::assertNotNull($book->find('intro'));
            self::assertCount(2, $this->dispatcher->events);
        }
    }

    public function testWithoutADispatcherNothingIsAnnounced(): void
    {
        $book = new RuleBook($this->store, Rules::scopes(), $this->clock);
        $book->remove('intro', $book->define('intro', 'course.access', Rules::PREREQUISITES)->revision());

        self::assertNull($book->find('intro'));
    }

    public function testTheCapacityIsBounded(): void
    {
        foreach ([0, 100001] as $capacity) {
            try {
                new RuleBook($this->store, new RuleScopes(['a' => ConditionTypes::builtIn()]), $this->clock, null, $capacity);
                self::fail('The capacity was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(\sprintf('The capacity of the compiled rules is between 1 and 100000, not %d.', $capacity), $exception->getMessage());
            }
        }

        self::assertInstanceOf(RuleBook::class, new RuleBook($this->store, Rules::scopes(), $this->clock, null, 100000));
        self::assertInstanceOf(RuleBook::class, new RuleBook($this->store, Rules::scopes(), $this->clock, null, 1));
    }

    private function book(int $capacity = 256): RuleBook
    {
        return new RuleBook($this->store, Rules::scopes(), $this->clock, $this->dispatcher, $capacity);
    }
}
