<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Unit\PHPStan\Declaration;

use Override;
use Phil\Enums\PHPStan\Declaration\EnumDeclarationRule;
use Phil\Enums\Tests\Fixture\Lifecycle;
use Phil\Enums\Tests\Fixture\PHPStan\StrayTransitions;
use Phil\Enums\Tests\Fixture\StrayTransition;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * @extends RuleTestCase<EnumDeclarationRule>
 *
 * @internal
 */
#[CoversClass(EnumDeclarationRule::class)]
final class EnumDeclarationRuleTest extends RuleTestCase
{
    private const string TIP = 'A case moves to a case of its own enum: the state machine throws a LogicException when it reads this transition.';

    #[Test]
    public function aTransitionToACaseOfAnotherEnumIsReportedOnItsLine(): void
    {
        $this->analyse([$this->fixture('StrayTransition.php')], [
            [StrayTransition::class.'::Lost moves to '.Lifecycle::class.'::Draft, a case of another enum.', 19, self::TIP],
        ]);
    }

    #[Test]
    public function aTransitionIsFollowedThroughConstantsAndAliases(): void
    {
        $this->analyse([$this->fixture('PHPStan/StrayTransitions.php')], [
            [StrayTransitions::class.'::Started moves to '.Lifecycle::class.'::Draft, a case of another enum.', 19, self::TIP],
            [StrayTransitions::class.'::Kept moves to '.Lifecycle::class.'::Archived, a case of another enum.', 22, self::TIP],
            [StrayTransitions::class.'::Mixed moves to '.Lifecycle::class.'::Published, a case of another enum.', 25, self::TIP],
        ]);
    }

    #[Test]
    public function transitionsWithinTheEnumAreAccepted(): void
    {
        $this->analyse([$this->fixture('Lifecycle.php')], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new EnumDeclarationRule();
    }

    private function fixture(string $file): string
    {
        return __DIR__.'/../../../Fixture/'.$file;
    }
}
