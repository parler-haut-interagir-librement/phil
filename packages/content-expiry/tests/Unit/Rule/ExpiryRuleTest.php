<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Rule;

use Closure;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpiryRule::class)]
#[CoversClass(ExpiryRules::class)]
#[CoversClass(InvalidExpiry::class)]
#[CoversClass(Text::class)]
final class ExpiryRuleTest extends TestCase
{
    public function testARuleKeepsItsBounds(): void
    {
        $shortest = new ExpiryRule('page', 1, 1, 0, 1);
        $longest = new ExpiryRule('page', 36500, 36500, 365, 36500, 'move', 'archives');
        $default = new ExpiryRule('page');

        self::assertSame([1, 1, 0, 1], [$shortest->datedAfterDays, $shortest->reviewEveryDays, $shortest->remindDaysBefore, $shortest->expiresAfterDays]);
        self::assertSame([36500, 36500, 365, 36500, 'move', 'archives'], [$longest->datedAfterDays, $longest->reviewEveryDays, $longest->remindDaysBefore, $longest->expiresAfterDays, $longest->action, $longest->target]);
        self::assertSame([null, null, 14, null, 'mark', null], [$default->datedAfterDays, $default->reviewEveryDays, $default->remindDaysBefore, $default->expiresAfterDays, $default->action, $default->target]);
    }

    /**
     * @param Closure(): ExpiryRule $rule
     */
    #[DataProvider('refusals')]
    public function testARuleThatCannotBeKeptIsRefused(Closure $rule, string $reason): void
    {
        $this->expectExceptionObject(InvalidExpiry::because($reason));

        $rule();
    }

    /**
     * @return iterable<string, array{Closure(): ExpiryRule, string}>
     */
    public static function refusals(): iterable
    {
        yield 'a kind' => [static fn (): ExpiryRule => new ExpiryRule('Page'), 'The kind of a rule is a resource key of phil/content-bundle.'];

        foreach ([0, 36501] as $days) {
            yield 'an age of '.$days => [static fn (): ExpiryRule => new ExpiryRule('page', datedAfterDays: $days), 'An age is 1 to 36,500 days.'];

            yield 'a verification of '.$days => [static fn (): ExpiryRule => new ExpiryRule('page', reviewEveryDays: $days), 'A verification is 1 to 36,500 days.'];

            yield 'a life of '.$days => [static fn (): ExpiryRule => new ExpiryRule('page', expiresAfterDays: $days), 'A life is 1 to 36,500 days.'];
        }

        foreach ([-1, 366] as $days) {
            yield 'a reminder of '.$days => [static fn (): ExpiryRule => new ExpiryRule('page', remindDaysBefore: $days), 'A reminder comes 0 to 365 days before.'];
        }

        yield 'an action' => [static fn (): ExpiryRule => new ExpiryRule('page', action: 'Mark'), 'An action is 1 to 64 lower-case letters, digits or "_", starting with a letter.'];

        yield 'a target' => [static fn (): ExpiryRule => new ExpiryRule('page', target: ''), 'A target is 1 to 191 bytes of printable UTF-8.'];
    }

    public function testAKindHasOneRuleOrTheEmptyOne(): void
    {
        $page = new ExpiryRule('page', 30);
        $rules = new ExpiryRules($page, new ExpiryRule('news'));

        self::assertSame($page, $rules->for('page'));
        self::assertEquals(new ExpiryRule('other'), $rules->for('other'));
        self::assertSame(['page', 'news'], $rules->kinds());

        $this->expectExceptionObject(InvalidExpiry::because('The kind "page" has two rules.'));
        new ExpiryRules($page, $page);
    }
}
