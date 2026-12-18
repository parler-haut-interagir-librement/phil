<?php

declare(strict_types=1);

namespace Phil\GuardianConsent\Tests\Unit;

use Phil\Ddd\Exception\DomainError;
use Phil\GuardianConsent\Exception\ConsentNotRequired;
use Phil\GuardianConsent\Exception\ExpiredRequest;
use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Exception\InvalidIdentifier;
use Phil\GuardianConsent\Exception\InvalidToken;
use Phil\GuardianConsent\Exception\NotAGuardian;
use Phil\GuardianConsent\Exception\UnknownJurisdiction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidConsent::class)]
#[CoversClass(InvalidIdentifier::class)]
#[CoversClass(ConsentNotRequired::class)]
#[CoversClass(ExpiredRequest::class)]
#[CoversClass(NotAGuardian::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidConsent' => [InvalidConsent::because('A feature name is empty.')];
        yield 'InvalidIdentifier' => [InvalidIdentifier::because('An identifier holds an @.')];
        yield 'ConsentNotRequired' => [ConsentNotRequired::notAMinor()];
        yield 'ExpiredRequest' => [ExpiredRequest::create()];
        yield 'NotAGuardian' => [NotAGuardian::create()];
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
        yield 'InvalidConfiguration' => [InvalidConfiguration::because('The age of consent is out of bounds.')];
        yield 'UnknownJurisdiction' => [UnknownJurisdiction::withCode('XX')];
        yield 'InvalidToken' => [InvalidToken::rejected()];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
