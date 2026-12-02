<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Unit\PHPStan\Declaration;

use Override;
use Phil\Enums\Attribute\Weight;
use Phil\Enums\PHPStan\Declaration\EnumDeclarationRule;
use Phil\Enums\Tests\Fixture\Attribute\Color;
use Phil\Enums\Tests\Fixture\Attribute\Mass;
use Phil\Enums\Tests\Fixture\Lifecycle;
use Phil\Enums\Tests\Fixture\PHPStan\StrayTransitions;
use Phil\Enums\Tests\Fixture\StrayTransition;
use PHPStan\Analyser\Error;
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

    #[Test]
    public function theDeclarationsAreReportedWithTheirIdentifiersOnTheLineOfTheEnum(): void
    {
        $ns = 'Phil\\Enums\\Tests\\Fixture\\PHPStan\\Declaration\\';
        $spelled = static fn (string $alias, string $case, string $owner): string => \sprintf('The alias "%s" of %sSpelled::%s is already a value, a name or an alias of %sSpelled::%s; parse() never reaches it.', $alias, $ns, $case, $ns, $owner);
        $notFlag = static fn (string $enum, string $case): string => \sprintf('%s%s::%s is not a bit flag: the cases of a #[BitFlags] enum are integers that are powers of two.', $ns, $enum, $case);
        $undeclared = static fn (string $enum, string $property): string => \sprintf('Enum %s%s requires #[%s] but its #[Meta] does not declare it, so it has no accessor.', $ns, $enum, $property);

        self::assertSame([
            // The metadata the enum and its two traits declare together, and a mistake of each kind in the same enum.
            ['Crowded.php', 18, 'philEnums.defaultCase', \sprintf('Enum %sCrowded marks One, Two with #[DefaultCase]; it may mark one case only.', $ns)],
            ['Crowded.php', 18, 'philEnums.negativeWeight', $ns.'Crowded::One weighs -1; a weight is 0 or more.'],
            ['Crowded.php', 18, 'philEnums.requiredMetaUndeclared', $undeclared('Crowded', Color::class)],
            ['Crowded.php', 18, 'philEnums.requiredMetaUndeclared', $undeclared('Crowded', Mass::class)],
            ['DoubleDefault.php', 9, 'philEnums.defaultCase', \sprintf('Enum %sDoubleDefault marks First, Third with #[DefaultCase]; it may mark one case only.', $ns)],
            ['Flags.php', 9, 'philEnums.notBitFlags', $notFlag('Flags', 'Both')],
            ['Flags.php', 9, 'philEnums.notBitFlags', $notFlag('Flags', 'Negative')],
            ['Flags.php', 9, 'philEnums.notBitFlags', $notFlag('Flags', 'None')],
            ['Numbered.php', 9, 'philEnums.ambiguousAlias', \sprintf('The alias "2" of %sNumbered::One is already a value, a name or an alias of %sNumbered::Two; parse() never reaches it.', $ns, $ns)],
            ['PureFlags.php', 9, 'philEnums.notBitFlags', $notFlag('PureFlags', 'Read')],
            ['Spelled.php', 9, 'philEnums.ambiguousAlias', $spelled('Second', 'First', 'Second')],
            ['Spelled.php', 9, 'philEnums.ambiguousAlias', $spelled('first', 'Second', 'First')],
            ['Spelled.php', 9, 'philEnums.ambiguousAlias', $spelled('shared', 'Second', 'First')],
            ['Spelled.php', 9, 'philEnums.ambiguousAlias', $spelled('shared', 'Third', 'First')],
            ['TextFlags.php', 9, 'philEnums.notBitFlags', $notFlag('TextFlags', 'Read')],
            ['Undeclared.php', 13, 'philEnums.requiredMetaUndeclared', $undeclared('Undeclared', Weight::class)],
            ['Weighed.php', 9, 'philEnums.negativeWeight', $ns.'Weighed::Light weighs -1; a weight is 0 or more.'],
            ['Weighed.php', 9, 'philEnums.negativeWeight', $ns.'Weighed::Lighter weighs -5; a weight is 0 or more.'],
        ], $this->reported('PHPStan/Declaration'));
    }

    /**
     * The errors of every fixture of the folder, sorted by file, line, identifier and message; the fixtures without a
     * mistake add none.
     *
     * @return list<array{string, int, string|null, string}>
     */
    private function reported(string $folder): array
    {
        $files = glob($this->fixture($folder).'/*.php');
        self::assertNotFalse($files);

        $errors = array_map(
            static fn (Error $error): array => [basename($error->getFilePath()), $error->getLine() ?? 0, $error->getIdentifier(), $error->getMessage()],
            $this->gatherAnalyserErrors($files),
        );
        sort($errors);

        return $errors;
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
