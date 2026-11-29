<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Application;

use Phil\Rules\Exception\InvalidRule;
use Phil\Rules\Exception\LimitExceeded;
use Phil\Rules\Json\RuleWriter;
use Phil\Rules\Limits;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleScopes::class)]
#[CoversClass(UnknownScope::class)]
final class RuleScopesTest extends TestCase
{
    public function testTheScopesAreSortedByName(): void
    {
        $scopes = Rules::scopes();

        self::assertSame(['commerce.price', 'course.access'], $scopes->names());
        self::assertTrue($scopes->has('course.access'));
        self::assertFalse($scopes->has('course'));
    }

    public function testAScopeNameIsChecked(): void
    {
        $this->expectException(InvalidNamedRule::class);

        new RuleScopes(['Course' => ConditionTypes::builtIn()]);
    }

    public function testEachScopeAcceptsItsOwnTypes(): void
    {
        $scopes = Rules::scopes();

        self::assertTrue($scopes->types('course.access')->has('lesson.completed'));
        self::assertFalse($scopes->types('commerce.price')->has('lesson.completed'));
        self::assertTrue($scopes->read('course.access', Rules::PREREQUISITES)->types->has('lesson.completed'));

        $this->expectException(InvalidRule::class);

        $scopes->read('commerce.price', Rules::PREREQUISITES);
    }

    public function testARuleIsReadDecodedToo(): void
    {
        $rule = Rules::scopes()->read('course.access', ['version' => 1, 'condition' => ['type' => 'lesson.completed', 'operands' => ['lesson' => 'intro']]]);

        self::assertSame(['lesson.completed'], $rule->typeNames());
    }

    public function testAnUnknownScopeIsNamedWithTheKnownOnes(): void
    {
        $this->expectException(UnknownScope::class);
        $this->expectExceptionMessageIsOrContains('The scope "course" is not declared; the scopes are: commerce.price, course.access.');

        Rules::scopes()->reader('course');
    }

    public function testWithoutScopesTheMessageSaysNone(): void
    {
        $this->expectException(UnknownScope::class);
        $this->expectExceptionMessageIsOrContains('the scopes are: none.');

        new RuleScopes([])->describe('course');
    }

    public function testTheLimitsHoldForEveryScope(): void
    {
        $scopes = Rules::scopes(new Limits(maxBytes: 64));

        self::assertSame(64, $scopes->limits->maxBytes);

        $this->expectException(LimitExceeded::class);

        $scopes->read('course.access', Rules::PREREQUISITES);
    }

    public function testTheDefaultLimits(): void
    {
        self::assertSame(65536, new RuleScopes([])->limits->maxBytes);
    }

    public function testADescriptionListsTheTypesOfTheScope(): void
    {
        $described = Rules::scopes()->describe('course.access');

        self::assertSame([['name' => 'lesson', 'kind' => 'identifier', 'required' => true]], $described['lesson.completed']);
        self::assertArrayHasKey('fact.equals', $described);
        self::assertArrayNotHasKey('cart.total', $described);
    }

    public function testTheCanonicalFormIsTheWritersWithItsFingerprint(): void
    {
        $rule = Rules::scopes()->read('course.access', Rules::PREREQUISITES);
        [$json, $fingerprint] = RuleScopes::canonical($rule);

        self::assertSame(new RuleWriter()->toJson($rule), $json);
        self::assertSame(new RuleWriter()->fingerprint($rule), $fingerprint);
        self::assertStringStartsWith('{"version":1,"condition":{"all":[', $json);
    }
}
