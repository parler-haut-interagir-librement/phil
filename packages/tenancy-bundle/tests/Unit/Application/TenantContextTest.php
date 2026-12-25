<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Application;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Exception\NoActiveTenant;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Tests\Unit\Application\Fixture\FailingActivation;
use Phil\TenancyBundle\Tests\Unit\Application\Fixture\GuardingActivation;
use Phil\TenancyBundle\Tests\Unit\Application\Fixture\RecordingActivation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(TenantContext::class)]
#[CoversClass(NoActiveTenant::class)]
final class TenantContextTest extends TestCase
{
    public function testEnteringAndLeavingReachEveryActivation(): void
    {
        [$first, $second] = [new RecordingActivation(), new RecordingActivation()];
        $context = new TenantContext([$first, $second]);

        self::assertNull($context->current());

        $context->enter(TenantId::fromString('retail'));
        self::assertSame('retail', $context->current()?->value);
        self::assertSame('retail', $context->require()->value);

        $context->leave();
        self::assertNull($context->current());
        self::assertSame(['retail', '-'], $first->calls);
        self::assertSame(['retail', '-'], $second->calls);
    }

    public function testNoTenantIsRequiredInVain(): void
    {
        $this->expectException(NoActiveTenant::class);
        $this->expectExceptionMessageIsOrContains('No tenant is active in this request, message or command.');

        new TenantContext()->require();
    }

    public function testWorkWithinATenantReturnsToTheTenantBefore(): void
    {
        $activation = new RecordingActivation();
        $context = new TenantContext([$activation]);
        $context->enter(TenantId::fromString('retail'));

        self::assertSame('wholesale', $context->within(TenantId::fromString('wholesale'), static fn (): ?string => $context->current()?->value));
        self::assertSame('retail', $context->current()?->value);
        self::assertSame(['retail', 'wholesale', 'retail'], $activation->calls);
    }

    public function testWorkWithinATenantReturnsToNoneEvenWhenItFails(): void
    {
        $activation = new RecordingActivation();
        $context = new TenantContext([$activation]);

        try {
            $context->within(TenantId::fromString('wholesale'), static fn (): never => throw new RuntimeException('failed'));
        } catch (RuntimeException $runtimeException) {
            self::assertSame('failed', $runtimeException->getMessage());
        }

        self::assertNull($context->current());
        self::assertSame(['wholesale', '-'], $activation->calls);
    }

    /**
     * An activation that fails after another leaves no tenant half-entered: every activation is left, the failure
     * comes through, and the context holds no tenant.
     */
    public function testAnActivationThatFailsAfterAnotherLeavesNoTenant(): void
    {
        [$before, $failing, $after] = [new RecordingActivation(), new FailingActivation(['wholesale']), new RecordingActivation()];
        $context = new TenantContext([$before, $failing, $after]);

        try {
            $context->enter(TenantId::fromString('wholesale'));
            self::fail('Entering must fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('cannot enter wholesale', $runtimeException->getMessage());
        }

        self::assertNull($context->current());
        self::assertSame(['wholesale', '-'], $before->calls);
        self::assertSame(['wholesale', '-'], $failing->calls);
        self::assertSame(['-'], $after->calls, 'never entered, left all the same');
    }

    public function testWorkWithinATenantThatCannotBeEnteredReturnsToTheTenantBefore(): void
    {
        $activation = new RecordingActivation();
        $context = new TenantContext([$activation, new FailingActivation(['wholesale'])]);
        $context->enter(TenantId::fromString('retail'));

        $ran = false;

        try {
            $context->within(TenantId::fromString('wholesale'), static function () use (&$ran): void {
                $ran = true;
            });
            self::fail('Entering must fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('cannot enter wholesale', $runtimeException->getMessage());
        }

        self::assertFalse($ran);
        self::assertSame('retail', $context->current()?->value);
        self::assertSame(['retail', 'wholesale', '-', 'retail'], $activation->calls);
    }

    /**
     * Leaving reaches every activation even when one fails before the others; the first failure comes through.
     */
    public function testLeavingReachesEveryActivationWhenOneFails(): void
    {
        [$first, $second, $last] = [new FailingActivation(failsOnLeaving: true, leaveMessage: 'first cannot leave'), new FailingActivation(failsOnLeaving: true, leaveMessage: 'second cannot leave'), new RecordingActivation()];
        $context = new TenantContext([$first, $second, $last]);
        $context->enter(TenantId::fromString('retail'));

        try {
            $context->leave();
            self::fail('Leaving must fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('first cannot leave', $runtimeException->getMessage());
            self::assertNull($runtimeException->getPrevious());
        }

        self::assertNull($context->current());
        self::assertSame(['retail', '-'], $first->calls);
        self::assertSame(['retail', '-'], $second->calls);
        self::assertSame(['retail', '-'], $last->calls);
    }

    /**
     * Every guard is asked before the first activation: a refusal changes nothing, in a tenant or in none.
     */
    public function testARefusedTenantLeavesTheUnitOfWorkWhereItWas(): void
    {
        [$recording, $willing, $refusing] = [new RecordingActivation(), new GuardingActivation(), new GuardingActivation(['wholesale'])];
        $context = new TenantContext([$recording, $willing, $refusing]);

        $this->assertRefused('wholesale', static fn () => $context->enter(TenantId::fromString('wholesale')));
        self::assertNull($context->current());

        $context->enter(TenantId::fromString('retail'));
        $this->assertRefused('wholesale', static fn () => $context->enter(TenantId::fromString('wholesale')));
        $this->assertRefused('wholesale', static fn (): mixed => $context->within(TenantId::fromString('wholesale'), static fn (): never => self::fail('The work must not run.')));

        self::assertSame('retail', $context->current()?->value);
        self::assertSame(['retail'], $recording->calls);
        self::assertSame(['?wholesale', '?retail', 'retail', '?wholesale', '?wholesale'], $willing->calls);
    }

    /**
     * The tenant before can refuse to be entered again: the unit of work then ends in no tenant, not in the one it was
     * leaving.
     */
    public function testARefusedReturnEndsInNoTenant(): void
    {
        [$recording, $guard] = [new RecordingActivation(), new GuardingActivation()];
        $context = new TenantContext([$recording, $guard]);
        $context->enter(TenantId::fromString('retail'));

        $this->assertRefused('retail', static fn () => $context->within(TenantId::fromString('wholesale'), static function () use ($guard): void {
            $guard->refused = ['retail'];
        }));

        self::assertNull($context->current());
        self::assertSame(['retail', 'wholesale', '-'], $recording->calls);
    }

    public function testARefusedReturnKeepsTheFailureOfTheWork(): void
    {
        $guard = new GuardingActivation();
        $context = new TenantContext([$guard]);
        $context->enter(TenantId::fromString('retail'));

        $refusal = $this->assertRefused('retail', static fn (): mixed => $context->within(TenantId::fromString('wholesale'), static function () use ($guard): never {
            $guard->refused = ['retail'];

            throw new RuntimeException('the work failed');
        }));

        self::assertSame('the work failed', $refusal->getPrevious()?->getMessage());
        self::assertNull($context->current());
    }

    /**
     * @param callable(): mixed $enter
     */
    private function assertRefused(string $tenant, callable $enter): RuntimeException
    {
        try {
            $enter();
        } catch (RuntimeException $runtimeException) {
            self::assertSame('refuses '.$tenant, $runtimeException->getMessage());

            return $runtimeException;
        }

        self::fail('The tenant must be refused.');
    }
}
