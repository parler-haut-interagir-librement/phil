<?php

declare(strict_types=1);

namespace Phil\Listings\Tests\Unit;

use Phil\Ddd\Exception\DomainError;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\Exception\UnknownKind;
use Phil\Listings\ListingKind;
use Phil\Listings\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(InvalidListing::class)]
#[CoversClass(ResponseRefused::class)]
#[CoversClass(ForbiddenTransition::class)]
final class DomainErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusalsOfTheDomain(): iterable
    {
        yield 'InvalidListing' => [InvalidListing::because('A title is empty.')];
        yield 'ResponseRefused' => [ResponseRefused::for(Refusal::NotOpen)];
        yield 'ForbiddenTransition' => [ForbiddenTransition::because('A closed listing does not reopen.')];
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
        yield 'UnknownKind' => [UnknownKind::named(ListingKind::of('job'))];
    }

    #[DataProvider('technicalErrors')]
    public function testASettingOrATechnicalFailureIsNoDomainError(Throwable $error): void
    {
        self::assertNotInstanceOf(DomainError::class, $error);
    }
}
