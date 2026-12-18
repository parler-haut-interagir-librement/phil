<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit;

use Phil\Automations\Exception\ActionFailed;
use Phil\Automations\Exception\InvalidDefinition;
use Phil\Automations\Exception\InvalidPayload;
use Phil\Automations\Exception\UnknownComponent;
use Phil\Ddd\Exception\DomainError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidDefinition::class)]
#[CoversClass(InvalidPayload::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidDefinition' => [InvalidDefinition::because('A step names no action.')];
        yield 'InvalidPayload' => [InvalidPayload::because('A value is not a scalar.')];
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
        yield 'UnknownComponent' => [UnknownComponent::action('send')];
        yield 'ActionFailed' => [ActionFailed::retryable('The server did not answer.')];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
