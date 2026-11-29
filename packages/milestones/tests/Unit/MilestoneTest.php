<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use Phil\Milestones\Exception\InvalidMilestone;
use Phil\Milestones\Exception\MilestonesExceptionInterface;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Milestone::class)]
#[CoversClass(InvalidMilestone::class)]
final class MilestoneTest extends TestCase
{
    public function testDefaults(): void
    {
        $milestone = new Milestone('stretch-1', 500);

        self::assertSame('stretch-1', $milestone->id);
        self::assertSame(500, $milestone->threshold);
        self::assertSame(Unlock::Automatic, $milestone->unlock);
        self::assertSame(Visibility::Published, $milestone->visibility);
        self::assertSame(RewardTerm::Kept, $milestone->rewardTerm);
    }

    public function testEveryOption(): void
    {
        $milestone = new Milestone('perk', 1, Unlock::ByAdministration, Visibility::Hidden, RewardTerm::UntilClose);

        self::assertSame(1, $milestone->threshold);
        self::assertSame(Unlock::ByAdministration, $milestone->unlock);
        self::assertSame(Visibility::Hidden, $milestone->visibility);
        self::assertSame(RewardTerm::UntilClose, $milestone->rewardTerm);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validIds(): iterable
    {
        yield 'one letter' => ['a'];
        yield 'one digit' => ['7'];
        yield 'digits' => ['100'];
        yield 'separators' => ['day_3-bonus'];
        yield 'longest' => [str_repeat('a', 64)];
    }

    #[DataProvider('validIds')]
    public function testValidIds(string $id): void
    {
        self::assertSame($id, new Milestone($id, 1)->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'uppercase' => ['Stretch'];
        yield 'leading dash' => ['-a'];
        yield 'leading underscore' => ['_a'];
        yield 'space' => ['a b'];
        yield 'dot' => ['a.b'];
        yield 'trailing newline' => ["a\n"];
        yield 'leading newline' => ["\na"];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIds(string $id): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('A milestone identifier must be a lowercase letter or digit, then up to 63 lowercase letters, digits, "-" or "_"; "'.substr($id, 0, 80).'" is not.');

        new Milestone($id, 1);
    }

    public function testALongIdIsCutInTheMessage(): void
    {
        try {
            new Milestone(str_repeat('B', 200), 1);
            self::fail('A long identifier is refused.');
        } catch (InvalidMilestone $invalidMilestone) {
            self::assertStringContainsString('"'.str_repeat('B', 80).'" is not.', $invalidMilestone->getMessage());
            self::assertInstanceOf(MilestonesExceptionInterface::class, $invalidMilestone);
        }
    }

    public function testCheckIdNamesWhatItChecks(): void
    {
        $this->expectExceptionMessageIsOrContains('A goal identifier must be');

        Milestone::checkId('', 'A goal');
    }

    #[DataProvider('invalidThresholds')]
    public function testInvalidThresholds(int $threshold): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The threshold of the milestone "m" is %d; it must be 1 or more.', $threshold));

        new Milestone('m', $threshold);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidThresholds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'lowest' => [\PHP_INT_MIN];
    }

    public function testIsReachedAt(): void
    {
        $milestone = new Milestone('m', 100);

        self::assertFalse($milestone->isReachedAt(0));
        self::assertFalse($milestone->isReachedAt(99));
        self::assertTrue($milestone->isReachedAt(100));
        self::assertTrue($milestone->isReachedAt(101));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function percents(): iterable
    {
        yield 'negative' => [200, -5, 0];
        yield 'zero' => [200, 0, 0];
        yield 'one' => [200, 1, 0];
        yield 'two' => [200, 2, 1];
        yield 'half' => [200, 100, 50];
        yield 'rounded down' => [3, 2, 66];
        yield 'one short' => [200, 199, 99];
        yield 'reached' => [200, 200, 100];
        yield 'beyond' => [200, 900, 100];
        yield 'one short of a huge threshold' => [\PHP_INT_MAX, \PHP_INT_MAX - 1, 99];
        yield 'threshold of one' => [1, 1, 100];
    }

    #[DataProvider('percents')]
    public function testPercentAt(int $threshold, int $value, int $percent): void
    {
        self::assertSame($percent, new Milestone('m', $threshold)->percentAt($value));
    }
}
