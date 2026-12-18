<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\Exception\InvalidKeys;
use Phil\AccountLifecycle\Exception\InvalidPolicy;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;
use Phil\Ddd\Exception\DomainError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidAccount::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidAccount' => [InvalidAccount::because('the identifier is empty')];
    }

    #[DataProvider('refusalsOfTheDomain')]
    public function testARefusalOfTheDomainIsADomainError(Throwable $error): void
    {
        self::assertInstanceOf(DomainError::class, $error);
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function technicalErrors(): iterable
    {
        yield 'InvalidPolicy' => [InvalidPolicy::because('the notice is longer than the delay')];
        yield 'InvalidKeys' => [InvalidKeys::because('no key')];
        yield 'StaleLifecycleState' => [StaleLifecycleState::at('account', 2, 3)];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
