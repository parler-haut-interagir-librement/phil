<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure;

use Phil\IdeasBundle\Domain\Enum\IdeaAction;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Policy\OpenIdeasPolicy;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredBoardRules::class)]
#[CoversClass(OpenIdeasPolicy::class)]
final class DefaultsTest extends TestCase
{
    use AssertsThrown;

    public function testTheNumbersOfTheBoards(): void
    {
        $rules = new ConfiguredBoardRules(10, 100, ['product' => ['support_budget' => 3], 'course' => ['response_threshold' => null], 'free' => ['support_budget' => null, 'response_threshold' => 5]]);

        self::assertSame([10, 100], [$rules->supportBudget('other'), $rules->responseThreshold('other')]);
        self::assertSame([3, 100], [$rules->supportBudget('product'), $rules->responseThreshold('product')]);
        self::assertSame([10, null], [$rules->supportBudget('course'), $rules->responseThreshold('course')]);
        self::assertSame([null, 5], [$rules->supportBudget('free'), $rules->responseThreshold('free')]);
        self::assertSame([null, null], [new ConfiguredBoardRules()->supportBudget('product'), new ConfiguredBoardRules()->responseThreshold('product')]);
    }

    public function testTheBounds(): void
    {
        new ConfiguredBoardRules(1, 1);
        new ConfiguredBoardRules(1000, 1_000_000, ['b' => ['support_budget' => 1000, 'response_threshold' => 1_000_000]]);

        foreach ([[0, null, []], [1001, null, []], [null, null, ['b' => ['support_budget' => 0]]], [null, null, ['b' => ['support_budget' => 1001]]]] as [$budget, $threshold, $boards]) {
            self::assertThrown(InvalidIdea::class, 'A budget of supports is 1 to 1000, or none.', static fn (): ConfiguredBoardRules => new ConfiguredBoardRules($budget, $threshold, $boards));
        }

        foreach ([[null, 0, []], [null, 1_000_001, []], [null, null, ['b' => ['response_threshold' => 0]]], [null, null, ['b' => ['response_threshold' => 1_000_001]]]] as [$budget, $threshold, $boards]) {
            self::assertThrown(InvalidIdea::class, 'A response threshold is 1 to 1000000 supports, or none.', static fn (): ConfiguredBoardRules => new ConfiguredBoardRules($budget, $threshold, $boards));
        }
    }

    public function testTheOpenPolicy(): void
    {
        $policy = new OpenIdeasPolicy(['admin'], ['product' => ['lead']]);

        self::assertNull($policy->refusal(IdeaAction::Submit, 'anyone', 'product'));
        self::assertNull($policy->refusal(IdeaAction::Support, 'anyone', 'product'));
        self::assertTrue($policy->moderates('admin', 'anything'));
        self::assertTrue($policy->moderates('lead', 'product'));
        self::assertFalse($policy->moderates('lead', 'other'));
        self::assertFalse($policy->moderates('anyone', 'product'));
        self::assertFalse(new OpenIdeasPolicy()->moderates('admin', 'product'));
    }
}
