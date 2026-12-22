<?php

declare(strict_types=1);

namespace Phil\BulkActions\Tests\Unit;

use Phil\BulkActions\Exception\AccessDenied;
use Phil\BulkActions\Exception\InvalidInput;
use Phil\BulkActions\Exception\ItemRefused;
use Phil\BulkActions\Exception\NothingToRetry;
use Phil\BulkActions\Exception\RunChanged;
use Phil\BulkActions\Exception\RunNotFound;
use Phil\BulkActions\Exception\SelectionUnavailable;
use Phil\BulkActions\Exception\UnknownAction;
use Phil\BulkActions\Exception\VersionConflict;
use Phil\Ddd\Exception\DomainError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidInput::class)]
#[CoversClass(NothingToRetry::class)]
#[CoversClass(AccessDenied::class)]
#[CoversClass(RunNotFound::class)]
#[CoversClass(RunChanged::class)]
#[CoversClass(ItemRefused::class)]
#[CoversClass(VersionConflict::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidInput' => [InvalidInput::because('filter', 'is not a list')];
        yield 'NothingToRetry' => [NothingToRetry::noFailure('run')];
        yield 'AccessDenied' => [AccessDenied::toRun('order', 'ship')];
        yield 'RunNotFound' => [RunNotFound::withId('run')];
        yield 'RunChanged' => [RunChanged::withId('run')];
        yield 'ItemRefused' => [ItemRefused::because('already shipped')];
        yield 'VersionConflict' => [VersionConflict::create()];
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
        yield 'SelectionUnavailable' => [SelectionUnavailable::create()];
        yield 'UnknownAction' => [UnknownAction::target('order')];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
