<?php

declare(strict_types=1);

namespace Phil\Checkin\Tests\Unit;

use Phil\Checkin\Exception\InvalidCheckin;
use Phil\Checkin\Exception\InvalidOfflineBatch;
use Phil\Checkin\Exception\LedgerContention;
use Phil\Checkin\Exception\ManifestTooLarge;
use Phil\Checkin\Exception\WeakManifestCodes;
use Phil\Ddd\Exception\DomainError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidCheckin::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidCheckin' => [InvalidCheckin::because('A scan identifier is empty.')];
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
        yield 'InvalidOfflineBatch' => [InvalidOfflineBatch::at(3, 'not a scan')];
        yield 'LedgerContention' => [LedgerContention::after(3)];
        yield 'ManifestTooLarge' => [ManifestTooLarge::over(10_000)];
        yield 'WeakManifestCodes' => [WeakManifestCodes::under(40)];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
